#!/usr/bin/env python3
"""Parallel offline conformance runner for wikidot-php-reference.

Discovers and runs all ``conformance/**/verify_*.py`` suites in parallel using
``concurrent.futures`` while enforcing offline isolation (``OFFLINE_LOCK=1``,
``WIKIDOT_LIVE_DISABLED=1``) by default.

Usage examples:
    python3 scripts/run_conformance.py
    python3 scripts/run_conformance.py --jobs 16 --slowest 15
    python3 scripts/run_conformance.py --jobs 1 --json /tmp/serial.json
    python3 scripts/run_conformance.py --filter refcorr21
"""
from __future__ import annotations

import argparse
import concurrent.futures
import json
import os
import re
import subprocess
import sys
import time
from dataclasses import dataclass
from pathlib import Path
from typing import Sequence

REPO_ROOT = Path(__file__).resolve().parents[1]

# Suites historically known to dominate the wall-clock tail (e.g. external tidy
# subprocesses or large multi-case replays). Scheduling them first reduces
# straggler tail latency under parallel execution without needing a cache file.
KNOWN_SLOW_SUITES: tuple[str, ...] = (
    "conformance/refcorr67/verify_refcorr67.py",
    "conformance/refcorr90/verify_refcorr90.py",
    "conformance/l1e-untested-surfaces/verify_l1e_untested.py",
    "conformance/refcorr-next/verify_refcorr_next.py",
    "conformance/refcorr89/verify_refcorr89.py",
    "conformance/refcorr178/verify_refcorr178.py",
    "conformance/refcorr82/verify_refcorr82.py",
    "conformance/refcorr132/verify_refcorr132.py",
)

# Suites known to mutate files under the repo root in-place during before-replay
# (e.g. temporarily copying *.before-refcorrNNN over text-wiki/ files). These
# must run in an exclusive serial barrier phase after parallel suites complete.
KNOWN_SERIAL_SUITES: frozenset[str] = frozenset(
    {
        "conformance/refcorr176/verify_refcorr176.py",
    }
)

_IN_PLACE_MUTATOR_PATTERNS: tuple[re.Pattern[str], ...] = (
    re.compile(r"shutil\.copy[2a-z]*\([^,\n]+,\s*(?:ROOT|REPO_ROOT|REPO)\s*/"),
    re.compile(r"(?:ROOT|REPO_ROOT|REPO)\s*/[^.\n]+\.(?:write_text|write_bytes|unlink|rename|replace)\("),
    re.compile(r"\bgit\s+(?:checkout|restore|reset)\b"),
)


@dataclass(frozen=True)
class SuiteResult:
    """Execution outcome for a single conformance verifier script."""

    suite: str
    passed: bool
    returncode: int
    duration_sec: float
    timed_out: bool = False
    stdout: str = ""
    stderr: str = ""


def discover_verifiers(
    repo_root: Path = REPO_ROOT,
    conformance_dir: Path | None = None,
    pattern: str | None = None,
    explicit_paths: Sequence[str] | None = None,
) -> list[Path]:
    """Discover conformance verifier scripts sorted deterministically."""
    if explicit_paths:
        paths: list[Path] = []
        for raw in explicit_paths:
            p = Path(raw)
            if not p.is_absolute():
                p = repo_root / p
            if p.is_dir():
                paths.extend(sorted(p.rglob("verify_*.py")))
            else:
                paths.append(p)
        verifiers = sorted(set(p.resolve() for p in paths))
    else:
        base = conformance_dir if conformance_dir is not None else repo_root / "conformance"
        if not base.is_dir():
            return []
        resolved_root = repo_root.resolve()
        verifiers = sorted(
            (p.resolve() for p in base.rglob("verify_*.py") if p.is_file()),
            key=lambda p: (
                p.relative_to(resolved_root).as_posix()
                if p.is_relative_to(resolved_root)
                else str(p)
            ),
        )

    if pattern:
        rx = re.compile(pattern)
        resolved_root = repo_root.resolve()
        verifiers = [
            v
            for v in verifiers
            if rx.search(
                v.relative_to(resolved_root).as_posix()
                if v.is_relative_to(resolved_root)
                else str(v)
            )
        ]

    return verifiers


def _suite_label(path: Path, repo_root: Path) -> str:
    resolved_root = repo_root.resolve()
    resolved_path = path.resolve()
    if resolved_path.is_relative_to(resolved_root):
        return resolved_path.relative_to(resolved_root).as_posix()
    return str(resolved_path)


def order_verifiers(
    verifiers: Sequence[Path],
    repo_root: Path = REPO_ROOT,
    order: str = "lpt",
) -> list[Path]:
    """Order verifiers for scheduling.

    ``lpt`` puts known heavy suites first so they overlap with the shorter
    suites instead of extending the wall-clock tail.
    """
    if order == "name":
        return list(verifiers)
    if order == "lpt":
        rank_map = {name: idx for idx, name in enumerate(KNOWN_SLOW_SUITES)}
        default_rank = len(KNOWN_SLOW_SUITES)
        return sorted(
            verifiers,
            key=lambda p: (
                rank_map.get(_suite_label(p, repo_root), default_rank),
                _suite_label(p, repo_root),
            ),
        )
    raise ValueError(f"unsupported order mode: {order}")


def is_in_place_mutator(verifier: Path, repo_root: Path = REPO_ROOT) -> bool:
    """Return True if a verifier mutates the live repo tree in-place."""
    if _suite_label(verifier, repo_root) in KNOWN_SERIAL_SUITES:
        return True
    try:
        text = verifier.read_text(encoding="utf-8", errors="replace")
    except OSError:
        return False
    return any(rx.search(text) for rx in _IN_PLACE_MUTATOR_PATTERNS)


def partition_suites(
    verifiers: Sequence[Path],
    repo_root: Path = REPO_ROOT,
) -> tuple[list[Path], list[Path]]:
    """Split verifiers into ``(parallel_safe, serial_exclusive)`` lists."""
    parallel_safe: list[Path] = []
    serial_exclusive: list[Path] = []
    for v in verifiers:
        if is_in_place_mutator(v, repo_root=repo_root):
            serial_exclusive.append(v)
        else:
            parallel_safe.append(v)
    return parallel_safe, serial_exclusive


def build_subprocess_env(
    base_env: dict[str, str] | None = None,
    *,
    offline_lock: bool = True,
) -> dict[str, str]:
    """Construct environment for verifier child processes."""
    env = dict(os.environ if base_env is None else base_env)
    if offline_lock:
        env["OFFLINE_LOCK"] = "1"
        env["WIKIDOT_LIVE_DISABLED"] = "1"
    return env


def run_one_verifier(
    verifier: Path,
    repo_root: Path,
    timeout_sec: float,
    offline_lock: bool,
    python_bin: str = sys.executable,
) -> SuiteResult:
    """Execute one verifier script as an isolated subprocess."""
    label = _suite_label(verifier, repo_root)
    env = build_subprocess_env(offline_lock=offline_lock)
    t0 = time.monotonic()
    try:
        proc = subprocess.run(
            [python_bin, str(verifier)],
            cwd=str(repo_root),
            env=env,
            capture_output=True,
            text=True,
            timeout=timeout_sec,
        )
        dt = time.monotonic() - t0
        return SuiteResult(
            suite=label,
            passed=(proc.returncode == 0),
            returncode=proc.returncode,
            duration_sec=dt,
            timed_out=False,
            stdout=proc.stdout,
            stderr=proc.stderr,
        )
    except subprocess.TimeoutExpired as exc:
        dt = time.monotonic() - t0
        out = exc.stdout.decode("utf-8", errors="replace") if isinstance(exc.stdout, bytes) else (exc.stdout or "")
        err = exc.stderr.decode("utf-8", errors="replace") if isinstance(exc.stderr, bytes) else (exc.stderr or "")
        return SuiteResult(
            suite=label,
            passed=False,
            returncode=124,
            duration_sec=dt,
            timed_out=True,
            stdout=out,
            stderr=err or f"Timed out after {timeout_sec:.1f}s",
        )


def _run_one_worker(args: tuple[str, str, float, bool, str]) -> SuiteResult:
    verifier_str, repo_root_str, timeout_sec, offline_lock, python_bin = args
    return run_one_verifier(
        Path(verifier_str),
        Path(repo_root_str),
        timeout_sec,
        offline_lock,
        python_bin,
    )


def run_suites(
    verifiers: Sequence[Path],
    *,
    repo_root: Path = REPO_ROOT,
    jobs: int = 8,
    timeout_sec: float = 120.0,
    offline_lock: bool = True,
    executor_kind: str = "thread",
    order: str = "lpt",
    fail_fast: bool = False,
    python_bin: str = sys.executable,
) -> tuple[list[SuiteResult], float]:
    """Run all provided verifiers and return ``(results, wall_clock_sec)``."""
    scheduled = order_verifiers(verifiers, repo_root=repo_root, order=order)
    if not scheduled:
        return [], 0.0

    jobs = max(1, int(jobs))
    t0 = time.monotonic()
    results: list[SuiteResult] = []

    if jobs == 1:
        for v in scheduled:
            res = run_one_verifier(v, repo_root, timeout_sec, offline_lock, python_bin)
            results.append(res)
            if fail_fast and not res.passed:
                break
        return results, time.monotonic() - t0

    parallel_safe, serial_exclusive = partition_suites(scheduled, repo_root=repo_root)

    executor_cls: type[concurrent.futures.Executor]
    if executor_kind == "thread":
        executor_cls = concurrent.futures.ThreadPoolExecutor
    elif executor_kind == "process":
        executor_cls = concurrent.futures.ProcessPoolExecutor
    else:
        raise ValueError(f"unsupported executor_kind: {executor_kind}")

    failed_fast = False
    if parallel_safe:
        with executor_cls(max_workers=jobs) as pool:
            future_map = {
                pool.submit(
                    _run_one_worker,
                    (str(v), str(repo_root), timeout_sec, offline_lock, python_bin),
                ): v
                for v in parallel_safe
            }
            for fut in concurrent.futures.as_completed(future_map):
                res = fut.result()
                results.append(res)
                if fail_fast and not res.passed:
                    failed_fast = True
                    for pending in future_map:
                        pending.cancel()
                    break

    if serial_exclusive and not failed_fast:
        for v in serial_exclusive:
            res = run_one_verifier(v, repo_root, timeout_sec, offline_lock, python_bin)
            results.append(res)
            if fail_fast and not res.passed:
                break

    results.sort(key=lambda r: r.suite)
    return results, time.monotonic() - t0


def default_jobs() -> int:
    cpu = os.cpu_count() or 4
    return max(1, min(cpu, 16))


def format_report(
    results: Sequence[SuiteResult],
    wall_sec: float,
    *,
    jobs: int,
    slowest: int = 10,
    show_passed: bool = False,
) -> str:
    """Format a human-readable summary report."""
    total = len(results)
    passed = sum(1 for r in results if r.passed)
    failed = [r for r in results if not r.passed]
    sum_sec = sum(r.duration_sec for r in results)
    eff_speedup = (sum_sec / wall_sec) if wall_sec > 0 else 1.0

    lines: list[str] = []
    if show_passed:
        for r in results:
            tag = "PASS" if r.passed else ("TIMEOUT" if r.timed_out else "FAIL")
            lines.append(f"[{tag:7s}] {r.duration_sec:6.2f}s  {r.suite}")

    if failed:
        lines.append("=== FAILURES ===")
        for r in failed:
            tag = "TIMEOUT" if r.timed_out else f"rc={r.returncode}"
            lines.append(f"FAIL ({tag}, {r.duration_sec:.2f}s): {r.suite}")
            if r.stdout.strip():
                tail_out = "\n".join(r.stdout.strip().splitlines()[-12:])
                lines.append("  stdout:\n    " + tail_out.replace("\n", "\n    "))
            if r.stderr.strip():
                tail_err = "\n".join(r.stderr.strip().splitlines()[-12:])
                lines.append("  stderr:\n    " + tail_err.replace("\n", "\n    "))

    if slowest > 0 and results:
        lines.append(f"=== Top {min(slowest, len(results))} Slowest Suites ===")
        for r in sorted(results, key=lambda x: x.duration_sec, reverse=True)[:slowest]:
            status = "PASS" if r.passed else "FAIL"
            lines.append(f"  {r.duration_sec:6.2f}s  {status}  {r.suite}")

    verdict = "PASS" if not failed else "FAIL"
    lines.append(
        f"{verdict}: {passed}/{total} passed, {len(failed)} failed | "
        f"wall={wall_sec:.2f}s | sum={sum_sec:.2f}s | "
        f"effective_parallelism={eff_speedup:.2f}x (jobs={jobs})"
    )
    return "\n".join(lines)


def build_json_payload(
    results: Sequence[SuiteResult],
    wall_sec: float,
    *,
    jobs: int,
    executor_kind: str,
    order: str,
) -> dict:
    passed = sum(1 for r in results if r.passed)
    failed = len(results) - passed
    sum_sec = sum(r.duration_sec for r in results)
    return {
        "total": len(results),
        "passed": passed,
        "failed": failed,
        "wall_sec": round(wall_sec, 4),
        "sum_suite_sec": round(sum_sec, 4),
        "effective_parallelism": round((sum_sec / wall_sec) if wall_sec > 0 else 1.0, 3),
        "jobs": jobs,
        "executor": executor_kind,
        "order": order,
        "slowest": [
            {"suite": r.suite, "duration_sec": round(r.duration_sec, 4), "passed": r.passed}
            for r in sorted(results, key=lambda x: x.duration_sec, reverse=True)[:15]
        ],
        "failures": [
            {
                "suite": r.suite,
                "returncode": r.returncode,
                "timed_out": r.timed_out,
                "duration_sec": round(r.duration_sec, 4),
                "stdout_tail": r.stdout[-1000:],
                "stderr_tail": r.stderr[-1000:],
            }
            for r in results
            if not r.passed
        ],
        "suites": [
            {
                "suite": r.suite,
                "passed": r.passed,
                "returncode": r.returncode,
                "timed_out": r.timed_out,
                "duration_sec": round(r.duration_sec, 4),
            }
            for r in results
        ],
    }


def parse_args(argv: Sequence[str] | None = None) -> argparse.Namespace:
    parser = argparse.ArgumentParser(
        description="Run offline wikidot-php-reference conformance suites in parallel.",
    )
    parser.add_argument(
        "paths",
        nargs="*",
        help="Optional specific verifier files or directories (defaults to all conformance/**/verify_*.py).",
    )
    parser.add_argument(
        "-j",
        "--jobs",
        type=int,
        default=default_jobs(),
        help=f"Max parallel worker count (default: {default_jobs()}).",
    )
    parser.add_argument(
        "--executor",
        choices=("thread", "process"),
        default="thread",
        help="Executor backend for subprocess dispatch (default: thread).",
    )
    parser.add_argument(
        "--order",
        choices=("lpt", "name"),
        default="lpt",
        help="Scheduling order: 'lpt' starts known-slow suites first (default: lpt).",
    )
    parser.add_argument(
        "--filter",
        dest="pattern",
        default=None,
        help="Optional regex filter matched against relative suite paths.",
    )
    parser.add_argument(
        "--timeout",
        type=float,
        default=120.0,
        help="Per-suite timeout in seconds (default: 120).",
    )
    parser.add_argument(
        "--slowest",
        type=int,
        default=10,
        help="Show top N slowest suites in summary (default: 10, 0 to hide).",
    )
    parser.add_argument(
        "--fail-fast",
        action="store_true",
        help="Stop scheduling remaining suites after the first failure.",
    )
    parser.add_argument(
        "--verbose",
        action="store_true",
        help="Print every suite line as well as the summary.",
    )
    parser.add_argument(
        "--allow-live",
        action="store_true",
        help="Do not force OFFLINE_LOCK=1 / WIKIDOT_LIVE_DISABLED=1 in child env.",
    )
    parser.add_argument(
        "--json",
        dest="json_out",
        default=None,
        help="Write JSON timing/result report to path (or '-' for stdout).",
    )
    parser.add_argument(
        "--repo-root",
        type=Path,
        default=REPO_ROOT,
        help="Repository root directory (default: auto-detected).",
    )
    return parser.parse_args(argv)


def main(argv: Sequence[str] | None = None) -> int:
    args = parse_args(argv)
    verifiers = discover_verifiers(
        repo_root=args.repo_root,
        pattern=args.pattern,
        explicit_paths=args.paths or None,
    )
    if not verifiers:
        print("ERROR: no conformance verifier scripts matched.", file=sys.stderr)
        return 2

    results, wall_sec = run_suites(
        verifiers,
        repo_root=args.repo_root,
        jobs=args.jobs,
        timeout_sec=args.timeout,
        offline_lock=not args.allow_live,
        executor_kind=args.executor,
        order=args.order,
        fail_fast=args.fail_fast,
    )

    if args.json_out:
        payload = build_json_payload(
            results,
            wall_sec,
            jobs=args.jobs,
            executor_kind=args.executor,
            order=args.order,
        )
        encoded = json.dumps(payload, indent=2, ensure_ascii=False) + "\n"
        if args.json_out == "-":
            sys.stdout.write(encoded)
        else:
            Path(args.json_out).write_text(encoded, encoding="utf-8")

    if args.json_out != "-":
        print(
            format_report(
                results,
                wall_sec,
                jobs=args.jobs,
                slowest=args.slowest,
                show_passed=args.verbose,
            )
        )

    return 0 if all(r.passed for r in results) else 1


if __name__ == "__main__":
    raise SystemExit(main())

#!/usr/bin/env python3
"""Run the offline conformance suites in parallel.

There are two kinds of suite. A round that consists of data only is checked by conformance_rounds.py, many rounds per PHP process. Every conformance/**/verify_*.py runs as a process of its own.

    python3 scripts/run_conformance.py
    python3 scripts/run_conformance.py --filter 'refcorr21\\d'
    python3 scripts/run_conformance.py conformance/refcorr408
    python3 scripts/run_conformance.py --replay
"""

import argparse
import json
import os
import re
import subprocess
import sys
import time
from concurrent.futures import ThreadPoolExecutor
from dataclasses import asdict, dataclass
from pathlib import Path

import conformance_rounds

REPO = Path(__file__).resolve().parents[1]
OFFLINE = {"OFFLINE_LOCK": "1", "WIKIDOT_LIVE_DISABLED": "1"}

# These take the longest, so they start first.
SLOW_SUITES = ("refcorr67", "refcorr90", "l1e-untested-surfaces", "refcorr-next", "refcorr89", "refcorr82")


@dataclass
class SuiteResult:
    suite: str
    passed: bool
    duration_sec: float
    cases: int = 0
    output: str = ""


def discover(repo, paths=(), pattern=None):
    """Return (verifier scripts, data-only rounds)."""
    conformance = repo / "conformance"
    scripts = sorted(conformance.rglob("verify_*.py"))
    rounds = conformance_rounds.discover_rounds(conformance)
    if paths:
        roots = [(repo / path).resolve() for path in paths]
        def selected(path):
            return any(path == root or root in path.parents for root in roots)
        scripts, rounds = list(filter(selected, scripts)), list(filter(selected, rounds))
    if pattern:
        def matches(path):
            return re.search(pattern, path.relative_to(repo).as_posix())
        scripts, rounds = list(filter(matches, scripts)), list(filter(matches, rounds))
    scripts.sort(key=lambda path: path.parent.name not in SLOW_SUITES)
    return scripts, rounds


def run_script(script, repo, timeout):
    started = time.monotonic()
    try:
        proc = subprocess.run(
            [sys.executable, str(script)], cwd=repo, env={**os.environ, **OFFLINE}, capture_output=True, text=True, timeout=timeout
        )
        passed, output = proc.returncode == 0, proc.stdout + proc.stderr
    except subprocess.TimeoutExpired:
        passed, output = False, f"timed out after {timeout:.0f} s"
    return [SuiteResult(script.relative_to(repo).as_posix(), passed, time.monotonic() - started, output=output)]


def run_rounds(rounds, repo, timeout):
    started = time.monotonic()
    try:
        results = conformance_rounds.verify_rounds(rounds, repo, timeout)
    except subprocess.TimeoutExpired:
        results = {path: (0, [f"timed out after {timeout:.0f} s"]) for path in rounds}
    share = (time.monotonic() - started) / len(rounds)
    return [
        SuiteResult(path.relative_to(repo).as_posix(), not failures, share, count, "\n".join(failures))
        for path, (count, failures) in results.items()
    ]


def run_replay(name, entry, repo, timeout):
    started = time.monotonic()
    failures = conformance_rounds.replay_round(repo / "conformance" / name, repo, entry, timeout)
    return [SuiteResult(f"conformance/{name} (replay)", not failures, time.monotonic() - started, output="\n".join(failures))]


def run_suites(scripts, rounds, replays, repo, jobs, timeout):
    shards = [rounds[start::jobs] for start in range(min(jobs, len(rounds)))]
    with ThreadPoolExecutor(jobs) as pool:
        tasks = [pool.submit(run_script, script, repo, timeout) for script in scripts]
        tasks += [pool.submit(run_rounds, shard, repo, timeout) for shard in shards]
        tasks += [pool.submit(run_replay, name, entry, repo, timeout) for name, entry in replays.items()]
        return sorted((result for task in tasks for result in task.result()), key=lambda result: result.suite)


def report(results, wall, slowest, verbose):
    lines = [f"[{'PASS' if r.passed else 'FAIL'}] {r.duration_sec:6.2f}s  {r.suite}" for r in results] if verbose else []
    failed = [r for r in results if not r.passed]
    for r in failed:
        lines.append(f"FAIL: {r.suite}")
        lines += ["    " + line for line in r.output.strip().split("\n")[-30:]]
    if slowest:
        lines.append("Slowest suites:")
        lines += [f"  {r.duration_sec:6.2f}s  {r.suite}" for r in sorted(results, key=lambda r: -r.duration_sec)[:slowest]]
    lines.append(
        f"{'FAIL' if failed else 'PASS'}: {len(results) - len(failed)}/{len(results)} suites passed, {len(failed)} failed | "
        f"wall={wall:.2f}s | sum={sum(r.duration_sec for r in results):.2f}s"
    )
    return "\n".join(lines)


def main():
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    parser.add_argument("paths", nargs="*", help="verifier scripts or directories; default: everything")
    parser.add_argument("-j", "--jobs", type=int, default=min(os.cpu_count() or 4, 16))
    parser.add_argument("--filter", dest="pattern", help="regular expression matched against suite paths")
    parser.add_argument("--timeout", type=float, default=120, help="seconds per suite")
    parser.add_argument("--slowest", type=int, default=5, help="how many slow suites to list")
    parser.add_argument("--verbose", action="store_true", help="list every suite")
    parser.add_argument("--json", dest="json_out", help="write the results to this file, or to stdout for '-'")
    parser.add_argument("--replay", action="store_true", help="replay the rounds in predecessors.json instead, with the parser from before each correction")
    args = parser.parse_args()

    scripts, rounds = discover(REPO, args.paths, args.pattern)
    replays = {}
    if args.replay:
        selected = {path.name for path in rounds}
        predecessors = conformance_rounds.read_json(REPO / "conformance/predecessors.json")
        replays = {name: entry for name, entry in predecessors.items() if name in selected}
        scripts, rounds = [], []
    if not (scripts or rounds or replays):
        parser.error("no suite matches")
    started = time.monotonic()
    results = run_suites(scripts, rounds, replays, REPO, max(1, args.jobs), args.timeout)
    wall = time.monotonic() - started
    passed = sum(r.passed for r in results)
    if args.json_out:
        encoded = json.dumps(
            {"total": len(results), "passed": passed, "failed": len(results) - passed, "wall_sec": round(wall, 3), "suites": [asdict(r) for r in results]},
            indent=2,
        )
        if args.json_out == "-":
            print(encoded)
        else:
            Path(args.json_out).write_text(encoded + "\n", encoding="utf-8")
    if args.json_out != "-":
        print(report(results, wall, args.slowest, args.verbose))
    return 0 if passed == len(results) else 1


if __name__ == "__main__":
    sys.exit(main())

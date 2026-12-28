#!/usr/bin/env python3
"""Measure line coverage of the PHP reference implementation over the conformance corpus.

Runs every case in conformance/*/cases.jsonl through harness/batch.php under PCOV, once per batch mode (render, tokens, expand, render-raw), merges the per-mode line maps, and writes an lcov report plus a plain-text summary under coverage/. A line counts as covered when any mode executed it. The reported surface is the implementation itself: text-wiki/ and wikidot-root/ (harness and scripts are tooling and are excluded). The report format is lcov because Codecov never posted commit statuses for the Clover dialect this script originally emitted; the merged data behind the report is unchanged.

Requires PHP with the pcov extension and, for faithful render modes, CLI FFI with libtidy.so.58 reachable by Text/Wiki/Internal/Stage2Purifier.php. The run fails loudly when a mode produces no coverage data or when the Stage 2 FFI path did not engage (the FFI::cdef line of Stage2Purifier.php uncovered while its failure branch is covered), because a render without libtidy silently degrades to the unrepaired Stage 1 fragment and its coverage would be fiction.

Nested saved-page archives are replayed only when both hashes and the source read-back
are present. Additional PHP contract tests run in separate processes after validating
the normal Stage 2 map. Negative FFI tests cannot satisfy that validation.

Usage: python3 scripts/run_coverage.py [--php php] [--out coverage]
Exit status is 0 on a complete measurement; coverage percentage itself never fails the run.
"""

import argparse
import hashlib
from pathlib import Path
import json
import os
import subprocess
import sys
import tempfile

REPO = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
MODES = ("render", "tokens", "expand", "render-raw")
SURFACE_PREFIXES = ("text-wiki/", "wikidot-root/")


def archived_cases():
    """Read nested capture collections omitted by the top-level JSONL loop."""
    def records(value, key=None):
        if isinstance(value, dict):
            if isinstance(value.get("source"), str):
                yield value.get("id", key), value
            else:
                for name, child in value.items():
                    yield from records(child, name)
        elif isinstance(value, list):
            for child in value:
                yield from records(child)

    root = Path(REPO) / "conformance"
    for path in sorted(root.glob("*/*/**/captures.json")):
        probes = {}
        inputs = path.with_name("probe-cases.jsonl")
        if inputs.exists():
            for line in inputs.read_text(encoding="utf-8").split("\n"):
                if line.strip():
                    probe = json.loads(line)
                    if probe["id"] in probes:
                        raise ValueError(f"{inputs}: duplicate probe {probe['id']}")
                    probes[probe["id"]] = probe
        for index, (capture_id, row) in enumerate(records(json.loads(path.read_bytes()))):
            if row.get("saved_source_matches") is not True or not isinstance(row.get("html"), str):
                continue
            if not row.get("source_sha256") or not row.get("html_sha256"):
                continue
            for key in ("source", "html"):
                if hashlib.sha256(row[key].encode()).hexdigest() != row[key + "_sha256"]:
                    raise ValueError(f"{path} record {index}: incorrect {key} digest")
            probe = probes.get(capture_id, {})
            if any(k in probe for k in ("tags", "users", "files")) and probe.get("source") != row["source"]:
                raise ValueError(f"{inputs}: missing or mismatched source for {capture_id}")
            case = {"id": f"{path.relative_to(root)}:{index}", "source": row["source"],
                    "page": row.get("fullname", ""), "tags": row.get("tags", [])}
            for field in ("tags", "users", "files"):
                if field in probe or field in row:
                    case[field] = probe.get(field, row.get(field))
            if path.parent == root / "refval/user":
                # Saved error-inline responses. The stub otherwise invents an account.
                missing = {"p05": "nonexistent-refval-xyz-99999", "p06": "nonexistent-refval-xyz-99999",
                           "p14": "a", "p15": "b-xss-b", "p17": "wikidot"}
                if capture_id in missing:
                    case["users"] = {missing[capture_id]: None}
            yield case


def build_corpus(tmpdir):
    corpus = os.path.join(tmpdir, "corpus.jsonl")
    count = 0
    with open(corpus, "w", encoding="utf-8") as out:
        conf = os.path.join(REPO, "conformance")
        for name in sorted(os.listdir(conf)):
            cases = os.path.join(conf, name, "cases.jsonl")
            if not os.path.isfile(cases):
                continue
            with open(cases, encoding="utf-8") as fh:
                for line in fh:
                    if line.strip():
                        out.write(line if line.endswith("\n") else line + "\n")
                        count += 1
        for case in archived_cases():
            out.write(json.dumps(case) + "\n")
            count += 1
    return corpus, count


def run_mode(php, mode, corpus, tmpdir):
    out_json = os.path.join(tmpdir, f"cov-{mode}.json")
    flags = []
    if mode in ("no-ffi", "empty-save"):
        flags = ["-n", "-d", "extension=pcov"]
    elif mode == "disabled-ffi":
        flags = ["-d", "ffi.enable=0"]
    cmd = [
        php, *flags,
        "-d", "pcov.enabled=1",
        "-d", f"pcov.directory={REPO}",
        os.path.join(REPO, "scripts", "pcov_batch.php"),
        mode,
        out_json,
    ]
    env = dict(os.environ, OFFLINE_LOCK="1", WIKIDOT_LIVE_DISABLED="1")
    with open(corpus, encoding="utf-8") as stdin:
        proc = subprocess.run(cmd, stdin=stdin, stdout=subprocess.DEVNULL,
                              stderr=subprocess.PIPE, text=True, env=env, cwd=REPO,
                              timeout=180 if mode in MODES else 15)
    if proc.returncode != 0 or not os.path.isfile(out_json) or os.path.getsize(out_json) == 0:
        sys.stderr.write(proc.stderr)
        raise SystemExit(f"run_coverage: mode {mode} produced no coverage data (exit {proc.returncode})")
    with open(out_json, encoding="utf-8") as fh:
        return json.load(fh)


def merge(maps):
    merged = {}
    for data in maps:
        for path, lines in data.items():
            rel = os.path.relpath(path, REPO)
            if not rel.startswith(SURFACE_PREFIXES):
                continue
            tgt = merged.setdefault(rel, {})
            for ln, hits in lines.items():
                ln = int(ln)
                if hits > 0:
                    tgt[ln] = hits
                elif ln not in tgt:
                    tgt[ln] = hits
    return merged


def check_stage2(merged):
    purifier = "text-wiki/Text/Wiki/Internal/Stage2Purifier.php"
    lines = merged.get(purifier)
    if not lines:
        raise SystemExit("run_coverage: Stage2Purifier.php missing from coverage data")
    src = open(os.path.join(REPO, purifier), encoding="utf-8").read().split("\n")
    cdef = next(i for i, line in enumerate(src, 1) if "FFI::cdef" in line)
    failed = next(i for i, line in enumerate(src, 1) if "self::$tidy = false;" in line)
    if lines.get(cdef, 0) <= 0 or lines.get(failed, 0) > 0:
        raise SystemExit(
            "run_coverage: Stage 2 FFI did not engage "
            f"(FFI::cdef line {cdef} hits={lines.get(cdef)}, failure line {failed} hits={lines.get(failed)}); "
            "libtidy.so.58 is not loadable in this PHP, so render coverage would be fiction"
        )


def write_lcov(merged, path):
    total_lines = 0
    total_covered = 0
    with open(path, "w", encoding="utf-8") as out:
        for rel in sorted(merged):
            lines = merged[rel]
            covered = sum(1 for hits in lines.values() if hits > 0)
            total_lines += len(lines)
            total_covered += covered
            out.write("TN:\n")
            out.write(f"SF:{rel}\n")
            for ln in sorted(lines):
                out.write(f"DA:{ln},{max(lines[ln], 0)}\n")
            out.write(f"LF:{len(lines)}\n")
            out.write(f"LH:{covered}\n")
            out.write("end_of_record\n")
    return total_covered, total_lines


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--php", default=os.environ.get("PHP", "php"))
    parser.add_argument("--out", default=os.path.join(REPO, "coverage"))
    args = parser.parse_args()
    os.makedirs(args.out, exist_ok=True)
    with tempfile.TemporaryDirectory() as tmpdir:
        corpus, count = build_corpus(tmpdir)
        maps = [run_mode(args.php, mode, corpus, tmpdir) for mode in MODES]
        check_stage2(merge(maps))
        for mode in ("contracts", "no-ffi", "disabled-ffi", "empty-save"):
            maps.append(run_mode(args.php, mode, os.devnull, tmpdir))
    merged = merge(maps)
    covered, total = write_lcov(merged, os.path.join(args.out, "lcov.info"))
    pct = 100.0 * covered / total if total else 0.0
    summary = (
        f"corpus cases: {count} (modes: {', '.join(MODES)})\n"
        f"implementation line coverage: {covered}/{total} = {pct:.2f}%\n"
        f"files in surface: {len(merged)}\n"
    )
    sys.stdout.write(summary)
    with open(os.path.join(args.out, "summary.txt"), "w", encoding="utf-8") as fh:
        fh.write(summary)
    return 0


if __name__ == "__main__":
    sys.exit(main())

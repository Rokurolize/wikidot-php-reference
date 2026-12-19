#!/usr/bin/env python3
"""Measure line coverage of the PHP reference implementation over the conformance corpus.

Runs every case in conformance/*/cases.jsonl through harness/batch.php under PCOV, once per batch mode (render, tokens, expand, render-raw), merges the per-mode line maps, and writes a Clover XML report plus a plain-text summary under coverage/. A line counts as covered when any mode executed it. The reported surface is the implementation itself: text-wiki/ and wikidot-root/ (harness and scripts are tooling and are excluded).

Requires PHP with the pcov extension and, for faithful render modes, CLI FFI with libtidy.so.58 reachable by Text/Wiki/Internal/Stage2Purifier.php. The run fails loudly when a mode produces no coverage data or when the Stage 2 FFI path did not engage (the FFI::cdef line of Stage2Purifier.php uncovered while its failure branch is covered), because a render without libtidy silently degrades to the unrepaired Stage 1 fragment and its coverage would be fiction.

Usage: python3 scripts/run_coverage.py [--php php] [--out coverage]
Exit status is 0 on a complete measurement; coverage percentage itself never fails the run.
"""

import argparse
import json
import os
import subprocess
import sys
import tempfile
import xml.etree.ElementTree as ET

REPO = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
MODES = ("render", "tokens", "expand", "render-raw")
SURFACE_PREFIXES = ("text-wiki/", "wikidot-root/")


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
    return corpus, count


def run_mode(php, mode, corpus, tmpdir):
    out_json = os.path.join(tmpdir, f"cov-{mode}.json")
    cmd = [
        php,
        "-d", "pcov.enabled=1",
        "-d", f"pcov.directory={REPO}",
        os.path.join(REPO, "scripts", "coverage_batch.php"),
        mode,
        out_json,
    ]
    env = dict(os.environ, OFFLINE_LOCK="1", WIKIDOT_LIVE_DISABLED="1")
    with open(corpus, encoding="utf-8") as stdin:
        proc = subprocess.run(cmd, stdin=stdin, stdout=subprocess.DEVNULL,
                              stderr=subprocess.PIPE, text=True, env=env, cwd=REPO)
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
    failed = next(i for i, line in enumerate(src, 1) if "$ffiFailed = true" in line)
    if lines.get(cdef, 0) <= 0 or lines.get(failed, 0) > 0:
        raise SystemExit(
            "run_coverage: Stage 2 FFI did not engage "
            f"(FFI::cdef line {cdef} hits={lines.get(cdef)}, failure line {failed} hits={lines.get(failed)}); "
            "libtidy.so.58 is not loadable in this PHP, so render coverage would be fiction"
        )


def write_clover(merged, path):
    coverage = ET.Element("coverage")
    project = ET.SubElement(coverage, "project")
    total_stmts = 0
    total_covered = 0
    for rel in sorted(merged):
        lines = merged[rel]
        covered = sum(1 for hits in lines.values() if hits > 0)
        total_stmts += len(lines)
        total_covered += covered
        file_el = ET.SubElement(project, "file", {"name": rel})
        for ln in sorted(lines):
            ET.SubElement(file_el, "line", {
                "num": str(ln), "type": "stmt", "count": str(max(lines[ln], 0)),
            })
        ET.SubElement(file_el, "metrics", {
            "loc": str(len(lines)), "ncloc": str(len(lines)), "classes": "0",
            "methods": "0", "coveredmethods": "0", "conditionals": "0",
            "coveredconditionals": "0", "statements": str(len(lines)),
            "coveredstatements": str(covered), "elements": str(len(lines)),
            "coveredelements": str(covered),
        })
    ET.SubElement(project, "metrics", {
        "files": str(len(merged)), "loc": str(total_stmts), "ncloc": str(total_stmts),
        "classes": "0", "methods": "0", "coveredmethods": "0", "conditionals": "0",
        "coveredconditionals": "0", "statements": str(total_stmts),
        "coveredstatements": str(total_covered), "elements": str(total_stmts),
        "coveredelements": str(total_covered),
    })
    ET.ElementTree(coverage).write(path, encoding="utf-8", xml_declaration=True)
    return total_covered, total_stmts


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--php", default=os.environ.get("PHP", "php"))
    parser.add_argument("--out", default=os.path.join(REPO, "coverage"))
    args = parser.parse_args()
    os.makedirs(args.out, exist_ok=True)
    with tempfile.TemporaryDirectory() as tmpdir:
        corpus, count = build_corpus(tmpdir)
        maps = [run_mode(args.php, mode, corpus, tmpdir) for mode in MODES]
    merged = merge(maps)
    check_stage2(merged)
    covered, total = write_clover(merged, os.path.join(args.out, "clover.xml"))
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

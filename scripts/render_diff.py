#!/usr/bin/env python3
"""Compare this working tree with a base revision over the whole input corpus.

This is the differential that Gates 1 and 3 in AGENTS.md ask for. It feeds the same inputs to harness/batch.php of both trees and reports every case whose output differs. The inputs are all sources under conformance/ plus any JSONL file given with --corpus (one object per line, with "source" and "id" or "case_id").

Usage:
    python3 scripts/render_diff.py                                  # all modes, against origin/main
    python3 scripts/render_diff.py --mode render --show 5
    python3 scripts/render_diff.py --corpus pages.jsonl --sample 2000
Exit status is 0 when nothing differs.
"""
from __future__ import annotations

import argparse
import difflib
import hashlib
import json
import os
import subprocess
import sys
import tempfile
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path

import run_coverage

REPO_ROOT = Path(__file__).resolve().parents[1]
MODES = ("expand", "tokens", "render-raw", "render")
INPUT_FIELDS = ("source", "tags", "page", "slug", "users", "files", "private_sites")


def load_inputs(paths, sample=0):
    """Read distinct inputs. The id becomes "<file>:<id>" so that a report names its origin."""
    seen = {}
    for path in paths:
        with open(path, encoding="utf-8") as lines:
            for case in map(json.loads, filter(str.strip, lines)):
                add_input(seen, f"{path.parent.name}/{path.name}:{case.get('id', case.get('case_id'))}", case)
    inputs = sorted(seen.values(), key=lambda case: case["key"])
    return inputs[:sample] if sample else inputs


def add_input(seen, label, case):
    fields = {name: case[name] for name in INPUT_FIELDS if case.get(name)}
    key = hashlib.sha256(json.dumps(fields, sort_keys=True).encode()).hexdigest()
    seen.setdefault(key, {"source": "", **fields, "id": label, "key": key})


def conformance_inputs():
    paths = sorted((REPO_ROOT / "conformance").glob("*/**/cases.jsonl"))
    inputs = load_inputs(paths)
    seen = {case["key"]: case for case in inputs}
    for case in run_coverage.archived_cases():
        add_input(seen, case["id"], case)
    return sorted(seen.values(), key=lambda case: case["key"])


def extract_tree(revision, target):
    archive = subprocess.run(
        ["git", "archive", "--format=tar", revision, "text-wiki", "wikidot-root", "harness"],
        cwd=REPO_ROOT, check=True, capture_output=True,
    ).stdout
    subprocess.run(["tar", "-xf", "-"], cwd=target, input=archive, check=True)


def run_shard(tree, mode, shard, timeout):
    lines = "".join(json.dumps(case) + "\n" for case in shard)
    proc = subprocess.run(
        ["php", "harness/batch.php", mode], cwd=tree, input=lines, capture_output=True, text=True, timeout=timeout,
        env=dict(os.environ, OFFLINE_LOCK="1", WIKIDOT_LIVE_DISABLED="1"),
    )
    rows = [json.loads(line) for line in proc.stdout.split("\n") if line]
    if proc.returncode or len(rows) != len(shard):
        last = shard[min(len(rows), len(shard) - 1)]["id"]
        raise SystemExit(f"{tree}: {mode} stopped after {len(rows)}/{len(shard)} rows near {last}: {proc.stderr[-500:]}")
    return rows


def split_shards(inputs, count):
    """Deal inputs by size so that the shards take about equally long."""
    shards = [[] for _ in range(min(count, len(inputs)))]
    for index, case in enumerate(sorted(inputs, key=lambda case: -len(case["source"]))):
        shards[index % len(shards)].append(case)
    return shards


def compare(base, head, modes, inputs, jobs, timeout):
    """Yield (mode, case, base output, head output) for every difference."""
    shards = split_shards(inputs, jobs)
    with ThreadPoolExecutor(jobs) as pool:
        work = [(mode, shard, pool.submit(run_shard, base, mode, shard, timeout),
                 pool.submit(run_shard, head, mode, shard, timeout)) for mode in modes for shard in shards]
        for mode, shard, old, new in work:
            for case, before, after in zip(shard, old.result(), new.result()):
                if before != after:
                    yield mode, case, before, after


def describe(row):
    return row.get("output", row.get("error", ""))


def main(argv=None):
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    parser.add_argument("--base", default="origin/main")
    parser.add_argument("--mode", action="append", choices=MODES, help="repeatable; default: all four")
    parser.add_argument("--corpus", action="append", type=Path, help="JSONL inputs to use instead of conformance/")
    parser.add_argument("--sample", type=int, default=0, help="use only this many inputs, chosen by hash")
    parser.add_argument("--jobs", type=int, default=min(os.cpu_count() or 4, 16))
    parser.add_argument("--timeout", type=float, default=300)
    parser.add_argument("--show", type=int, default=3, help="print this many diffs per mode")
    args = parser.parse_args(argv)
    inputs = load_inputs(args.corpus, args.sample) if args.corpus else conformance_inputs()
    modes = args.mode or MODES
    changed = dict.fromkeys(modes, 0)
    with tempfile.TemporaryDirectory() as base:
        extract_tree(args.base, base)
        for mode, case, before, after in compare(base, REPO_ROOT, modes, inputs, args.jobs, args.timeout):
            changed[mode] += 1
            if changed[mode] <= args.show:
                print(f"--- {mode} {case['id']}\nsource: {case['source'][:400]!r}")
                print("\n".join(list(difflib.unified_diff(
                    describe(before).splitlines(), describe(after).splitlines(), "base", "head", lineterm="", n=1))[:30]))
    print(f"{len(inputs)} inputs against {args.base}: " + ", ".join(f"{mode} {count} changed" for mode, count in changed.items()))
    return 1 if any(changed.values()) else 0


if __name__ == "__main__":
    sys.exit(main())

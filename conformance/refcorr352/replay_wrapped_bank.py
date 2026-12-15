#!/usr/bin/env python3
"""Optional offline replay of Gate 2 with the REFCORR94 batch wrapper restored."""
import argparse
import hashlib
import importlib.util
import json
import os
from pathlib import Path
import subprocess
import sys
import tempfile
import time

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]
DUPLICATE = "ftml-c-live-batch-results::inline-ul-prose-eof"


def restore_context(bank):
    original = json.loads((HERE.parent / "refcorr94/captures.json").read_text())["cases"]["i2456-inline-ul-prose-eof"]
    cases = json.loads((HERE / "captures.json").read_text())["cases"]
    wrapped, = [r for r in cases if r["id"] == "refcorr352-ab10"]
    row, = [r for r in bank if r["id"] == DUPLICATE]
    if (row.get("wrapped_in_case_div") is not True or row["url"] != original["live_page"]
            or str(row["revision_id"]) != original["revision_id"] or original["revision_id"] != "1548860573"
            or row["source"] != original["source"] or row["live_html"] != original["live_html"]):
        raise ValueError("External record does not match the frozen REFCORR94 batch fragment")
    source = '[[div class="case-inline-ul-prose-eof"]]\n' + row["source"] + '\n[[/div]]'
    html = '<div class="case-inline-ul-prose-eof">\n' + row["live_html"] + '\n</div>'
    if (wrapped["saved_source_matches"] is not True or source != wrapped["source"]
            or hashlib.sha256(source.encode()).hexdigest() != wrapped["source_sha256"]
            or html != wrapped["live_html"]):
        raise ValueError("Restored source or HTML disagrees with the independent saved page")
    # Keep the standalone override and every other bank entry unaltered.
    digest = hashlib.sha256((source + "\0" + html).encode()).hexdigest()
    return [dict(r, source=source, live_html=html, case_sha256=digest) if r is row else r for r in bank]


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("gate", type=Path, help="Path to the external php-ref-refactor-gate.py")
    parser.add_argument("--base-ref", default="origin/main")
    args = parser.parse_args()
    os.environ.update(OFFLINE_LOCK="1", WIKIDOT_LIVE_DISABLED="1")
    spec = importlib.util.spec_from_file_location("refactor_gate", args.gate.resolve())
    gate = importlib.util.module_from_spec(spec)
    sys.modules[spec.name] = gate
    spec.loader.exec_module(gate)
    base = subprocess.check_output(["git", "rev-parse", "--verify", args.base_ref], cwd=ROOT, text=True).strip()
    start = time.monotonic()
    prover = gate.load_prover_module()
    raw = gate.harvest_exhaustive_live_bank(prover, ROOT, workers=16)
    bank = restore_context(raw)
    with tempfile.TemporaryDirectory() as tmp:
        runner = Path(tmp) / "dynamic_php_runner.php"
        runner.write_text(gate.DYNAMIC_PHP_RUNNER, encoding="utf-8")
        tree = gate.BaseWorktreeManager(ROOT, base, Path(tmp))
        try:
            result = gate.run_gate2_live_prover(
                repo=ROOT, base_sha=base, base_wt=tree, runner_php=runner, tier=3,
                workers=16, case_timeout=5.0, cache_conn=None,
                prefetched=(prover, bank, time.monotonic() - start),
            )
        finally:
            tree.cleanup()
    print(json.dumps(dict(base=base, restored=DUPLICATE, original_count=len(raw), result=result), indent=2))
    if not result["passed"] or result["total_cases"] != len(raw):
        raise SystemExit(1)


if __name__ == "__main__":
    main()

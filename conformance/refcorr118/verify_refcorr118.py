#!/usr/bin/env python3
"""Verify REFCORR118: duplicate [[table]] opener with single-newline seam.

Offline verifier (zero live HTTP calls): replays captures.json cases through
harness/batch.php render and compares byte-exact (stripped). The correction
case is pinned to the pre-existing live-backed ftml fixture
test/table/newline-duplicate-openers-last-opens (commit ffe339198); adjacent
and spaced controls are pinned to live bank rows refcorr85::1902 and
refcorr97::i2617-spaced-dup-table. Two-newline-seam and attributed-inner
controls record current literal behavior (no live claim).
"""
import json
import subprocess
import sys
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]


def main() -> int:
    data = json.loads((HERE / "captures.json").read_text(encoding="utf-8"))
    prov = data.get("provenance", {})
    assert prov.get("round") == "REFCORR118", f"unexpected round: {prov.get('round')}"
    assert prov.get("saved_source_matches") is True
    cases = data.get("cases", {})
    assert cases, "no cases"

    payload = "".join(
        json.dumps({"id": cid, "source": cases[cid]["source"]}, ensure_ascii=False) + "\n"
        for cid in sorted(cases)
    )
    proc = subprocess.run(
        ["php", str(ROOT / "harness" / "batch.php"), "render"],
        input=payload, text=True, capture_output=True, timeout=60, cwd=ROOT,
    )
    assert proc.returncode == 0, proc.stderr[:500]
    outs = {}
    for line in proc.stdout.splitlines():
        if line.strip():
            row = json.loads(line)
            outs[row["id"]] = row.get("output", "")

    ledger = json.loads((HERE.parent / "superseded_overrides.json").read_text(encoding="utf-8"))
    overrides = {cid: row["expected_html"] for cid, row in ledger[HERE.name].items()}
    failures = []
    for cid, case in sorted(cases.items()):
        got = outs.get(cid, "").strip()
        want = overrides.get(cid, case["expected_html"]).strip()
        if got != want:
            failures.append(cid)
            print(f"FAIL {cid}\n  want: {want!r}\n  got:  {got!r}")
        else:
            print(f"PASS {cid} ({case.get('classification', '?')})")
    print(f"REFCORR118: {len(cases) - len(failures)}/{len(cases)} pass failures={failures}")
    return 1 if failures else 0


if __name__ == "__main__":
    sys.exit(main())

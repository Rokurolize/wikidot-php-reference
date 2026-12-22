#!/usr/bin/env python3
"""Verify the live-backed subarray math environment capture."""

import hashlib
import json
import subprocess
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]


def main() -> int:
    cases = [
        json.loads(line)
        for line in (HERE / "cases.jsonl").read_text(encoding="utf-8").splitlines()
        if line.strip()
    ]
    captures = json.loads((HERE / "captures.json").read_text(encoding="utf-8"))
    expected = json.loads((HERE / "expected.json").read_text(encoding="utf-8"))
    assert len(cases) == 1
    case = cases[0]
    cid = case["id"]
    capture = captures["cases"][cid]
    assert captures["provenance"]["round"] == "REFCORR379"
    assert captures["provenance"]["saved_source_matches"] is True
    assert capture["saved_source_matches"] is True
    assert capture["stable"] is True
    assert capture["source"] == case["source"]
    digest = hashlib.sha256(case["source"].encode()).hexdigest()
    assert digest == case["source_sha256"] == capture["source_sha256"]
    assert case["slug"] == capture["slug"] == "www-doc-fix-ftml-20261222-subarray-math-env"
    assert case["page_id"] == capture["page_id"] == "1470382885"
    assert capture["revision_id"] == "1549186913"
    assert capture["timestamp"] == "2026-12-22T08:05:31Z"
    assert capture["live_html"] == expected[cid]
    assert '\\begin{subarray} x \\end{subarray}' in capture["live_html"]
    assert "Unsupported math environment" not in capture["live_html"]

    result = subprocess.run(
        ["php", "harness/batch.php", "render"],
        cwd=ROOT,
        input=json.dumps({"id": cid, "source": case["source"]}) + "\n",
        text=True,
        capture_output=True,
        timeout=5,
        check=True,
    )
    row = json.loads(result.stdout)
    assert row["id"] == cid and row["output"] == expected[cid]
    print("PASS: REFCORR379 verified 1/1 cases.")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())

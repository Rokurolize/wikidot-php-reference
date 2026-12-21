#!/usr/bin/env python3
"""Verify the saved B1 page and isolation of its user directory."""

import hashlib
import json
import subprocess
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]


def main():
    case = json.loads((HERE / "cases.jsonl").read_text(encoding="utf-8"))
    captures = json.loads((HERE / "captures.json").read_text(encoding="utf-8"))
    expected = json.loads((HERE / "expected.json").read_text(encoding="utf-8"))
    cid = case["id"]
    capture = captures["cases"][cid]
    assert captures["provenance"]["round"] == "REFCORR376"
    assert captures["provenance"]["saved_source_matches"] is True
    assert capture["saved_source_matches"] is True
    assert capture["source"] == case["source"]
    digest = hashlib.sha256(case["source"].encode()).hexdigest()
    assert digest == case["source_sha256"] == capture["source_sha256"]
    assert capture["page_id"] == "1470381744" and capture["revision_id"] == 1549181146
    assert capture["live_html"] == expected[cid]
    control = {"id": "default", "source": "[[user xay]] [[user xiy]]"}
    batch = [control, case, control]
    result = subprocess.run(
        ["php", "harness/batch.php", "render"],
        cwd=ROOT,
        input="".join(json.dumps(row) + "\n" for row in batch),
        text=True,
        capture_output=True,
        timeout=5,
        check=True,
    )
    before, actual, after = map(json.loads, result.stdout.splitlines())
    assert before == after and before["output"].count('class="printuser"') == 2
    assert actual["id"] == cid and actual["output"] == expected[cid]
    print("PASS: REFCORR376 verified 1/1 cases.")


if __name__ == "__main__":
    main()

#!/usr/bin/env python3
"""Verify REFCORR383: let unscored uppercase [[UL]]/[[OL]] items reach Deflist before Newline."""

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
    assert captures["provenance"]["round"] == "REFCORR383"
    assert captures["provenance"]["saved_source_matches"] is True
    assert len(cases) == 3
    ids = [c["id"] for c in cases]
    assert set(ids) == set(captures["cases"]) == set(expected)

    for case in cases:
        cid = case["id"]
        cap = captures["cases"][cid]
        assert cap["saved_source_matches"] is True
        assert cap["source"] == case["source"]
        digest = hashlib.sha256(case["source"].encode("utf-8")).hexdigest()
        assert digest == case["source_sha256"] == cap["source_sha256"]
        assert cap["page_id"] == case["page_id"]
        assert cap["revision_id"] and cap["timestamp"]
        assert cap["live_html"] == expected[cid]

    payload = "".join(
        json.dumps({"id": c["id"], "source": c["source"], "page": c["slug"]}) + "\n"
        for c in cases
    )
    proc = subprocess.run(
        ["php", "harness/batch.php", "render"],
        cwd=ROOT,
        input=payload,
        text=True,
        capture_output=True,
        timeout=10,
        check=True,
    )
    rows = {r["id"]: r["output"] for r in (json.loads(l) for l in proc.stdout.splitlines() if l.strip())}
    for cid in ids:
        assert rows[cid] == expected[cid] == captures["cases"][cid]["live_html"], (
            f"{cid}: expected {expected[cid]!r}, got {rows[cid]!r}"
        )
    print(f"PASS: REFCORR383 verified {len(ids)}/{len(ids)} cases.")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())

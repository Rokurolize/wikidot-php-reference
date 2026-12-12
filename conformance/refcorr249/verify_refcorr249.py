#!/usr/bin/env python3
"""Verify REFCORR249: Anchor (#665) & Anchor/Divalign/Paragraph (#666) live-parity fixes."""
from __future__ import annotations

import hashlib
import json
import subprocess
import sys
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]


def sha256(text: str) -> str:
    return hashlib.sha256(text.encode("utf-8")).hexdigest()


def run_batch(repo_root: Path, cases: list[dict]) -> dict[str, str]:
    payload = "".join(
        json.dumps({"id": c["id"], "source": c["source"]}, ensure_ascii=False) + "\n"
        for c in cases
    )
    proc = subprocess.run(
        ["php", str(repo_root / "harness" / "batch.php"), "render"],
        input=payload,
        text=True,
        capture_output=True,
        cwd=repo_root,
        timeout=60,
        check=True,
    )
    out: dict[str, str] = {}
    for line in proc.stdout.splitlines():
        if line.strip():
            row = json.loads(line)
            out[row["id"]] = row.get("output", "").strip()
    return out


def main() -> int:
    cases = [
        json.loads(line)
        for line in (HERE / "cases.jsonl").read_text(encoding="utf-8").splitlines()
        if line.strip()
    ]
    expected = json.loads((HERE / "expected.json").read_text(encoding="utf-8"))
    captures = json.loads((HERE / "captures.json").read_text(encoding="utf-8"))

    assert len(cases) == 16, f"expected 16 cases, got {len(cases)}"
    prov = captures.get("provenance", {})
    assert prov.get("round") == "REFCORR249"
    assert prov.get("saved_source_matches") is True
    cap_cases = captures.get("cases", {})

    for c in cases:
        cid = c["id"]
        assert sha256(c["source"]) == c["source_sha256"], f"sha256 mismatch for {cid}"
        assert cid in expected, f"missing expected for {cid}"
        assert cid in cap_cases, f"missing capture for {cid}"
        assert cap_cases[cid]["source"] == c["source"], f"capture source mismatch for {cid}"
        assert cap_cases[cid]["saved_source_matches"] is True, f"saved_source_matches false for {cid}"
        assert cap_cases[cid]["live_html"].strip() == expected[cid].strip(), f"live != expected for {cid}"

    current = run_batch(ROOT, cases)
    for c in cases:
        cid = c["id"]
        assert current[cid] == expected[cid].strip(), (
            f"current != expected for {cid}:\n  got={current[cid]!r}\n  exp={expected[cid]!r}"
        )

    print(f"PASS: REFCORR249 verified ({len(cases)}/16 cases)")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())

#!/usr/bin/env python3
"""Verify REFCORR296: live-parity fixes for issues #855, #856, #857.

Offline verifier (zero live HTTP calls): validates captures.json provenance,
cases.jsonl SHA-256 pins, and normalized renders against expected.json and
live_html captures.
"""
from __future__ import annotations

import hashlib
import json
import subprocess
import sys
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]
sys.path.insert(0, str(ROOT / "scripts"))
import live_sandbox_harness as lsh


def sha256(text: str) -> str:
    return hashlib.sha256(text.encode("utf-8")).hexdigest()


def norm(text: str) -> str:
    return lsh.normalize_harness_noise(text)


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
    out = {}
    for line in proc.stdout.splitlines():
        if line.strip():
            row = json.loads(line)
            out[row["id"]] = row.get("output", "").strip()
    return out


def main() -> int:
    captures = json.loads((HERE / "captures.json").read_text(encoding="utf-8"))
    prov = captures.get("provenance", {})
    assert prov.get("round") == "REFCORR296", f"unexpected round: {prov.get('round')}"
    assert prov.get("saved_source_matches") is True

    cases = [
        json.loads(line)
        for line in (HERE / "cases.jsonl").read_text(encoding="utf-8").splitlines()
        if line.strip()
    ]
    expected = json.loads((HERE / "expected.json").read_text(encoding="utf-8"))
    cap_cases = captures.get("cases", {})
    assert len(cases) == 14, f"expected 14 cases, got {len(cases)}"

    actual = run_batch(ROOT, cases)
    failures = []
    for c in cases:
        cid = c["id"]
        src = c["source"]
        assert sha256(src) == c["source_sha256"], f"source_sha256 mismatch for {cid}"
        cap = cap_cases[cid]
        assert cap.get("saved_source_matches") is True, f"saved_source_matches not True for {cid}"
        assert cap.get("source_sha256") == c["source_sha256"], f"capture sha256 mismatch for {cid}"
        if norm(actual[cid]) != norm(expected[cid]):
            failures.append(f"{cid}: actual != expected")
        if norm(actual[cid]) != norm(cap["live_html"]):
            failures.append(f"{cid}: actual != live_html")

    if failures:
        print(f"REFCORR296 FAIL ({len(failures)}/{len(cases)}):", file=sys.stderr)
        for f in failures:
            print("  " + f, file=sys.stderr)
        return 1
    print(f"REFCORR296 PASS: {len(cases)}/{len(cases)} cases match expected.json and live captures")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())

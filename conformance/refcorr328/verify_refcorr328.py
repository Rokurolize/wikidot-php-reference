#!/usr/bin/env python3
"""Verify REFCORR328: live-parity fixes for issues #955, #956, and #957
(Deflist plain scored [[a_]] Heading collapse, Anchor scored [[a_]] on heading
line preserving trailing newline before container closers, and deferred outer
[[a]] + sibling scored [[a_]] across heading/deflist and nested blockquotes).

Offline verifier (zero live HTTP calls): validates captures.json provenance,
cases.jsonl SHA-256 pins, and normalized renders against expected.json and
live_html captures.
"""
from __future__ import annotations

import hashlib
import json
import re
import subprocess
import sys
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]
sys.path.insert(0, str(ROOT / "scripts"))
import live_sandbox_harness as lsh

_TOC_ID_RE = re.compile(r'(<h[1-6]) id="toc\d+"')


def sha256(text: str) -> str:
    return hashlib.sha256(text.encode("utf-8")).hexdigest()


def norm(text: str) -> str:
    return _TOC_ID_RE.sub(r"\1", lsh.normalize_harness_noise(text))


def run_batch(repo_root: Path, cases: list[dict]) -> dict[str, str]:
    payload = "".join(
        json.dumps({"id": c["id"], "page": c.get("page", c["id"]), "source": c["source"]}, ensure_ascii=False) + "\n"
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
    assert prov.get("round") == "REFCORR328", f"unexpected round: {prov.get('round')}"
    assert prov.get("saved_source_matches") is True

    cases = [
        json.loads(line)
        for line in (HERE / "cases.jsonl").read_text(encoding="utf-8").splitlines()
        if line.strip()
    ]
    expected = json.loads((HERE / "expected.json").read_text(encoding="utf-8"))
    actual = run_batch(ROOT, cases)

    failures = []
    for c in cases:
        cid = c["id"]
        if sha256(c["source"]) != c["source_sha256"]:
            failures.append(f"{cid}: source_sha256 mismatch")
        cap = captures["cases"].get(cid)
        if not cap or cap["source"] != c["source"] or not cap.get("saved_source_matches"):
            failures.append(f"{cid}: captures.json mismatch")
            continue
        if sha256(cap["live_html"]) != cap["live_html_sha256"]:
            failures.append(f"{cid}: live_html_sha256 mismatch")
        got = actual.get(cid, "")
        if norm(got) != norm(expected.get(cid, "")):
            failures.append(f"{cid}: expected.json mismatch\n  want: {expected.get(cid)!r}\n  got:  {got!r}")
        if norm(got) != norm(cap["live_html"]):
            failures.append(f"{cid}: live_html mismatch")

    if failures:
        for msg in failures:
            print("FAIL:", msg, file=sys.stderr)
        return 1

    print(f"REFCORR328 PASS: {len(cases)}/{len(cases)} live-verified cases matched")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())

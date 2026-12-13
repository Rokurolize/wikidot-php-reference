#!/usr/bin/env python3
"""Verify REFCORR337: Tableadv scored Span/Anchor tail-newline suppression + Html-before-Module pin."""
from __future__ import annotations

import hashlib
import json
import re
import subprocess
import sys
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parent.parent


def sha256(text: str) -> str:
    return hashlib.sha256(text.encode("utf-8")).hexdigest()


def norm_html(html: str) -> str:
    s = html.strip()
    # Normalize random nonce suffix on Wikidot HTML block iframe URLs
    s = re.sub(r'(/html/[0-9a-f]{40})-\d+', r'\1-<NONCE>', s)
    return s


def run_batch(repo_root: Path, cases: list[dict]) -> dict[str, str]:
    payload = "".join(
        json.dumps({"id": c["id"], "source": c["source"], "page": c["page"]}, ensure_ascii=False) + "\n"
        for c in cases
    )
    proc = subprocess.run(
        ["php", str(repo_root / "harness" / "batch.php"), "render"],
        input=payload,
        text=True,
        capture_output=True,
        cwd=str(repo_root),
        check=True,
    )
    out: dict[str, str] = {}
    for line in proc.stdout.splitlines():
        line = line.strip()
        if not line:
            continue
        row = json.loads(line)
        out[str(row["id"])] = str(row["output"]).strip()
    return out


def main() -> int:
    captures = json.loads((HERE / "captures.json").read_text(encoding="utf-8"))
    prov = captures.get("provenance", {})
    assert prov.get("round") == "REFCORR337"
    assert prov.get("saved_source_matches") is True

    cases = [
        json.loads(line)
        for line in (HERE / "cases.jsonl").read_text(encoding="utf-8").splitlines()
        if line.strip()
    ]
    expected = json.loads((HERE / "expected.json").read_text(encoding="utf-8"))

    for c in cases:
        cid = c["id"]
        assert sha256(c["source"]) == c["source_sha256"], f"{cid}: source_sha256 mismatch"
        cap = captures["cases"][cid]
        assert cap["source"] == c["source"], f"{cid}: captures source mismatch"
        assert cap["saved_source_matches"] is True, f"{cid}: saved_source_matches != True"

    actual = run_batch(ROOT, cases)
    failures: list[str] = []
    for c in cases:
        cid = c["id"]
        got = actual.get(cid, "")
        want = expected[cid]
        if norm_html(got) != norm_html(want):
            failures.append(f"{cid}: expected mismatch\n  want: {want!r}\n  got:  {got!r}")
        live = captures["cases"][cid]["live_html"]
        if norm_html(got) != norm_html(live):
            failures.append(f"{cid}: live_html mismatch\n  live: {live!r}\n  got:  {got!r}")

    if failures:
        print("REFCORR337 FAIL:", file=sys.stderr)
        for f in failures:
            print(" ", f, file=sys.stderr)
        return 1

    print(f"REFCORR337 OK: {len(cases)}/{len(cases)} passed")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())

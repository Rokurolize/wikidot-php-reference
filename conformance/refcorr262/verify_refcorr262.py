#!/usr/bin/env python3
"""Verify REFCORR262: Issue #716 (TokenTraits::isStartType() start-notoc live-parity fix).

Offline verifier (zero live HTTP calls): validates cases.jsonl SHA-256 pins,
expected.json normalized renders against the current tree, and captures.json provenance.
"""
from __future__ import annotations

import hashlib
import json
import re
import subprocess
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]


def sha256(text: str) -> str:
    return hashlib.sha256(text.encode("utf-8")).hexdigest()


def norm_html(html: str) -> str:
    s = html.strip()
    s = re.sub(r"https?://d3g0gp89917ko0\.cloudfront\.net/v--[0-9a-f]+/", "/", s)
    return s


def norm_listpages_toc_id(html: str) -> str:
    """Strip heading id=\"tocN\" only when comparing ListPagesModule %%content%% captures."""
    return re.sub(r'<h([1-6]) id="toc\d+">', r"<h\1>", norm_html(html))


def run_batch(repo_root: Path, cases: list[dict]) -> dict[str, str]:
    payload = "".join(
        json.dumps(
            {k: c[k] for k in ("id", "source", "tags", "page") if k in c},
            ensure_ascii=False,
        )
        + "\n"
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

    cap_by_id = {c["id"]: c for c in captures.get("cases", [])}
    got = run_batch(ROOT, cases)

    failures = 0
    for c in cases:
        cid = c["id"]
        cap = cap_by_id.get(cid)
        if cap is None:
            print(f"[FAIL] {cid}: missing from captures.json")
            failures += 1
            continue
        if cap.get("source_sha256") != sha256(c["source"]):
            print(f"[FAIL] {cid}: source_sha256 mismatch")
            failures += 1
            continue
        if cap.get("saved_source_matches") is not True:
            print(f"[FAIL] {cid}: saved_source_matches is not True")
            failures += 1
            continue
        exp_html = norm_html(expected[cid])
        if norm_listpages_toc_id(cap.get("live_html", "")) != norm_listpages_toc_id(exp_html):
            print(f"[FAIL] {cid}: expected.json != captures.json live_html")
            failures += 1
            continue
        got_html = norm_html(got.get(cid, ""))
        if got_html != exp_html:
            print(f"[FAIL] {cid}: render mismatch")
            print(f"  expected: {exp_html!r}")
            print(f"  got     : {got_html!r}")
            failures += 1

    if failures:
        print(f"REFCORR262 FAILED: {len(cases) - failures}/{len(cases)} passed, {failures} failed")
        return 1
    print(f"REFCORR262 PASS: {len(cases)}/{len(cases)} live-verified cases matched")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())

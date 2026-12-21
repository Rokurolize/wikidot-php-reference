#!/usr/bin/env python3
"""Offline conformance verifier for REFCORR374 (Round 36 live tags + residual coverage)."""

import hashlib
import json
import re
import subprocess
import sys
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]


def sha256(text: str) -> str:
    return hashlib.sha256(text.encode("utf-8")).hexdigest()


def norm_html(html: str) -> str:
    s = html.strip()
    s = re.sub(r"tabView[0-9a-f]+", "tabView0", s)
    s = re.sub(r"wiki-tabview-[0-9a-f]+", "wiki-tabview-0", s)
    s = re.sub(r"https?://d3g0gp89917ko0\.cloudfront\.net/v--[0-9a-f]+/", "/", s)
    return s


def run_batch(cases: list[dict]) -> dict[str, str]:
    payload = "".join(
        json.dumps({k: c[k] for k in ("id", "source", "tags", "page") if k in c}, ensure_ascii=False) + "\n"
        for c in cases
    )
    proc = subprocess.run(
        ["php", str(ROOT / "harness" / "batch.php"), "render"],
        input=payload,
        text=True,
        capture_output=True,
        cwd=ROOT,
        timeout=60,
        check=True,
    )
    out = {}
    for line in proc.stdout.splitlines():
        if line.strip():
            row = json.loads(line)
            out[row["id"]] = row.get("output", "").rstrip("\n")
    return out


def main() -> int:
    cases = [json.loads(l) for l in (HERE / "cases.jsonl").read_text(encoding="utf-8").splitlines() if l.strip()]
    captures = json.loads((HERE / "captures.json").read_text(encoding="utf-8"))
    expected = json.loads((HERE / "expected.json").read_text(encoding="utf-8"))
    after_rows = {
        r["id"]: r["output"].rstrip("\n")
        for r in (json.loads(l) for l in (HERE / "after-render.jsonl").read_text(encoding="utf-8").splitlines() if l.strip())
    }

    assert captures["provenance"]["round"] == "REFCORR374"
    assert captures["provenance"]["saved_source_matches"] is True
    assert len(cases) == 5

    got = run_batch(cases)
    for c in cases:
        cid = c["id"]
        cap = captures["cases"][cid]
        assert sha256(c["source"]) == c["source_sha256"] == cap["source_sha256"], cid
        assert sha256(cap["live_html"]) == cap["live_html_sha256"], cid
        assert cap["saved_source_matches"] is True, cid
        assert got[cid] == expected[cid] == after_rows[cid], f"{cid}: expected mismatch"
        assert norm_html(got[cid]) == norm_html(cap["live_html"]), f"{cid}: live mismatch"

    print(f"REFCORR374: {len(cases)}/{len(cases)} passed (live-exact controls verified)")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())

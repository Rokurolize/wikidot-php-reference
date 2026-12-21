#!/usr/bin/env python3
"""Offline conformance verifier for REFCORR369 (P7 Class A controls)."""
import hashlib
import json
import re
import subprocess
import sys
from pathlib import Path

HERE = Path(__file__).resolve().parent
REPO = HERE.parent.parent


def norm_html(s: str) -> str:
    s = s.replace("\r\n", "\n").strip()
    s = re.sub(r"gallery-box-\d+", "gallery-box-ID", s)
    s = re.sub(r"https://d3g0gp89917ko0\.cloudfront\.net/v--[0-9a-f]+/", "/", s)
    s = re.sub(r"//<!\[CDATA\[\n", "", s)
    s = re.sub(r"//\]\]>\n", "", s)
    return s


def main() -> int:
    cases = [
        json.loads(line)
        for line in (HERE / "cases.jsonl").read_text(encoding="utf-8").splitlines()
        if line.strip()
    ]
    expected = json.loads((HERE / "expected.json").read_text(encoding="utf-8"))
    captures = json.loads((HERE / "captures.json").read_text(encoding="utf-8"))
    cap_by_id = {c["id"]: c for c in captures["cases"]}

    for c in cases:
        cid = c["id"]
        sha = hashlib.sha256(c["source"].encode("utf-8")).hexdigest()
        if sha != c["source_sha256"]:
            print(f"FAIL: {cid}: source_sha256 mismatch", file=sys.stderr)
            return 1
        if not cap_by_id[cid].get("saved_source_matches"):
            print(f"FAIL: {cid}: saved_source_matches is not True", file=sys.stderr)
            return 1

    payload = "\n".join(
        json.dumps({"id": c["id"], "source": c["source"], "page": c["page"]}, ensure_ascii=False)
        for c in cases
    ) + "\n"
    proc = subprocess.run(
        ["php", str(REPO / "harness" / "batch.php"), "render"],
        input=payload,
        text=True,
        capture_output=True,
        cwd=REPO,
        check=True,
    )
    actual = {}
    for line in proc.stdout.splitlines():
        if line.strip():
            rec = json.loads(line)
            actual[rec["id"]] = rec["output"]

    failures = []
    for c in cases:
        cid = c["id"]
        got = actual[cid].strip()
        exp = expected[cid].strip()
        if got != exp:
            failures.append((cid, "expected.json", exp, got))
        elif norm_html(got) != norm_html(cap_by_id[cid]["live_html"]):
            failures.append((cid, "live_html", norm_html(cap_by_id[cid]["live_html"]), norm_html(got)))

    if failures:
        for cid, kind, want, got in failures:
            print(f"FAIL: {cid}: {kind} mismatch\n  want: {want!r}\n  got:  {got!r}", file=sys.stderr)
        return 1

    print(f"REFCORR369: {len(cases)}/{len(cases)} passed")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())

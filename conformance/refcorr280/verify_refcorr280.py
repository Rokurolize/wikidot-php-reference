#!/usr/bin/env python3
"""Offline conformance verifier for REFCORR280 (#786-#791)."""
import json
import re
import subprocess
import sys
from pathlib import Path

HERE = Path(__file__).resolve().parent
REPO = HERE.parent.parent


def norm_html(s: str) -> str:
    s = s.replace("\r\n", "\n").strip()
    s = re.sub(r'<h([1-6]) id="toc\d+">', r'<h\1>', s)
    s = re.sub(r'id="wiki-tabview-[0-9a-f]+"', 'id="wiki-tabview-ID"', s)
    s = re.sub(r'id="wiki-tab-\d+-(\d+)"', r'id="wiki-tab-0-\1"', s)
    s = re.sub(r'href="#wiki-tab-\d+-(\d+)"', r'href="#wiki-tab-0-\1"', s)
    s = re.sub(r'https://d3g0gp89917ko0\.cloudfront\.net/v--[0-9a-f]+/', '/', s)
    s = re.sub(r'tabView[0-9a-f]+', 'tabView0', s)
    s = re.sub(r'wiki-tabview-[0-9a-f]+', 'wiki-tabview-0', s)
    return s


def main() -> int:
    cases = [
        json.loads(line)
        for line in (HERE / "cases.jsonl").read_text(encoding="utf-8").splitlines()
        if line.strip()
    ]
    expected = json.loads((HERE / "expected.json").read_text(encoding="utf-8"))
    payload = "\n".join(json.dumps({"id": c["id"], "source": c["source"]}) for c in cases) + "\n"
    proc = subprocess.run(
        ["php", str(REPO / "harness" / "batch.php"), "render"],
        input=payload,
        text=True,
        capture_output=True,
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
        exp = norm_html(expected[cid])
        got = norm_html(actual[cid])
        if exp != got:
            failures.append((cid, exp, got))

    if failures:
        for cid, exp, got in failures:
            print(f"FAIL {cid}:\n  EXP: {exp!r}\n  GOT: {got!r}", file=sys.stderr)
        print(f"REFCORR280 FAIL: {len(cases) - len(failures)}/{len(cases)} passed", file=sys.stderr)
        return 1

    print(f"REFCORR280 PASS: {len(cases)}/{len(cases)} live-verified cases matched")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())

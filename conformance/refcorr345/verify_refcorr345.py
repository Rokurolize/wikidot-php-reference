#!/usr/bin/env python3
"""Offline conformance verifier for REFCORR345."""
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
    s = re.sub(r'footnoteref-\d+-(\d+)', r'footnoteref-\1', s)
    s = re.sub(r'footnote-\d+-(\d+)', r'footnote-\1', s)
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
    overrides = json.loads((HERE.parent / "superseded_overrides.json").read_text(encoding="utf-8"))
    expected.update({cid: row["expected_html"] for cid, row in overrides["refcorr345"].items()})
    captures = json.loads((HERE / "captures.json").read_text(encoding="utf-8"))
    cap_by_id = {c["id"]: c for c in captures["cases"]}

    for c in cases:
        cid = c["id"]
        sha = hashlib.sha256(c["source"].encode("utf-8")).hexdigest()
        if sha != c["source_sha256"]:
            print(f"FAIL: {cid}: source_sha256 mismatch", file=sys.stderr)
            return 1
        if cap_by_id[cid].get("classification") == "correction" and not cap_by_id[cid].get("saved_source_matches"):
            print(f"FAIL: {cid}: saved_source_matches is not True", file=sys.stderr)
            return 1

    # No per-case page name: the supplied live capture serves
    # /local--files//p.png (empty page segment), matching the harness
    # default when "page" is absent.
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
        got = norm_html(actual[cid])
        exp = norm_html(expected[cid])
        if got != exp:
            failures.append((cid, "expected.json", exp, got))
        elif cap_by_id[cid].get("classification") == "correction":
            live = norm_html(cap_by_id[cid]["live_html"])
            if got != live:
                failures.append((cid, "live_html", live, got))

    if failures:
        for cid, kind, want, got in failures:
            print(f"FAIL: {cid}: {kind} mismatch\n  want: {want!r}\n  got:  {got!r}", file=sys.stderr)
        print(f"REFCORR345: {len(cases) - len(failures)}/{len(cases)} passed, {len(failures)} failed", file=sys.stderr)
        return 1

    print(f"REFCORR345: {len(cases)}/{len(cases)} passed")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())

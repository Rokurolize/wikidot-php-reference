#!/usr/bin/env python3
"""Verify slim ExplicitListParser REFCORR12 nested-uppercase flattening.

Offline verifier (zero live HTTP calls; no live captures claimed): expected
values derive from the frozen snapshot-129 differential probe (s129's
REFCORR12 flattening: a nested raw-case opener inside an open item is an
item boundary — its items become siblings in the outer list and its closer
is swallowed), keeping this tree's post-#155 tidy whitespace.

Shape: ``[[ol]][[li]]t[[UL]][[li]]b[[/li]][[/UL]][[/li]][[/ol]]`` — s129
emits two sibling items (`t`, `b`); the slim parser left a literal
``[[/li]]`` inside the second item.
"""
import json
import subprocess
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]

CASES = {
    # Flatten shapes (RED before the flatten guard).
    "flat-nobq": "[[ol]][[li]]*[[UL]][[li]]b[[/li]][[/UL]][[/li]][[/ol]]",
    "flat-bq": "> [[ol]][[li]]*[[UL]][[li]]b[[/li]][[/UL]][[/li]][[/ol]]",
    "flat-ol-inner": "[[ul]][[li]]t[[OL]][[li]]b[[/li]][[/OL]][[/li]][[/ul]]",
    # Controls (must not move).
    "ctrl-lower-nested": "[[ol]][[li]]*[[ul]][[li]]b[[/li]][[/ul]][[/li]][[/ol]]",
    "ctrl-top-upper": "[[UL]]\n[[LI]]A[[/LI]]\n[[LI]]B[[/LI]]\n[[/UL]]\n\nAFTER",
    "ctrl-two-items": "[[ul]][[li]]a[[/li]][[li]]b[[/li]][[/ul]]",
}

EXPECTED = {
    "flat-nobq": "<ol>\n<li>*</li>\n<li>b</li>\n</ol>\n<br />",
    "flat-bq": "<blockquote>\n<ol>\n<li>*</li>\n<li>b</li>\n</ol>\n<br /></blockquote>",
    "flat-ol-inner": "<ul>\n<li>t</li>\n<li>b</li>\n</ul>\n<br />",
    "ctrl-lower-nested": "<ol>\n<li>*\n<ul>\n<li>b</li>\n</ul>\n</li>\n</ol>\n<br />",
    # REFCORR394: standalone saved pages close the list; the old pin came from a cut-up batch page.
    "ctrl-top-upper": "<ul>\n<li>A</li>\n<li>B<br />\nAFTER</li>\n</ul>",
    "ctrl-two-items": "<ul>\n<li>a</li>\n<li>b</li>\n</ul>\n<br />",
}


def main() -> int:
    payload = "".join(
        json.dumps({"id": cid, "source": src}, ensure_ascii=False) + "\n"
        for cid, src in CASES.items()
    )
    proc = subprocess.run(
        ["php", str(ROOT / "harness" / "batch.php"), "render"],
        input=payload,
        text=True,
        capture_output=True,
        cwd=ROOT,
        timeout=30,
        check=True,
    )
    actual = {}
    for line in proc.stdout.splitlines():
        if line.strip():
            row = json.loads(line)
            actual[row["id"]] = row.get("output", "").strip()

    failures = []
    for cid, exp in EXPECTED.items():
        got = actual.get(cid)
        if got != exp:
            failures.append(f"{cid}: output mismatch\n  expected: {exp!r}\n  actual:   {got!r}")

    if failures:
        for msg in failures:
            print("FAIL:", msg, file=sys.stderr)
        return 1

    print(f"PASS: slim nested-upper verified {len(EXPECTED)}/{len(EXPECTED)} cases (3 flatten + 3 controls).")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())

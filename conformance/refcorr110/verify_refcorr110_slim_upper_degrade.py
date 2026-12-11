#!/usr/bin/env python3
"""Verify slim ExplicitListParser uppercase-degrade parity with snapshot-129.

Offline verifier (zero live HTTP calls; no live captures claimed): expected
values derive from a differential probe of the frozen snapshot-129 tree
(``harness/batch.php render``), keeping this tree's post-#155 tidy
whitespace. Found by seeded differential fuzzing (50k cases, seed
20261209): an uppercase opener with no item whose would-be closer is
absorbed degrades to bare prose in s129 — the opener (and the swallowed
closer) are stripped, leaving the body text. The slim parser kept the
opener literal (``[[UL]]A<br />``) because PR #162's EOF flush raw-emits
no-item uppercase openers. Cross-type closers (``[[OL]]A[[/ul]]``) take
the same degrade path in s129's synthetic handling: with no lowercase
opener to pair, the bottom-most uppercase opener absorbs the closer
(stripped when item-less; trailing break when items exist).

Controls pin the neighbouring shapes that must not move: uppercase with
no closer at all stays literal, uppercase with items stays a list.
"""
import json
import subprocess
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]

CASES = {
    # Degrade shapes (RED before the absorbed-close strip).
    "deg-upper-alone": "[[UL]]A[[/UL]]",
    "deg-after-native": "* a\n# b\n[[UL]]c[[/ul]]",
    "deg-shielded-lower": "[[ul]]A[[UL]]B[[/ul]]",
    "deg-blockquote-ol": ">> [[OL]]AFTER[[/OL]]",
    "deg-absorbed-outer": "[[UL]]A[[ul]]B[[/ul]][[/UL]]",
    "deg-cross-bq": "> [[OL]]`c`[[/ul]]tail",
    "deg-cross-alone": "[[OL]]A[[/ul]]",
    # Controls (must not move).
    "deg-cross-items": "[[OL]][[li]]a[[/li]][[/ul]]",
    "ctrl-upperalone": "[[UL]]A",
    "ctrl-upper-items": "[[UL]][[li]]a[[/li]][[/ul]]",
    "ctrl-two-items": "[[ul]][[li]]a[[/li]][[li]]b[[/li]][[/ul]]",
}

EXPECTED = {
    "deg-upper-alone": "A<br />",
    "deg-after-native": "<ul>\n<li>a</li>\n</ul>\n<ol>\n<li>b</li>\n</ol>\nc<br />",
    # SUPERSEDED by REFCORR123 (#176): live saved-page verification
    # (w34-s4-a4 on sandbox-for-codex.wikidot.com) disproved s129's "[[ul]]AB<br />".
    "deg-shielded-lower": '<ul>\n<li style="list-style: none">A[[UL]]B</li>\n</ul>\n<br />',
    "deg-blockquote-ol": "<blockquote>\n<blockquote>AFTER<br /></blockquote>\n</blockquote>",
    # s129 strips the outer [[UL]]/[[/UL]] pair; the Paragraph rule keeps
    # its single "\n" between loose text A and the inner block (as in
    # verify_refcorr110_slim_s129_divergences.py absorbed-shield case).
    "deg-absorbed-outer": 'A\n<ul>\n<li style="list-style: none">B</li>\n</ul>\n<br />',
    "deg-cross-bq": "<blockquote>\n<p>`c`tail</p>\n</blockquote>",
    "deg-cross-alone": "A<br />",
    "deg-cross-items": "<ul>\n<li>a<br />",
    "ctrl-upperalone": "<p>[[UL]]A</p>",
    "ctrl-upper-items": "<ul>\n<li>a<br />",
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

    print(f"PASS: slim upper-degrade verified {len(EXPECTED)}/{len(EXPECTED)} cases (8 degrade + 3 controls).")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())

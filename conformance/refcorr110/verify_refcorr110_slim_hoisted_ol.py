#!/usr/bin/env python3
"""Verify slim ExplicitListParser hoisted-OL (blockquote) parity with s129.

Offline verifier (zero live HTTP calls; no live captures claimed): expected
values derive solely from the frozen snapshot-129 differential probe
(s129 regression restoration for the blockquote shapes below; render and
Stage-1 byte-identical to s129), keeping this tree's post-#155 tidy
whitespace. GATE CHECK (L1f-cross-repo-adjudicator): the ftml
`wikidot.html` pin for `hoisted-ol-degrades-to-unclosed-ul` is Tier-0 —
not live-proven (H11-05 UNDECIDABLE_OFFLINE, pending live verification) —
and is NOT cited as live evidence here. Residual s129 divergences, also
pending H11-05: the native-list-context variant (`# [[ol]]...`) emits a
clean `<ol>` here vs s129's degraded `<ul>`, and collbody-hoisted shapes
still differ from s129 in empty-item emission.

Shape: a blockquote-quoted explicit-list opener whose first ``[[li]]`` is
preceded by a loose chunk containing the Blockquote-end token (the chunk
between ``[[ol]]`` and ``[[li]]``). s129 wraps that loose chunk in a
none-item (``<li style="list-style: none">`` emitted by tidy repair at the
end); the slim parser skipped the wrap when the chunk contained a token
placeholder, leaving a crossed Stage-1 that tidy repairs to a leading
``<br />`` and an unclosed item.
"""
import json
import subprocess
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]

CASES = {
    # Hoisted shapes (RED before the none-wrap token-chunk fix).
    "hoisted-one-item": "> [[ol]]\n[[li]]u[[/li]]\n[[/ol]]\n",
    "hoisted-two-items": "> [[ol]]\n[[li]]u[[/li]]\n[[li]]v[[/li]]\n[[/ol]]\n",
    "hoisted-loose-text": "> [[ol]]x\n[[li]]u[[/li]]\n[[/ol]]\n",
    # Controls (must not move).
    "ctrl-nobq": "[[ol]]\n[[li]]u[[/li]]\n[[/ol]]\n",
    "ctrl-bq-items": "> [[ul]][[li]]x[[/li]][[/ul]]",
    "ctrl-two-items": "[[ul]][[li]]a[[/li]][[li]]b[[/li]][[/ul]]",
}

EXPECTED = {
    "hoisted-one-item": '<ul>\n<li>u</li>\n<li style="list-style: none"><br />',
    "hoisted-two-items": '<ul>\n<li>u</li>\n<li>v</li>\n<li style="list-style: none"><br />',
    # s129 final for the loose-text variant (cur whitespace style TBD on fix;
    # structure: loose x none-item inside the blockquoted <ol>, then items).
    "hoisted-loose-text": '<blockquote>\n<ol>\n<li style="list-style: none">x</li>\n</ol>\n</blockquote>\n<ul>\n<li>u</li>\n<li style="list-style: none"><br />',
    "ctrl-nobq": "<ol>\n<li>u</li>\n</ol>\n<br />",
    "ctrl-bq-items": '<blockquote>\n<ul>\n<li>x</li>\n</ul>\n<br /></blockquote>',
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

    print(f"PASS: slim hoisted-ol verified {len(EXPECTED)}/{len(EXPECTED)} cases (3 hoisted + 3 controls).")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())

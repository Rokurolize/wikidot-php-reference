#!/usr/bin/env python3
"""Verify slim ExplicitListParser parity with the snapshot-129 (1,649 LOC)
parser on the five out-of-bank divergence shapes named in COMPLETION_REPORT.md.

Offline verifier (zero live HTTP calls; no live captures claimed): expected
values were derived from a differential probe of the frozen snapshot-129
tree vs this tree (``harness/batch.php render``), keeping this tree's
post-#155 unconditional-tidy whitespace. Structural parity with s129 is
the pin; controls pin current behaviour that must not move:

- stream: ``[[li]]`` inside an open item stays literal (s129 pair regex
  captures ``a[[li]]b`` as one item body).
- upperalone: an uppercase opener with no item at all stays literal prose
  (s129 synthetic/no-item degrade), instead of becoming a none-item list.
- upperli: an uppercase unclosed list with items carries the trailing
  ``<br />`` after the last item at EOF (s129 REFCORR10 unclosed shape;
  live REFCORR85 uppercase pins likewise end ``<li>Case<br />``).
- absorbed shield: ``[[UL]]A[[ul]]B[[/ul]]`` keeps ``[[UL]]A`` literal
  before the inner lowercase list (s129), instead of wrapping it as an
  outer none-item.
- shielded lower: ``[[ul]]A[[UL]]B[[/ul]]`` — the uppercase opener absorbs
  the closer and, having no item, degrades away entirely (s129 synthetic
  degrade, folded in from the upper-degrade fix): ``[[ul]]AB<br />``.
- cross-type closer: already norm-equal; pinned here as a control.
"""
import json
import subprocess
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]

CASES = {
    # Divergence shapes (RED on snapshot-130 slim parser).
    "stream-inner-li": "[[ul]][[li]]a[[li]]b[[/li]][[/ul]]",
    "upperalone-no-item": "[[UL]]A",
    "upperli-eof-trailing-br": "[[UL]][[li]]a[[/li]]",
    "absorbed-upper-shield": "[[UL]]A[[ul]]B[[/ul]]",
    "shielded-lower": "[[ul]]A[[UL]]B[[/ul]]",
    # Controls (must not move).
    "ctrl-two-items": "[[ul]][[li]]a[[/li]][[li]]b[[/li]][[/ul]]",
    "ctrl-upper-live": "[[UL]]\n[[LI]]A[[/LI]]\n[[LI]]B[[/LI]]\n[[/UL]]\n\nAFTER",
    "ctrl-uc-absorbed": "[[UL]][[li]]a[[/li]][[/ul]]",
    "ctrl-cross-type": "[[ul]][[li]]A[[/li]][[/ol]]",
    "ctrl-nested-li": "[[ul]][[li]][[ul]][[li]]leaf[[/li]][[/ul]][[/li]][[/ul]]",
}

EXPECTED = {
    "stream-inner-li": "<ul>\n<li>a[[li]]b</li>\n</ul>\n<br />",
    "upperalone-no-item": "<p>[[UL]]A</p>",
    # SUPERSEDED by REFCORR123 (#176): live saved-page verification
    # (w34-s4-a5, w34-s4-a2, w34-s4-a4 on sandbox-for-codex.wikidot.com)
    # disproved these three s129-only offline pins:
    #   prior s129 upperli-eof-trailing-br: "<ul>\n<li>a<br />"
    #   prior s129 absorbed-upper-shield: '[[UL]]A\n<ul>\n<li style="list-style: none">B</li>\n</ul>\n<br />'
    #   prior s129 shielded-lower: "[[ul]]AB<br />"
    "upperli-eof-trailing-br": "<p>[[UL]][[li]]a[[/li]]</p>",
    "absorbed-upper-shield": "A[[ul]]B<br />",
    "shielded-lower": '<ul>\n<li style="list-style: none">A[[UL]]B</li>\n</ul>\n<br />',
    "ctrl-two-items": "<ul>\n<li>a</li>\n<li>b</li>\n</ul>\n<br />",
    # REFCORR394: standalone saved pages close the list; the old pin came from a cut-up batch page.
    "ctrl-upper-live": "<ul>\n<li>A</li>\n<li>B<br />\nAFTER</li>\n</ul>",
    "ctrl-uc-absorbed": "<ul>\n<li>a<br />",
    "ctrl-cross-type": "<ul>\n<li>A</li>\n</ul>\n<br />",
    "ctrl-nested-li": "<ul>\n<li>\n<ul>\n<li>leaf</li>\n</ul>\n</li>\n</ul>\n<br />",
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

    print(f"PASS: slim/s129 divergences verified {len(EXPECTED)}/{len(EXPECTED)} cases (5 divergence + 5 controls).")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())

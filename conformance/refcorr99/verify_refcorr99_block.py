#!/usr/bin/env python3
"""Verify REFCORR99 block/div/image-first live-parity fixes (#2561, #2625).

Fixes covered:
- Rokurolize/ftml#2561 (Tighten.php): Empty-rendering [[image :first]] (no attached
  images on the page) collapses surrounding horizontal spaces ("before [[image :first]]
  after" -> "before after"). Live pin: r2-live-audit-20261208-151257-cca20865 rev
  1548882781 (case-r2-22-img-colon-first).
- Rokurolize/ftml#2625 (Div.php): Scored [[div_]] inline inside a `||` simple table
  row no longer retains a trailing newline before the Div end token, preventing
  Table.php from splitting the row and leaking orphaned `</div>||`. Live pin:
  y5-tbl-lst-bq-hd-20261208-210227-d40eed68 rev 1548886104
  (case-tbl_04_nested_span_div_scored).

Note on Rokurolize/ftml#2624 (List.php trailing loose text after final [[/li]]):
Intentionally skipped in this PR because conformance/refcorr86/verify_refcorr86.py
pins `control-loose-after-last-item` (`[[ul]]\\n[[li]]a[[/li]]\\ntail\\n[[/ul]]` ->
`<ul>\\n<li>a</li>\\n</ul><br />`), which requires a dedicated supersession PR that
updates conformance/refcorr86/.
"""
import json
import subprocess
import sys
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]

CASES = [
    (
        "2561_standalone",
        "before [[image :first]] after",
        "before after",
    ),
    (
        "2561_div_wrapped",
        '[[div class="case-r2-22"]]\nbefore [[image :first]] after\n[[/div]]',
        '<div class="case-r2-22">before after</div>',
    ),
    (
        "2561_ctrl_regular_image",
        "before [[image https://example.com/a.png]] after",
        'before <img src="https://example.com/a.png" alt="a.png" class="image" /> after',
    ),
    (
        "2561_ctrl_empty_raw",
        "before @@@@ after",
        '<p>before after</p>',
    ),
    (
        "2625_tbl_04_standalone",
        '|| [[span_ style="color:red"]]R[[/span]] || [[div_ class="x"]]D[[/div]] ||\n'
        '|| [[span]]S[[/span]] || [[div]]\nB\n[[/div]] ||',
        '<table class="wiki-content-table">\n<tr>\n<td><span style="color:red">R</span></td>\n<td>\n<div class="x">B</div>\n</td>\n</tr>\n</table>',
    ),
    (
        "2625_tbl_04_div_wrapped",
        '[[div class="case"]]\n'
        '|| [[span_ style="color:red"]]R[[/span]] || [[div_ class="x"]]D[[/div]] ||\n'
        '|| [[span]]S[[/span]] || [[div]]\nB\n[[/div]] ||\n'
        '[[/div]]',
        '<div class="case">\n<table class="wiki-content-table">\n<tr>\n<td><span style="color:red">R</span></td>\n<td>\n<div class="x">B</div>\n</td>\n</tr>\n</table>\n</div>',
    ),
    (
        "2625_inline_scored_div_in_cell",
        '|| A || [[div_ class="x"]]\nB\n[[/div]] ||',
        '<table class="wiki-content-table">\n<tr>\n<td>A</td>\n<td>\n<div class="x">B</div>\n</td>\n</tr>\n</table>',
    ),
    # SUPERSEDED by REFCORR156 (#308): live saved-page verification
    # (w50-s2-09 on sandbox-for-codex.wikidot.com) disproved this unverified
    # control's trailing `\n</div>`; scored [[div_]] ending on a `||` simple
    # table row drops its closing </div> on live Wikidot.
    #   prior refcorr99 pin: '<div class="d1">||A||<br />\n<table class="wiki-content-table">\n<tr>\n<td>B</td>\n</tr>\n</table>\n</div>'
    (
        "2625_ctrl_divscore_table",
        '[[div_ class="d1"]]\n||A||\n||B||\n[[/div]]',
        '<div class="d1">||A||<br />\n<table class="wiki-content-table">\n<tr>\n<td>B</td>\n</tr>\n</table>',
    ),
]


def main():
    payload = "".join(
        json.dumps({"id": cid, "source": src}, ensure_ascii=False) + "\n"
        for cid, src, _ in CASES
    )
    proc = subprocess.run(
        ["php", str(ROOT / "harness" / "batch.php"), "render"],
        input=payload,
        text=True,
        capture_output=True,
        cwd=ROOT,
        timeout=60,
    )
    if proc.returncode != 0:
        sys.stderr.write(proc.stderr)
        sys.exit(proc.returncode)

    rendered = {}
    for line in proc.stdout.splitlines():
        if line.strip():
            row = json.loads(line)
            rendered[row["id"]] = row.get("output", "")

    failures = []
    for cid, _, expected in CASES:
        actual = rendered.get(cid)
        if actual != expected:
            failures.append((cid, expected, actual))

    print(f"REFCORR99 block/div/image-first pins: {len(CASES) - len(failures)}/{len(CASES)} passed")
    for cid, expected, actual in failures:
        print(f"  FAIL {cid}:\n    expected={expected!r}\n    actual  ={actual!r}")
    sys.exit(1 if failures else 0)


if __name__ == "__main__":
    main()

#!/usr/bin/env python3
"""Focused verifier for REFCORR99 raw entity decoding, control whitespace, and mathinline/rawold spaces.

Covers live-pinned bugs from sandbox page
`y7-preproc-math-shield-20261208-210252-43605d81` (rev 0, revision_id=1548886107):
- Rokurolize/ftml#2629: @<&gt&gt;>@ entity scan advances to inner '&' instead of skipping past ';'.
- Rokurolize/ftml#2630: @<a&#9;b>@ / @<a&#10;b>@ collapse embedded decoded HT/LF/CR to ASCII space.
- Rokurolize/ftml#2631: collapse consecutive ASCII spaces after elided comment in [[$ ... $]]
  and around empty-rendering Rawold (``@@x@@``).
"""
from __future__ import annotations

import json
import subprocess
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]

CASES = [
    # --- #2629: unclosed '&' before valid entity in @<...>@ ---
    (
        "i2629-min-gt-gt",
        "@<&gt&gt;>@",
        '<p><span style="white-space: pre-wrap;">&amp;gt&gt;</span></p>',
    ),
    (
        "i2629-multi-amp",
        "@<&&&lt;>@",
        '<p><span style="white-space: pre-wrap;">&amp;&amp;&lt;</span></p>',
    ),
    (
        "i2629-amp-chain-numeric",
        "@<&bad&#65;>@",
        '<p><span style="white-space: pre-wrap;">&amp;badA</span></p>',
    ),
    # --- #2630: embedded decoded HT/LF/CR in @<...>@ ---
    (
        "i2630-min-tab-lf",
        "@<a&#9;b>@ | @<a&#10;b>@",
        '<p><span style="white-space: pre-wrap;">a b</span> | <span style="white-space: pre-wrap;">a b</span></p>',
    ),
    (
        "i2630-cr-and-run",
        "@<a&#13;b>@ | @<a&#9;&#10;&#13;b>@",
        '<p><span style="white-space: pre-wrap;">a b</span> | <span style="white-space: pre-wrap;">a b</span></p>',
    ),
    # --- Full live case y7-18 (#2629 + #2630) ---
    (
        "live-y7-18",
        "@<&amp;gt;>@ | @<&#160;>@ | @<&#xA0;>@ | @<a&#9;b>@ | @<a&#10;b>@ | @<&gt&gt;>@ | @<&nosuch;>@",
        '<p><span style="white-space: pre-wrap;">&amp;gt;</span> | <span style="white-space: pre-wrap;">&nbsp;</span> | <span style="white-space: pre-wrap;">&nbsp;</span> | <span style="white-space: pre-wrap;">a b</span> | <span style="white-space: pre-wrap;">a b</span> | <span style="white-space: pre-wrap;">&amp;gt&gt;</span> | <span style="white-space: pre-wrap;">&amp;nosuch;</span></p>',
    ),
    # --- #2631 Case A: inline math consecutive spaces after elided comment ---
    (
        "i2631-mathinline-comment",
        "[[$ a [!-- cmt --] b $]]",
        '<p><span class="math-inline">$a b$</span></p>',
    ),
    (
        "live-y7-26",
        "M1: [[$ a \\\\ b & c < d > e 'f' \"g\" $]] M2: [[$ a [!-- cmt --] b $]] M3: [[$ a @@x@@ b $]] M4: [[$ a @<x>@ b $]]",
        '<p>M1: <span class="math-inline">$a \\\\ b &amp; c &lt; d &gt; e \'f\' &quot;g&quot;$</span> M2: <span class="math-inline">$a b$</span> M3: <span class="math-inline">$$</span> M4: <span class="math-inline">$$</span></p>',
    ),
    # --- #2631 Case B: empty Rawold wrapping tokenized Raw ---
    (
        "i2631-rawold-empty-spaces",
        "a | ``@@x@@`` | b",
        "<p>a | | b</p>",
    ),
    (
        "live-y7-19",
        "``<b>&amp;</b>`` | ``@@x@@`` | @@``y``@@ | ``a'b``",
        '<p>&lt;b&gt;&amp;amp;&lt;/b&gt; | | <span style="white-space: pre-wrap;">``y``</span> | &#8216;`a&#8217;b``</p>',
    ),
    # --- Controls ---
    (
        "ctrl-y7-17-entities",
        "@@&amp; &lt; &apos; &nbsp; &#65; &#x42; &mdash;@@ | @<&amp; &lt; &apos; &nbsp; &#65; &#x42; &mdash;>@",
        '<p><span style="white-space: pre-wrap;">&amp;amp;&#32;&amp;lt;&#32;&amp;apos;&#32;&amp;nbsp;&#32;&amp;#65;&#32;&amp;#x42;&#32;&amp;mdash;</span> | <span style="white-space: pre-wrap;">&amp;&#32;&lt;&#32;&amp;apos;&#32;&nbsp;&#32;A&#32;B&#32;\u2014</span></p>',
    ),
    # Reconciled by REFCORR136 (#234, live w41-s9-37): libtidy hoists decoded
    # HT/LF/CR out of pre-wrap spans and prunes the resulting empty spans.
    (
        "ctrl-2595-control-only",
        "@<&#9;>@ @<&#10;>@ @<&#13;>@",
        '<p></p>',
    ),
    (
        "ctrl-authored-space-preserved",
        "@<a b>@ | @@&gt&gt;@@",
        '<p><span style="white-space: pre-wrap;">a&#32;b</span> | <span style="white-space: pre-wrap;">&amp;gt&amp;gt;</span></p>',
    ),
    (
        "ctrl-y7-20-comments-and-raw",
        "A[!-- **bold** [[#expr 1+1]] --]B | @@[!-- keep --]@@ | @<[!-- keep2 --]>@",
        '<p>AB | <span style="white-space: pre-wrap;">[!--&#32;keep&#32;--]</span> | <span style="white-space: pre-wrap;">[!--&#32;keep2&#32;--]</span></p>',
    ),
]


def main() -> int:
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
        return proc.returncode

    got = {}
    for line in proc.stdout.splitlines():
        if line.strip():
            row = json.loads(line)
            got[row["id"]] = row.get("output", "").rstrip("\n")

    failures = []
    for cid, _src, want in CASES:
        actual = got.get(cid)
        if actual != want:
            failures.append((cid, want, actual))

    if failures:
        for cid, want, actual in failures:
            print(f"FAIL {cid}:\n  want: {want!r}\n  got:  {actual!r}")
        print(f"REFCORR99 raw verifier: {len(CASES) - len(failures)}/{len(CASES)} passed")
        return 1

    print(f"REFCORR99 raw verifier: {len(CASES)}/{len(CASES)} passed")
    return 0


if __name__ == "__main__":
    sys.exit(main())

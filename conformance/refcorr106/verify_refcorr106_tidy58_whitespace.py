#!/usr/bin/env python3
"""Verify Stage-2 libtidy 5.8 whitespace shims against live captures.

Offline verifier (zero live HTTP calls). Two tidy58-vs-live whitespace
divergences, each pinned by bank captures harvested in the prover bank
(`bank-pr2.jsonl` lineage, refcorr85/refcorr38/pr2100 captures):

- Gallery script separator: tidy58 emits `</script> <newline><script>`
  between the lightbox loader and the inline script; live emits
  `</script><newline><script>` (6 bank gallery cases: php always has the
  space, live never does). Stage-1 from the Gallery renderer already has
  no space — tidy inserts it during purification.
- Consecutive empty headings: live concatenates empty `<h1></h1>` elements
  with no intervening newline (refcorr85 1900-empty-toc-headings, toc6-9),
  while an empty heading followed by a non-empty heading keeps its newline
  (refcorr38 probe-task31, post_tidy_exact today — pinned as control).

Expected values are current HEAD output with exactly those bytes removed
(standalone toc/gallery numbering differs from batch captures by salt, as
documented in triage_282.md — these pins are byte-fidelity shims, not
live-exactness claims for the salt-bearing captures).
"""
import json
import subprocess
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]

GALLERY_FIXED = (
    '<div class="gallery-box" id="gallery-box-0">\n'
    '<div class="gallery-item thumbnail">\n'
    '<table>\n<tr>\n'
    '<td><a href="/local--files//a.jpg" class="with-lb">'
    '<img src="/local--resized-images//a.jpg/thumbnail.jpg" alt="" class="gallery-image-size-thumbnail" /></a></td>\n'
    '</tr>\n</table>\n</div>\n</div>\n'
    '<script type="text/javascript" src="/common--javascript/lightbox-jquery.js"></script>\n'
    '<script type="text/javascript">\n//<![CDATA[\n\n'
    "jQuery(function(){\n"
    "jQuery('#gallery-box-0 a.with-lb').lightBox();    \n"
    '});         \n//]]>\n</script>\n<p>x</p>'
)

CASES = {
    "gallery-script-sep": "[[gallery]]\n: a.jpg c\n[[/gallery]] x\n",
    "empty-headings-concat": "+ \n+ ****\n+ ////\n+ {{}}\n+ [[span]][[/span]]\n",
    # Controls (must not move).
    "ctrl-empty-then-content": "+ ****\n+ x\n",
    "ctrl-two-content-headings": "+ A\n+ B\n",
}

EXPECTED = {
    "gallery-script-sep": GALLERY_FIXED,
    # REFCORR194 (#431): `+ ` emits `<h1 id="toc0"></h1>`, giving toc0..toc4.
    # REFCORR197 (#452): live saved-page verification (`w78-s4-c09`) confirms
    # consecutive empty headings retain separating newlines.
    "empty-headings-concat": '<h1 id="toc0"></h1>\n<h1 id="toc1"></h1>\n<h1 id="toc2"></h1>\n<h1 id="toc3"></h1>\n<h1 id="toc4"></h1>',
    "ctrl-empty-then-content": '<h1 id="toc0"></h1>\n<h1 id="toc1"><span>x</span></h1>',
    "ctrl-two-content-headings": '<h1 id="toc0"><span>A</span></h1>\n<h1 id="toc1"><span>B</span></h1>',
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

    print(f"PASS: tidy58 whitespace shims verified {len(EXPECTED)}/{len(EXPECTED)} cases (2 shim + 2 controls).")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())

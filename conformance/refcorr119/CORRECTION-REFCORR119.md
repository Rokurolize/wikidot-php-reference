# REFCORR119: ExplicitListParser ak-002 anchor cut leaks token ids

Classification: `correction` (digit leak is never live behaviour; the frozen
live pin for the corpus page contains no digits). Offline round: zero live
HTTP requests were made.

## Symptom

`> [[a]]\n> \n> [[ul]]\n> [[/ul]]\n> [[/a]]` (38 bytes, minimized from the
37,252-page corpus page `test/blockquote/quote-row-anchor-blank-line-reopen`)
rendered as `<blockquote>71956284` — concatenated token ids — in both
`render-raw` (Stage 1) and `render` (Stage 2). Snapshot-129 rendered cleanly;
the regression entered with the slim explicit-list parser (commit `99e61a3`).

## Mechanism

The REFCORR110 ak-002 branch in `ExplicitListParser.php` cuts the source at
`($sPos - 1) - strlen($abm[3])`, assuming the anchor-start placeholder ends
exactly at `$sPos - 1`. The guard regex ends with `$`, which in PCRE also
matches just before one trailing newline, so the match can end one byte
early. The cut then leaves the placeholder's opening delimiter byte in the
literal text; the Stage-1 renderer's even/odd delimiter parity flips for the
rest of the stream and subsequent token ids leak as literal digits. (The
pre-explode byte loop leaked identically on the same stream; the explode
loop in `Wiki.php` is not the root cause.)

## Fix

Locate the anchor placeholder with `strrpos` over the head substring and cut
there, falling back to the old arithmetic only if not found. Eight inserted
lines and one deleted in
`text-wiki/Text/Wiki/Internal/ExplicitListParser.php`; no other files.

## Residual (documented, not claimed fixed)

The corpus page still differs structurally from its live pin: live reopens
the anchor across the blank line (`<p><a href="#x"></a></p><p><a href="#x"></a></p>…`),
the reference keeps one anchor. That difference predates this round (present
throughout the slim-parser line) and is pinned here only for the no-digits
property and the current after-bytes.

## Evidence

- `before-render.jsonl` / `after-render.jsonl`: only the two leak shapes
  change; the three controls are byte-identical before and after.
- `verify_refcorr119.py`: red on the `.before-refcorr119` tree (digits
  present), green after the fix; also asserts the corpus page contains no
  digit leak.
- Corpus blast radius (verifier-A scan at snapshot-131): 1 of 37,252 pages.
- `conformance/refcorr110/verify_refcorr110_slim_s129_divergences.py` still
  passes 10/10 with the fix.

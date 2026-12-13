# REFCORR343 — [[html]] after a [[code]] block with a single trailing newline stays literal

Live-captured correction case `refcorr343-01` is pinned to the supplied live capture in `/tmp/oc_freeze_disc01.json` (slug `oc-freeze-disc-01`): source `[[code]]\nx\n[[/code]]\n[[html]]\n<b>h</b>\n[[/html]]` renders live as `<div class="code">…</div>` followed by `<br />` and the literal `[[html]]…[[/html]]` lines. Other cases are harness-derived non-regression controls/variations with no live claim.

## Issue Fixed

1. **Live correction (`refcorr343-01`)**: `Code::process()` emits `\n\n<Code-token>` plus its single trailing whitespace group, so at `Html` parse time the seam is `<Code-token>\n[[html]]…`. The generic `^`-anchored `Html` regex matched that seam and produced an iframe, whereas live leaves `[[html]]` literal yet still renders the retained newline as `<br />` between the code `</div>` and the literal lines. Dropping the trailing newline in `Code` instead was rejected during investigation: it loses that `<br />` in the correction case and breaks the `[[code]]…\n\ny` paragraph and `[[code]]…\ny` line-break boundaries. `Html::parse()` now scans the base regex's matches (previous `preg_replace_callback` semantics, allocation order, and `process()` unchanged) and vetoes only a match whose opener is immediately preceded by a `Code` token placeholder plus exactly one LF; the vetoed text and its newline remain in the source for the later `Newline`/`Paragraph` rules.

## Boundaries Preserved (controls)

- `refcorr343-02`/`-03`: ordinary preceding text (`x\n[[html]]…`) still renders the iframe, preserving the live REFCORR46 line-ownership pins.
- `refcorr343-04`: a blank line after the Code block (`[[/code]]\n\n[[html]]…`) still renders the iframe; only the single-LF seam is vetoed.
- `refcorr343-05`/`-06`: empty-body and inline-body `[[html]]` on the single-LF Code seam stay literal.
- `refcorr343-07`/`-08`: `[[code]]…\ny` still renders `<br />\ny` and `[[code]]…\n\ny` still renders `<p>y</p>`, proving the retained trailing newline is unchanged for non-Html successors.
- `refcorr343-09`: a highlighted `[[code type="php"]]` block on the same seam also leaves `[[html]]` literal.
- `refcorr343-10`: a space before the LF after `[[/code]]` (`[[/code]] \n[[html]]…`) still renders the iframe; the veto is the exact Code-placeholder + single-LF seam.
- `refcorr343-11`: after a vetoed first `[[html]]` block, a blank-line-separated second `[[html]]` block still renders its iframe.

## Verification

- **Before fix**: `refcorr343-01` rendered `<div class="code">…</div>\n<p><iframe …></iframe></p>`; **after fix**: `11/11 PASS, 0/11 FAIL` in `verify_refcorr343.py`, matching the supplied live HTML for `refcorr343-01` byte-exactly (after the verifier's normalization).
- Full validation: `php -l` on the modified PHP file, `python3 scripts/run_conformance.py --jobs 4`, and `python3 -m unittest scripts/test_fleet_tools.py` (see commit message for counts).

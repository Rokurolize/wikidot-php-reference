# REFCORR342 — Blockquote followed by a deflist line stays literal inside an explicit list

Live-captured correction case `refcorr342-01` is pinned to the supplied live capture in `/tmp/oc_freeze_rc342_capture.json` (slug `oc-freeze-adv1-03`, `https://sandbox-for-codex.wikidot.com`): source `[[ul_]]\n[[li]] one [[div_]]inner\n> quoted [[/div]] tail\n: term : def\n[[/ul]]\n` renders live as `<ul>\n<li style="list-style: none">[[li]] one [[div_]]inner\n<blockquote>\n<p>quoted [[/div]] tail</p>\n</blockquote>\n: term : def</li>\n</ul>`. Other cases are harness-derived non-regression controls/variations with no live claim.

## Issue Fixed

1. **Live correction (`refcorr342-01`)**: inside an explicit list, a `: term : def` line directly after a Blockquote (no blank line in the source) was padded into a synthetic `<dl><dt>term</dt><dd>def</dd></dl>`. Raw Blockquote consumes the quoted line's trailing newline, so live Deflist does not match the following `: ` line without a real blank line. `ExplicitListParser` now generalizes that join in both segment paths. In `formatLiChunk()` the deflist branch (formerly an unconditional `"\n\n"` pad) checks whether the rebuilt text ends with a Blockquote end token and the original segment separator was exactly Blockquote's own trailing `"\n\n"` (two newlines, no spaces, no extra blank line); in that case it joins with an `explicit_raw_nl` token, which renders `"\n"` but carries no literal newline for Deflist or Paragraph to anchor on. Segment splitting now records separators (`splitExplicitItemSegmentsWithSeparators()`, with `splitExplicitItemSegments()` delegating to it unchanged) so that distinction survives. The unwrapped path (a scored `[[ul_]]`/`[[ol_]]` with no real `[[li]]`, where `formatLiChunk()` is not called) applies the same neutralization to the closing chunk via `neutralizeBlockquoteDeflistSeparator()` before it is appended.

## Boundaries Preserved (controls)

- `refcorr342-02`: unwrapped scanned list with a real blank line between the Blockquote and `: term : def` still forms `<dl>`.
- `refcorr342-03`: unwrapped scanned list with no preceding Blockquote still forms `<dl>` for `: term : def`.
- `refcorr342-04`: a plain Blockquote followed by `: term : def` outside any explicit list is unchanged and still forms `<dl>`.
- `refcorr342-05`: a real `[[li]]` item whose last segment is `: term : def` after a Blockquote without a blank line stays literal.
- `refcorr342-06`: the same in-item deflist segment with a continuation line (segment containing a newline) stays literal, exercising the `formatLiChunk()` deflist branch directly.
- `refcorr342-07`: the same deflist segment followed by another segment stays literal and the following tail is preserved.
- `refcorr342-08`: in-item Blockquote, blank line, then `: term : def` still forms `<dl>`.
- `refcorr342-09`: in-item Blockquote, blank line, `: term : def`, blank line, tail still forms `<dl>` followed by the tail.
- `refcorr342-10`: nested `>>` Blockquote in an unwrapped scanned list keeps the following `: term : def` literal.
- `refcorr342-11`: the unwrapped scanned-list correction also holds for `[[ol_]]`.

## Verification

- **Before fix**: `refcorr342-01` rendered a synthetic `<dl>` after the blockquote; **after fix**: `11/11 PASS, 0/11 FAIL` in `verify_refcorr342.py`, matching the supplied live HTML for `refcorr342-01` byte-exactly (after the verifier's normalization).
- Full validation: `php -l` on the modified PHP file, `python3 scripts/run_conformance.py --jobs 4`, and `python3 -m unittest scripts/test_fleet_tools.py` (see commit message for counts).

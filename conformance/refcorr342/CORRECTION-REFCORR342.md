# REFCORR342 — Blockquote followed by a deflist line stays literal inside an explicit list

Live-captured correction case `refcorr342-01` is pinned to the supplied live capture in `/tmp/oc_freeze_rc342_capture.json` (slug `oc-freeze-adv1-03`, `https://sandbox-for-codex.wikidot.com`): source `[[ul_]]\n[[li]] one [[div_]]inner\n> quoted [[/div]] tail\n: term : def\n[[/ul]]\n` renders live as `<ul>\n<li style="list-style: none">[[li]] one [[div_]]inner\n<blockquote>\n<p>quoted [[/div]] tail</p>\n</blockquote>\n: term : def</li>\n</ul>`. Live-captured correction case `refcorr342-12` is pinned to the later supplied live capture in `/tmp/oc_freeze_rc342b_capture.json` (slug `oc-freeze-adv2-02`, same site): source `[[ul_]]\n[[li]]head\n> q1\n: k : v\n[[/li]][[/ul]]\n\n+ Tail [[span]][[/span]]` renders live with a formed `<dl><dt>k</dt><dd>v</dd></dl>` inside the closed item (the live save omits `id="toc0"` on the trailing `<h1>`; local Stage 2 emits it and the verifier normalization strips it). Other cases are harness-derived non-regression controls/variations with no live claim.

## Issue Fixed

1. **Live correction (`refcorr342-01`)**: in the unwrapped path (a scored `[[ul_]]`/`[[ol_]]` with no real closed `[[li]]` item, where `formatLiChunk()` is not called), a `: term : def` line directly after a Blockquote (no blank line in the source) was padded into a synthetic `<dl><dt>term</dt><dd>def</dd></dl>`. Raw Blockquote consumes the quoted line's trailing newline, so live Deflist does not match the following `: ` line without a real blank line. `neutralizeBlockquoteDeflistSeparator()` therefore replaces the Blockquote end token's trailing `"\n\n"` separator (exactly two newlines, i.e. no blank line in the source) with an `explicit_raw_nl` token, which renders `"\n"` but carries no literal newline for Deflist or Paragraph to anchor on, before the closing chunk is appended. Three or more newlines (a real blank line) are left untouched so a genuine deflist still forms.
2. **Live refinement (`refcorr342-12`)**: the original REFCORR342 also suppressed Deflist in `formatLiChunk()` for closed `[[li]]...[[/li]]` items. Live `oc-freeze-adv2-02` proves that generalization wrong: inside a closed item, `: k : v` after `> q1` (again no blank line) DOES form `<dl><dt>k</dt><dd>v</dd></dl>`. `formatLiChunk()` is therefore restored to its unconditional `"\n\n"` deflist-segment pad; the literal-keeping neutralization remains only on the unwrapped path in `neutralizeBlockquoteDeflistSeparator()`. The synthetic non-live variations `refcorr342-05`–`07`, which had encoded the over-broad suppression, are updated to the restored closed-item `<dl>` behavior; no live expectations outside this round changed.

## Boundaries Preserved (controls)

- `refcorr342-02`: unwrapped scanned list with a real blank line between the Blockquote and `: term : def` still forms `<dl>`.
- `refcorr342-03`: unwrapped scanned list with no preceding Blockquote still forms `<dl>` for `: term : def`.
- `refcorr342-04`: a plain Blockquote followed by `: term : def` outside any explicit list is unchanged and still forms `<dl>`.
- `refcorr342-05`: a real closed `[[li]]` item whose last segment is `: term : def` after a Blockquote without a blank line now forms `<dl>` (restored `formatLiChunk()` pad, per live `refcorr342-12`).
- `refcorr342-06`: the same closed-item deflist segment with a continuation line (segment containing a newline) forms `<dl>` and the continuation becomes its own paragraph.
- `refcorr342-07`: the same deflist segment followed by another segment forms `<dl>` and the following tail is preserved.
- `refcorr342-08`: in-item Blockquote, blank line, then `: term : def` still forms `<dl>`.
- `refcorr342-09`: in-item Blockquote, blank line, `: term : def`, blank line, tail still forms `<dl>` followed by the tail.
- `refcorr342-10`: nested `>>` Blockquote in an unwrapped scanned list keeps the following `: term : def` literal.
- `refcorr342-11`: the unwrapped scanned-list correction also holds for `[[ol_]]`.
- `refcorr342-12`: live correction — inside a closed `[[li]]...[[/li]]` item `: k : v` after a Blockquote without a blank line forms `<dl>` (trailing `+ Tail` heading preserved).

## Verification

- **Before refinement**: `refcorr342-12` rendered `: k : v` literal inside the closed item; **after refinement**: `12/12 PASS, 0/12 FAIL` in `verify_refcorr342.py`, matching the supplied live HTML for both correction cases (after the verifier's normalization). `refcorr342-01` (unwrapped path) is unchanged and still matches its live capture.
- Full validation: `php -l` on the modified PHP file, `python3 scripts/run_conformance.py --jobs 6`, and `python3 -m unittest scripts/test_fleet_tools.py` (see commit message for counts).

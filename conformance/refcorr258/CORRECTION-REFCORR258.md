# REFCORR258: Order Mathinline immediately after Paragraph and before Url/Email (#704)

## Summary

REFCORR258 resolves live-verified `Email` + `Mathinline` parity divergence `#704` discovered by Wave 114 White-Box Conformance Fuzzer #113 (`w114-f113-28`, minimized as `w114-f113-min-01`) against `https://sandbox-for-codex.wikidot.com`. All 18 cases (`rc258-01`..`rc258-18`, slugs `w114-rc258-01`..`w114-rc258-18`) were live-captured on Account B via authenticated AMC `list/ListPagesModule` (`separate="yes"`, `%%content%%`) with `saved_source_matches=True` on 18/18.

## Root Cause and Fix

In `text-wiki/Text/Wiki.php`, `Text_Wiki::$rules` previously ordered `'Mathinline'` after `'Url'` and `'Email'`. Because `Email::parse()` ran `/\[(` . `$this->regex` . `) (.+?)\]/i` before `Mathinline` had tokenized `[[$...$]]`, the non-greedy `.+?` stopped at the first `]` inside `$]]`, reversing `[[$x$` into `$x$[[` and leaking literal `]]` after `</span>`.

Live captures on `w114-rc258-01`..`w114-rc258-12` prove from the exact reversed token IDs inside `<span class="wiki-email">` that live Wikidot executes `Mathinline` immediately after `Paragraph` and before both `Url` and `Email`: `Mathinline` receives token `3` even when preceded by a bare URL (`rc258-06`) or an earlier described email (`rc258-07`), token `4` after `@@raw@@` (`rc258-08`), token `5` in a second paragraph (`rc258-09`), and token `3` after `**bold**` (`rc258-10`). Moving `'Mathinline'` immediately after `'Paragraph'` in `text-wiki/Text/Wiki.php` reproduces all 18 live captures byte-for-byte with zero regressions across all 245 prior conformance suites.

## Case Classification

- **1 correction**: `rc258-01` (`#704` witness `[user@example.com [[$x$]]]`).
- **11 variations**: `rc258-02` (trailing label text), `rc258-03` (leading label text), `rc258-04` (middle of label), `rc258-05` (two `[[$...$]]` spans in label, tokens `3` & `4`), `rc258-06` (after bare URL, token `3`), `rc258-07` (after earlier described email, token `3`), `rc258-08` (after `@@raw@@`, token `4`), `rc258-09` (second paragraph, token `5`), `rc258-10` (after `**bold**`, token `3`), `rc258-11` (trailing `[[$b$]]` outside), `rc258-12` (multi-token expression `[[$a + b$]]`).
- **6 controls**: `rc258-13` (unclosed `[[$x` in label), `rc258-14` (bare email inside `[[$...$]]`), `rc258-15` (described email inside `[[$...$]]`), `rc258-16` (`@@a]b@@` raw in label, token `1`), `rc258-17` (`[[b]]` without `$`), `rc258-18` (bare email followed by `[[$x$]]` and plain described email).

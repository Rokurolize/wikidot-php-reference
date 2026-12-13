# REFCORR261 — Live-Parity Corrections for Issues #712–#714

- **Date**: 2026-12-13
- **Issues**: `#712`, `#713`, `#714` (`text-wiki/Text/Wiki/Internal/ExplicitListParser.php`)
- **Live Verification**: All 16 cases (`rc261-01`..`rc261-16`, slugs `w116-fix712-01`..`w116-fix712-16`) were live-captured on `https://sandbox-for-codex.wikidot.com` (Account A) via authenticated AMC `list/ListPagesModule` (`separate="yes"`, `%%content%%`) with `16/16` `saved_source_matches=True`.

## Fixes

1. **`ExplicitListParser::isInsideOpenTableCell()` (`#712`)**: Added guards verifying that no stray non-whitespace text appears between `[[table...]]` and the first `[[row...]]`, or between `[[row...]]` and the first `[[cell]]`/`[[hcell]]`, matching `Tableadv`'s table-rejection rules so literal `[[cell]]` tags do not trigger spurious cell-mode `<br />` emissions around `<ul>`/`<ol>`.
2. **`ExplicitListParser` nested `split_lead` pre-item paragraph split (`#713`)**: When a nested explicit list containing a `split_lead` item (blank-line `[[li]]`) closes inside a scored parent list's loose pre-item text (`!in_li`), wrapped the trailing post-blank-line loose segment immediately preceding the nested list in `Paragraph:start...Paragraph:end` (and suppressed `no_li_root` on the enclosing no-`[[li]]` root list when a nested `split_lead` item is present), matching live Wikidot's `<p>b<br />\n[[/li]]</p>` split while keeping non-`split_lead` controls collapsed.
3. **`ExplicitListParser` nested scored `loose_tail_blank_line` (`#714`)**: When a nested scored `[[ol_]]`/`[[ul_]]` with `loose_tail_blank_line` closes inside an outer `[[li]]`, wrapped the preceding blank-line-separated segment (`inner2<br />\nlooseA`) in `Paragraph:start...Paragraph:end` and joined the trailing loose tail (`looseB`) without a blank line so `Paragraph.php` keeps `looseB` bare before `</li>` (both with and without trailing `afterInner` prose or sibling outer `[[li]]`).

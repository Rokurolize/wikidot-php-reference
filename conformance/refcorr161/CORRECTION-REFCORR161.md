# REFCORR161 — ExplicitListParser & Table live parity (#321, #322, #323, #324, #325)

Live-backed fixes in `text-wiki/Text/Wiki/Internal/ExplicitListParser.php` and `text-wiki/Text/Wiki/Parse/Default/Table.php` against `origin/main` (`11efc9a2a1`) for five Wave 51 differential-fuzzer issues.

## Changes

- **#321 (`ExplicitListParser.php`)**: Before the first valid `[[li]]` in a list frame, pull any previously flushed pre-first-`[[li]]` literal prefix (such as `[[li_]]`, excluding nested list tokens) from `$out` into `$chunk` so the entire loose prefix wraps in a single `<li style="list-style: none">` instead of splitting into two.
- **#322 (`ExplicitListParser.php`)**: For scored `[[ul_]]`/`[[ol_]]` openers, consume trailing horizontal whitespace before newline(s) (`[ \t]*\n(?:[ \t]*\n)*`), while keeping unscored `[[ul]]`/`[[ol]]` horizontal-space `<br />` behavior (`w52-s3-322-unscored`).
- **#323 (`ExplicitListParser.php`)**: Allow optional trailing horizontal whitespace before blank line(s) after a literal `[[/li]]` inside an open list (`[ \t]*\n[ \t]*\n(?:[ \t]*\n)*`) so no spurious `<br />` is emitted before `</li>`.
- **#324 (`ExplicitListParser.php`)**: In scored `[[ul_]]`/`[[ol_]]` outside an open `[[li]]`, neutralize `\n(?=||)` with `Newline` tokens and trim trailing newlines before `[[li]]` so loose pipe rows render literally with `<br />` breaks instead of being parsed by `Table` and dropping trailing items (confirmed against unscored control `w52-s3-324-unscored` and scored variations `w52-s3-324-noclose`, `w52-s3-324-nonext`).
- **#325 (`Table.php`)**: Track explicit `[[li]]` depth across matched pipe tables in `Table::parse()` and omit the synthetic trailing `\n\n` when a pipe table sits strictly inside an open `[[li]]` without closing it, preventing `Paragraph` from wrapping the following line in `<p>` (confirmed by `w51-s2-min-13`, `w52-s3-325-plain`, and `w52-s3-325-textlead`).

## Live probes

Six live holder pages were saved and verified via AMC `list/ListPagesModule` `%%content%%` on `sandbox-for-codex.wikidot.com` (Account B): `w52-s3-322-unscored`, `w52-s3-324-unscored`, `w52-s3-324-noclose`, `w52-s3-324-nonext`, `w52-s3-325-plain`, and `w52-s3-325-textlead`.

# CORRECTION-REFCORR157

Live-parity fixes for `Rokurolize/wikidot-php-reference` issues `#300`, `#304`, `#305`, `#310`, `#312`, and `#313` in `Text_Wiki_Internal_ExplicitListParser` and `Text_Wiki_Parse_Footnoteblock`, based on `origin/main` (`c5982d003c`).

## Root causes and fixes

- **#300 (`ExplicitListParser.php`):** When `[[/li]]` closes an item inside an explicit list opened inside `[[div]]` and `Div:end` appears inside the item chunk, emit a real `</li>` (`omit_close => false`) and preserve any trailing newline immediately after `Div:end` as a `Newline` token so Stage 2 `libtidy.so.58` reproduces the crossed trailing `<ul>` after `</div>` (and still prunes the matched `<ul></ul>` for unscored `[[ul]]`, verified on `w50-s3-c300a` and `w50-s3-c300b`).
- **#304 & #312 (`ExplicitListParser.php`):** When a literal `[[/li]]` (no open `[[li]]` frame) appears inside an open list and is followed by one or more blank lines, consume those blank lines so neither a spurious trailing `<br />` (#304) nor a `<p>` wrapper around a trailing unclosed `[[li]]` (#312) is emitted.
- **#305 (`ExplicitListParser.php`):** When a line-anchored pipe-table row ends a `[[li]]` item and the content immediately following `[[/li]]` is literal text (such as an unclosed `[[li]]` or `[[li_]]`) rather than a list closer or valid `[[li]]` opener, emit `\n\n` after `explicit_item_end` so `Table` preserves the closer and does not swallow the following text or list closer; when that list closes at EOF, set `no_li_root` on `explicit_list_end` so `Paragraph` leaves EOF literal tails bare while preserving `<p>` wrapping when prose follows `[[/ul]]`/`[[/ol]]` (verified on `w50-s3-c305a`, `w50-s3-c305b`, and `w50-s3-c305c`).
- **#310 (`ExplicitListParser.php`):** Allow `[[/li]]` inside any nested explicit list (both scored and unscored) that has no `[[li]]` of its own to close the nearest enclosing open `[[li]]`, leaving a subsequent outer `[[/li]]` literal.
- **#313 (`Footnoteblock.php`, `ExplicitListParser.php`):** Record when an explicit empty `[[footnoteblock]]` is stripped at EOF so `ExplicitListParser` suppresses its EOF trailing `<br />` after `[[/ul]]`/`[[/ol]]`; for non-empty `[[footnoteblock]]`, treat `Footnoteblock:start` after `\n{1,2}` following unscored `[[/ul]]`/`[[/ol]]` like `Heading`/`Horiz`/`Blockquote:start` so a single-newline boundary emits `<br />` while blank-line and scored-list boundaries remain break-free (verified on `w50-s3-c313a` and `w50-s3-c313b`).

## Verification

- `conformance/refcorr157/verify_refcorr157.py` verifies 20/20 cases (10 live issue-witness corrections + 5 live-verified Account B variations + 5 controls) offline with pre-fix replay.

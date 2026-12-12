# REFCORR209 — Scored Anchor + Bibliography & Scored Explicit List Paragraph Parity (#487, #493)

## Scope

Aligns `Anchor.php` and `Paragraph.php` with live Wikidot saved-page output on `sandbox-for-codex.wikidot.com` (Account C, slugs `w86-s2-01` through `w86-s2-14`, `saved_source_matches=True`) for issues `#487` and `#493`. Issue `#495` (`[[ul]]\n[[li]]--a\n\nb--[[/li]]\n[[/ul]]`) requires editing `ExplicitListParser.php` and `Strikethrough.php` (outside Wave 86 Slot 2 strict file ownership) and is cleanly deferred.

## Fixes

- `#487` (`text-wiki/Text/Wiki/Parse/Default/Anchor.php`): Treat already-tokenized `Bibliography:start` as a following block in scored `[[a_]]` (`$nextIsBlock = true`) so a preceding scored anchor stays in its own bare run instead of gluing into the bibliography run, and strip 1–3 trailing newlines after `Bibliography:end` (mirroring `Footnoteblock:end`) so a blank line after `[[/bibliography]]` before a scored `[[a_]]` does not emit a spurious `<br />`.
- `#493` (`text-wiki/Text/Wiki/Parse/Default/Paragraph.php`, `text-wiki/Text/Wiki/Parse/Default/Anchor.php`): In `Paragraph::process()`, do not suppress `<p>` wrapping on `no_li_root` `explicit_list_end` when a scored `Anchor` and trailing text follow `explicit_list_end` in the same run (`runHasScoredAnchorAfterListEnd()`), so Stage 2 `libtidy.so.58` emits `<p>...</p>` for the lead prose/anchor while preserving bare output when the scored anchor terminates the run (`i493-no-after-text`) and preserving `refcorr151` inside `[[note]]`. Also restrict `$nextIsBlock` in `Anchor.php` from `ul_?|ol_?` to `ul_|ol_` so scored `[[a_]]` before unscored `[[ol]]`/`[[ul]]` collapses the single newline without emitting a spurious `<br />`.

## Verification

All 14 live-captured cases (`2` corrections, `6` variations, `6` controls) pass offline verification via `conformance/refcorr209/verify_refcorr209.py` including before-render replay against `c7a0014aba107e1603ad772364ebf4ab95b85406`.

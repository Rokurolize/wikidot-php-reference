# REFCORR169 — Footnoteblock, Anchor, and Blockquote/Newline parity fixes (#344, #348, #351, #353)

Live-backed parity fixes for `Rokurolize/wikidot-php-reference#344`, `#348`, `#351`, and `#353`, verified against saved-page captures on `sandbox-for-codex.wikidot.com` (`w55-s3-min-02`, `w55-s3-min-06`, `w55-s3-min-09`, `w55-s3-min-11`, and Account C controls `w56-s4-ctrl-344-noblank`, `w56-s4-ctrl-348-standalone`, `w56-s4-ctrl-351-singlenl`, `w56-s4-ctrl-353-notab`, `w56-s4-ctrl-353-spaces-para`).

## Changes

- `text-wiki/Text/Wiki/Parse/Default/Newline.php` (`#344`): Strip the spurious `Newline` token emitted by `ExplicitListParser` between `List(explicit_list_end)` and a step-down `Blockquote(end)` preceded by 3+ newlines (`>> [[ul]]...[[/ul]]` followed by `>`), while preserving `<br />` before EOF/outer-close `Blockquote(end)` preceded by 2 newlines.
- `text-wiki/Text/Wiki/Parse/Default/Anchor.php` (`#348`, `#351`):
  - Mark any inner scored `[[a_]]` segment in split nested anchors (`[[a]]a1[[a_]]a2[[/a]][[/a]]`) as `scored => true` and register it in `$this->wiki->vars['scored_anchors']`, so `Paragraph` keeps runs ending in a nested scored anchor bare without a `<p>` wrapper.
  - When a scored `[[a_]]` follows a `Footnoteblock(end)` token across 1–3 newlines (accounting for `Footnoteblock::process()`'s synthetic trailing `\n`), strip all 1–3 newlines so `Newline` does not emit a spurious `<br />` and `Paragraph` keeps the joined line bare.
- `text-wiki/Text/Wiki/Parse/Default/Footnoteblock.php` (`#353`): Preserve captured trailing horizontal whitespace `[ \t]*` on mid-document non-empty `[[footnoteblock]]` lines so `Newline` emits `<br />` before a following `[[tabview]]` or paragraph, while continuing to consume trailing whitespace at EOF (`REFCORR160 #317`) and on empty `[[footnoteblock]]`.

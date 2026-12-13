# REFCORR301 — Blockquote `$prevIsBlock`, Nested Scoped Containers & Generalized `bq_scored_join` (`#873`, `#874`, `#875`)

## Root Causes & Fixes

1. **`#873` (`Blockquote.php`)**: Removed `div_?` openers and `/div`, `/note`, `/collapsible`, `/tabview` closers from `$prevIsBlock` so scored `[[a_]]` on the next `> ` line collapses `[[div]]`/`[[div_]]` opener newlines (leaving them literal) and strips the newline after block closers without emitting a spurious `<br />`.
2. **`#874` (`Paragraph.php`, `Colortext.php`)**: Tracked an explicit `$containerStack` (`'scoped'` vs `'bq'`) in `Paragraph::collectScopedScoredAnchors()` so `[[collapsible]]`/`[[tab]]`/`[[div]]` nested *inside* `>` still scope scored `[[a_]]` to `<p>` (while `>` nested *inside* them stays bare), and exposed `$this->wiki->vars['scoped_scored_anchors']` so `Colortext::parse()` does not unwrap `<Paragraph>` on scoped scored anchors.
3. **`#875` (`Blockquote.php`, `Anchor.php`)**: Generalized `Blockquote.php`'s `bq_scored_join` newline-stripping to any line ending in a `bq_scored_join` `<Anchor:end>` (not just `||`/`*`/`#`/`: `) and removed `=|>|<|==` from `Anchor.php`'s `$bqScoredJoin` negative lookahead so `> [[=]]`/`> [[>]]`, `> [[tabview]]`, `> * item`, and `> : t : d` after `> [[a_]]` join literally onto `</a>`.

## Verification

- 16 live-verified cases (`w187-rc301-01` through `w187-rc301-16`) captured on `https://sandbox-for-codex.wikidot.com` (Account B, `saved_source_matches=True`).
- `python3 conformance/refcorr301/verify_refcorr301.py`: 16/16 PASS.

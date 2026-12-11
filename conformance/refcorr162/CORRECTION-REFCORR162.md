# CORRECTION-REFCORR162: Wave 52 Slot 4 live-parity fixes (#327, #328, #329)

REFCORR162 resolves three live-verified divergences filed from Wave 51 Slot 3 differential fuzzing against `sandbox-for-codex.wikidot.com`:
- `Rokurolize/wikidot-php-reference#327` (`Anchor.php`, witnesses `w51-s3-min-01`, `w51-s3-min-02`, plus Account C boundary probes `w52-s4-327-a..d`)
- `Rokurolize/wikidot-php-reference#328` (`Paragraph.php`, witness `w51-s3-min-04`, plus Account C boundary probes `w52-s4-328-a..b`)
- `Rokurolize/wikidot-php-reference#329` (`Size.php`, witnesses `w51-s3-min-06`, `w51-s3-min-03`, plus Account C control probe `w52-s4-329-a`)

## Summary of fixes

- `#327` (`text-wiki/Text/Wiki/Parse/Default/Anchor.php`): In the `$splitCount > 0` nested-anchor split path of `parseAnchorElements()`, when the innermost split segment is scored (`$lastSegScored`), strip trailing horizontal whitespace + newlines (`/[ \t]*\n+\z/`) from `$consumedText` before the outer `[[/a]]` closer, suppress the unscored `#306` synthetic `Newline` token, and allow stripping 1-2 following newlines after `$nextPos` whenever `$lastSegScored` is true (not only when the outer opener was also scored).
- `#328` (`text-wiki/Text/Wiki/Parse/Default/Paragraph.php`): Extend `collectScopedScoredAnchors()` to also record early-tokenized scored `Span` start tokens inside `[[tab]]` and `[[collapsible]]` bodies (`$this->scopedScoredSpans`), and skip standalone scored-span `<p>` suppression in `process()` for those scoped tokens so `[[span_ ...]]` alone inside `[[tab]]` or `[[collapsible]]` retains its `<p>...</p>` wrapper while root standalone `[[span_ ...]]` stays bare.
- `#329` (`text-wiki/Text/Wiki/Parse/Default/Size.php`): In `process()`, extend the trailing horizontal whitespace preservation guard before `\n` from `[[note]]`/`[[li]]` to also preserve trailing `[ \t]+` after `[[tab ...]]` and `[[/tab]]` lines so downstream `Tabview` preserves the `<br />` emitted by live Wikidot.

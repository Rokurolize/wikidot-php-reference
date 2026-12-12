# CORRECTION-REFCORR197: Wave 78 Slot 4 live-parity fixes (#444, #452)

REFCORR197 resolves two live-verified divergences filed from Wave 77 fuzzing against `sandbox-for-codex.wikidot.com` (`Rokurolize/wikidot-php-reference#444` and `#452`), based on `origin/main` (`332cb31c89a80b766da882d4d9ca303dd6f4b940`). All 12 cases (3 corrections, 5 variations, and 4 negative controls) were live-verified on `https://sandbox-for-codex.wikidot.com` using Account C (`w78-s4-c01`..`w78-s4-c12`) via authenticated saved-page GET `#page-content`.

## Summary of fixes

- `#444` (`text-wiki/Text/Wiki/Parse/Default/Div.php`): Updated `_parseOnce()` and `process()` so inline pipe-table cell detection (`$inlineTableCell`) checks whether the current post-replacement line in `$out` starts with `||` rather than inspecting the raw pre-replacement line in `$this->wiki->source`. When a second or later scored `[[div_]]` appears in the same `||` pipe-table row (whose raw line starts with `[[/div]] || `), it now drops its trailing newline before the Div end token just like the first cell, keeping all cells inside the table row without splitting the row or leaking orphaned `||`. Multi-line first cells and non-table lines remain unchanged because their current line in `$out` does not start with `||`.
- `#452` (`text-wiki/Text/Wiki/Internal/Stage2Purifier.php`): Removed the `REFCORR106b` regex that stripped `\n` between consecutive empty `<hN></hN>` elements. Live saved-page verification (`w78-s4-c07`..`w78-s4-c10`, including the original `refcorr85` `1900-empty-toc-headings` source on `w78-s4-c09`) confirms live Wikidot preserves the separating `\n` between consecutive empty headings.

## Reconciled older verifiers

- `conformance/refcorr106/verify_refcorr106_tidy58_whitespace.py`: Reconciled `empty-headings-concat` to preserve `\n` between `<h1 id="toc0"></h1>`..`<h1 id="toc4"></h1>`, matching live saved-page verification on `w78-s4-c09`.

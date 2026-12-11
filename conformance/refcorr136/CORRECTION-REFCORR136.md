# CORRECTION-REFCORR136: Wave 42 Slot 5 live-parity fix (#234)

REFCORR136 resolves the live-verified `Raw` / `Stage2Purifier` whitespace-entity span pruning divergence filed from the Wave 41 parity sweep against `sandbox-for-codex.wikidot.com` (`Rokurolize/wikidot-php-reference#234`, witnesses `w41-s9-34` and `w41-s9-37`) and pins offline regression coverage for all five contexts and nonregression controls. All verification ran 100% offline (`OFFLINE_LOCK=1 WIKIDOT_LIVE_DISABLED=1`) using the saved-page live HTML recorded in issue `#234`.

## Summary of fix

- `#234` (`text-wiki/Text/Wiki/Render/Xhtml/Raw.php`): Remove the REFCORR96 early return that intercepted decoded HT/LF/CR-only angle-raw bodies (`@<&#9;>@`, `@<&#10;>@`, `@<&#13;>@`) and emitted `<span style="white-space: pre-wrap;"></span>`. Letting `Text_Wiki_Internal_WikidotEntityCodec::escapeRaw()` pass raw `\t`/`\n`/`\r` bytes inside `<span style="white-space: pre-wrap;">` into Stage 2 allows stock `libtidy.so.58` to hoist the whitespace out as a space and prune the resulting empty inline `<span>` (and any empty enclosing `<strong>` or `<p>`), matching live Wikidot byte-for-byte.
- `#234` (`text-wiki/Text/Wiki/Internal/Stage2Purifier.php`): Remove the REFCORR96/99 `U+E001` PUA shielding block in `purifyRecoveredHtml()` that artificially preserved `<span style="white-space: pre-wrap;"></span>` across `libtidy.so.58` purification.

## Reconciled Superseded Verifiers

Historical captures and provenance records in earlier rounds remain untouched. The following verifiers received non-destructive reconcile addendums for the single superseded `@<&#9;>@ @<&#10;>@ @<&#13;>@` pin:

- `conformance/refcorr96/verify_refcorr96.py` (`SUPERSEDED_REFCORR136` addendum for `i2595-raw-ht-lf-cr`, reconciling `<p></p>` under live `#234` behavior while preserving frozen `captures.json`, `expected.json`, `before-render.jsonl`, and `after-render.jsonl`).
- `conformance/refcorr99/verify_refcorr99_raw.py` (reconciled `ctrl-2595-control-only` expectation to `<p></p>` under `#234`).

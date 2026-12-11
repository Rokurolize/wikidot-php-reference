# REFCORR163 — Wave 53 Slot 1 (`ExplicitListParser.php` for `#317`, `#318`, `#320`)

## Summary

Closes the final 3 open issues in `Rokurolize/wikidot-php-reference`:

- **`#317`** (`w51-s2-min-01`, `w51-s2-min-02`): Already resolved on `eee1a65040` by REFCORR160 (`Footnoteblock` trailing horizontal whitespace) and REFCORR161 (`ExplicitListParser` scored `[[ul_]]`/`[[ol_]]` trailing whitespace). Pinned here as regression controls.
- **`#318`** (`w51-s2-min-03`): In `ExplicitListParser::finalizeExplicitListBoundaries()`, unscored root `[[ul]]`/`[[ol]]` followed by `
{1,2}` and a `Footnoteitem:end` token now emits a `Newline` token (`<br />`), matching live Wikidot (`w51-s2-min-03`, `w53-s1-318-ol`) while keeping scored `[[ul_]]` without `<br />` (`w53-s1-318-ul-scored`).
- **`#320`** (`w51-s2-min-06`, `w51-s2-min-07`): When literal `[[/li]]` inside an open list consumes following blank line(s), `ExplicitListParser` now emits a zero-width `explicit_empty` list token so downstream `Url` cannot fuse `[[/li]]` with a following `[[li_ ...]]` into a `[url text]` link (`w51-s2-min-06`, `w53-s1-320-ol-sp`). The pre-first-`[[li]]` `$hasNestedList` check ignores `explicit_empty` so a subsequent real `[[li]]` still merges the loose prefix into a single `<li style="list-style: none">` (`w53-s1-320-real-li`). `w51-s2-min-07` (already fixed by REFCORR160) is pinned as a control.

## Verification

Run offline:

```bash
OFFLINE_LOCK=1 WIKIDOT_LIVE_DISABLED=1 python3 conformance/refcorr163/verify_refcorr163.py
```

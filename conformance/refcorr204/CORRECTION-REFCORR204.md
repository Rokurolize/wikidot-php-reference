# REFCORR204 — Wave 82 Slot 3 (#473)

Live-verified fix for preceding prose before a scored explicit list (`[[ul_]]`/`[[ol_]]`) when trailing prose follows the list close (`sandbox-for-codex.wikidot.com`, Account C, slugs `w82-s3-*`, 9/9 live-verified byte-exact against saved pages via authenticated AMC `list/ListPagesModule` `%%content%%` and `viewsource/ViewSourceModule` saved-source verification, base `c0d445daa9f140ad55969fd8fbba1d5657463413`).

## Fix

- **#473 (`ExplicitListParser.php`)**: In `Text_Wiki_Internal_ExplicitListParser::finalizeExplicitListBoundaries()`, track when `no_li_root` was set solely because of a non-pipe scored-list prose lead (`$scoredLeadNoLiRoot`), and unset `no_li_root` when trailing prose joins after `[[/ul]]`/`[[/ol]]` (across either a single newline or a blank line). This allows `Paragraph` to wrap the shared run so Stage 2 `libtidy.so.58` emits `<p>Before</p>\n<ul>...</ul>\nAfter`, while keeping `Before` bare at EOF or before block rules such as `----` (`Horiz`).

## Verification

- `conformance/refcorr204/verify_refcorr204.py`: 9/9 cases (1 correction, 5 variations, 3 controls), all 9 live-verified on `sandbox-for-codex.wikidot.com` with Account C.

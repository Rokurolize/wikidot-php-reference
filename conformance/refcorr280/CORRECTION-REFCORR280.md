# REFCORR280: ExplicitListParser Live-Parity Fixes (#786–#791)

Live-verified on `https://sandbox-for-codex.wikidot.com` (Account A, `w139-fix786-01`..`w139-fix786-18`, 18/18 `saved_source_matches=true`) on 2026-12-13.

## Issues Closed

- **#786** (`rc280-01`..`rc280-03`): Exclude `Blockquote` tokens (and unscored `[[ul]]`/`[[ol]]` with real `[[li]]`) in `$preserveScoredNoLiBlank` so scored `no_li_root` + `Break` before `> q1` keeps its tail bare inline.
- **#787** (`rc280-04`..`rc280-06`): Collapse the blank line after scored `[[/ul]]`/`[[/ol]]` before `: ` (matching `||`) so `: term : def` stays literal without `<br />` or `<dl>` while the preceding tail wraps in `<p>tail1</p>`.
- **#788** (`rc280-07`..`rc280-09`): Wrap the trailing tail of a root scored `no_li_root` list with `scored_noli_preserve_blank` directly in `Paragraph:start`/`end` so a second scored `no_li_root` list before `[[table]]` does not lose `<p>` on its tail when a prior list collapses its trailing blank line.
- **#789** (`rc280-10`..`rc280-12`): Keep `omit_close=true` when `[[/li]]` inside scored `[[div_]]` crosses `Div:end` with loose tail text before `[[/ul]]`/`[[/ol]]`, preventing a spurious `<ul><li style="list-style: none">tail1</li></ul>`.
- **#790** (`rc280-13`..`rc280-15`): Extend `#780` crossed-container closer suppression to unmatched `Note:end` (before `\n[[/note]]`) and `Collapsible:end` (before `\n[[/collapsible]]`) so no spurious space or `<br />` emits.
- **#791** (`rc280-16`..`rc280-18`): In `postProcessExplicitLists`, when an unscored explicit list opened inside `[[a]]` closes after a crossed inner `[[a]]...[[/a]]` and `Anchor` replaced the trailing `\n[[/a]]` with a standalone `Newline` token before `\n\n`, drop the `Newline` token while keeping `\n\n` intact so the following block wraps cleanly without `<br />`.

# REFCORR302 — Anchor/Span Nested Scored Tags & EOF List Boundary (#877, #878, #879, #880)

Live-verified on `https://sandbox-for-codex.wikidot.com` (Account B, slugs `w193-rc302-01`..`16`, `saved_source_matches=True` on all 16 cases).

## Root Causes & Fixes
1. **#877 (`Anchor.php`)**:
   - Mirror the `[[note]]` validity check for `[[div]]`/`[[div_]]` in single `[[a_]]` post-closer lookahead: if the newline after `[[div...]]` will be collapsed by an immediately following scored `[[a_]]`/`[[span_]]` (or has no matching `[[/div]]`), `[[div]]` is demoted to literal text and does not block trailing-newline stripping.
   - In split nested `[[a_]]` post-closer lookahead, do not treat `[[/div]]` as a block closer when `$out` contains a demoted `[[div...]]` whose opener newline was already collapsed onto the scored anchor.
2. **#878 (`Anchor.php`)**:
   - When a split scored `[[a_]]` with an unscored nested `[[a]]` and tail text joined onto a native `* ` / `# ` list line and is followed by a single newline after the outer `[[/a]]`, keep the tail's `\n` literal so `List.php` terminates `<li>...</li></ol>` cleanly, and emit the `Newline` (`<br />`) token after `\n` (consuming the post-closer `\n`).
3. **#879 (`Anchor.php`)**:
   - In split nested anchor consumed-tail leading-newline stripping (`$lastSegScored`), only strip leading `\n{1,2}` when the outer anchor itself is scored (`$scored`) and there is no unsplit inner `[[a` opener in the last segment.
4. **#880 (`Span.php`)**:
   - In `Span::replaceScoredSpanEarly()`, preserve trailing newlines on native `* ` / `# ` list lines only before `$tokenBoundary` (e.g. `> # [[span_]]x[[/span]]` before `Blockquote:end`), not at standalone EOF (`$afterOffset === strlen($source)`). Updated superseded synthetic EOF pins `refcorr102::p19_bullet_eof` and `refcorr114::ak016_ctrl_bullet_eof` per live capture `rc302-14` (`* [[span_]]x[[/span]]` -> `* <span>x</span>`).

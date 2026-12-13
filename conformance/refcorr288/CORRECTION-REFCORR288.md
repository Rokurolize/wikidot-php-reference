# REFCORR288 — Scored `[[a_]]` / `[[span_]]` Blockquote Boundary Parity (#820, #821, #822)

## Issues Fixed

- **#820 (`Anchor.php`)**: When a scored `[[a_]]` dropped blockquote depth (e.g. `>>` to `>`) and was followed by a continuation line at the closer's depth (`> tail`), `$bqScoredJoin` checked the opener's depth (`$bqm[1]`) instead of the closer's depth (`$bodyBqm[1]`), leaving a `<br />` break and failing to flush the empty `<a href="..."></a>` before `<p>d1tail</p>`. Fixed by matching the continuation prefix against `$endsInBqLine ? $bodyBqm[1] : $bqm[1]` and emitting a literal `"\n"` token before the depth-drop boundary when `$bqScoredJoin` fires across a depth drop so Stage 2 libtidy matches live Wikidot's `\n</blockquote>` flush behavior.
- **#821 (`Anchor.php` + `Paragraph.php`)**: When a second scored `[[a_]]` on a `> ` blockquote line spanned into a nested `>> ` blockquote (e.g. `> [[a_]]x1[[/a]] [[a_]]x2\n>> x3[[/a]]`), `Anchor.php` only registered `scored_anchor_starts` when `$out` ended right after `>+ ` and `Paragraph.php` only checked offset 0. Fixed by registering `scored_anchor_starts` whenever `$inBqLine` holds with `\n>+ ` in `$body`, and having `Paragraph.php` suppress `<p>` wrapping when `$ltrimmedRun` either begins with `$startTok` or begins with a scored `Anchor` start token and contains `$startTok` (preserving `<p>` wrapping when plain text or an unscored `[[a]]` leads the line, as pinned by `refcorr286::rc286-05` and `rc288-09`).
- **#822 (`Span.php`)**: When a scored `[[span_]]` opened inside a native List (`* ` / `# `) or Deflist (`: `) line and closed inside a following `> ` blockquote (`* [[span_]]i1\n> q1[[/span]]\nafter`), `$onLineFramedBlock` preserved the trailing `\n\n` before `Blockquote` end even though the List/Deflist line had already terminated inside `$bodyRaw`, causing `Paragraph` to wrap `<span>q1</span>` in `<p>`. Fixed by gating `$onLineFramedBlock` on `!$this->earlyRunHasBreak(trim($bodyRaw, "\r\n"))`.

## Live Verification

- **Account**: Account B (`https://sandbox-for-codex.wikidot.com`)
- **Slugs**: `w146-fix820-01` .. `w146-fix820-14` (14 cases, `saved_source_matches=True`, authenticated AMC `list/ListPagesModule` `separate="yes"` `%%content%%`)
- **Result**: `14/14` live-verified cases match `captures.json` and `expected.json`.

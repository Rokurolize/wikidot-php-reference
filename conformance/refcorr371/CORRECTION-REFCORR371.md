# REFCORR371 — P7 Class A live coverage round (Round 33)

Adds 4 live-captured grouped non-regression controls from `sandbox-for-codex.wikidot.com` (`capture-round33-20261221/out.json`, rev `0`, `saved_source_matches: true`, zero parser/renderer changes) matching `wikidot-php-reference` `3f03f0b` (`snapshot-159`). Also registers `'wpr-p7r33-04' => ""` in `harness/pages.php` so `[[include wpr-p7r32-02 a=1 | b=2]]` resolves `DB_PagePeer::selectByName()` on the page's own slug and hits the same empty-attachments error block as live `1470374665`.

## Cases pinned (4)

- `refcorr371-rules-core` (`wpr-p7r33-01`, page `1470374662`, `live-exact`): `====` (`Separator`), ```` ``rawold`` ```` (`Rawold`), `## |white##` (`Colortext`), `[[button edit style="color: red"]]`, empty `[[code]]\n[[/code]]`, `[[image *https://example.com/a.png]]`, `[[bibliography]]` with `@@@@` (`Bibitem`), and `((bibcite missing))`.
- `refcorr371-social-user` (`wpr-p7r33-02`, page `1470374663`, `serving-boundary`): `[[social]]` and `[[social delicious digg]]` (live renders the `SocialBookmarksModule` widget; offline harness emits the `þmodule "wiki/social/SocialBookmarksModule" ... þ` handoff) plus `[[*user wikidot]]` (live returns `<span class="error-inline"><em>wikidot</em> does not match any existing user name</span>`, verifying `Render/Xhtml/User.php:56`; offline `DB_OzoneUserPeer` stub synthesizes `userInfo(5502157)` and covers `User.php:60`).
- `refcorr371-math-mod654` (`wpr-p7r33-03`, page `1470374664`, `live-exact` after iframe token-suffix normalization): `[[math]]` `\begin{badenv}`/`\begin{align}`/`type="badenv"`/`type="align"` plus `[[module654 test/mod]]\n[[html]]x[[/html]]\n[[/module]]` (matching `sha1` `11f6ad8ec52a2984abaafd7c3b516503785c2072`).
- `refcorr371-lists-anchor-inc` (`wpr-p7r33-04`, page `1470374665`, `live-exact`): skipped-depth native list (`* a\n  * b`), empty `[[ul]][[/ul]]`/`[[ol]][[/ol]]`, `[[ul]][[li]]a\n[[div]]b[[/div]][[/li]][[/ul]]`, `[[a_ href="#x"]]\n+ H\n[[/a]]`, nested `[[code]]`, `[[include wpr-p7r32-02 a=1 | b=2]]`, non-ASCII `[[a href=...]]`, tokenized `target=`, and `target="_self"`.

## Other Round 33 observations (not pinned here)

- `r33-math-inc` (`wpr-p7r33-05`, `[[math]]\n\include{x}\n[[/math]]`): live `savePage` rejected the page with `not_ok`, matching `Parse/Default/Math.php:75` (`ProcessException: Invalid LaTeX expression(s) found.`).
- `r33-stage2-opq` (`wpr-p7r33-06`, page `1470374667`, `saved_source_matches: true`): all four `[[$ ... $]]` shapes matched live byte-for-byte, while two consecutive `[[a href="#x"]]` blocks containing empty `[[module nope]]\n[[/module]]` pairs followed by `[[module nope2]]\n[[/module]]` exposed a `Module`/`Module654` discrepancy (live emitted `nope` and `nope2` plus literal `[[/module]]\ntrail`; local emitted `nope` twice and swallowed `nope2`). Flagged as a follow-up rather than altering `Module.php` without a minimal pair probe.

# REFCORR329 — ExplicitListParser Live-Parity Fixes (#958, #959)

Live-verified on `https://sandbox-for-codex.wikidot.com` (Account A, slugs `refcorr329-01`..`refcorr329-14`, `saved_source_matches=True`, before: 1/14 PASS → after: 14/14 PASS).

## Fixes

1. **#958** (`01`–`08`): Crossed `Divalign` (`[[=]]`/`[[<]]`/`[[>]]`/`[[==]]`) closers and crossed-container (`[[collapsible]]`/`[[note]]`/`[[div]]`) blank-line loose tails:
   - Tracked `crossed_divalign_close` when `[[/li]]` contains an unmatched `Divalign:end` token inside `in_divalign`, and added `crossed_divalign_close` + `\n[[/(?:==|=|<|>)]]` to the root-close paragraph-join branches.
   - When `trim($chunk) !== ''` (blank-line loose tail like `\n\ntail`) follows a crossed container inside `[[li]]` whose body ends in `Paragraph:end`, absorbed both `ltrim($chunk, "\n")` and `' ' . $ccLitM[1]` into that paragraph (`<p>ctail [[/collapsible]]</p>`) and emitted `explicit_empty(blank_sep)` after `explicit_list_end` so subsequent `\n\npara` stays wrapped in `<p>para</p>`.
2. **#959** (`09`–`14`): Scored `[[div_]]` / `[[div]]` containing `[[ol_]]`/`[[ul_]]`/`[[ul]]` with a non-final `[[li]]` containing blank lines or a pipe table (`|| c1 || c2 ||\n\ntail`):
   - Restricted `$scoredNonFinalWrap` to lists outside `[[div]]`/`[[div_]]` (`empty($stack[$liFrameIdx]['in_div']) && empty($stack[$liFrameIdx]['in_scored_div'])`), keeping `tail` bare after pipe tables and suppressing `<p>` on blank-line splits inside `[[div_]]`/`[[div]]` while preserving root-level scored list behavior (`14`).

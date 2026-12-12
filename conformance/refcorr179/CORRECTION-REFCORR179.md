# REFCORR179 — Explicit List Pipe-Table Tail, Crossed-List Outer `[[li]]` Pairing, and Blockquote Cross-Closer Paragraph Parity

Fixes three Wave 63 live-conformance issues on `Rokurolize/wikidot-php-reference`:

- **#397** (`Table.php`, `ExplicitListParser.php`): When a pipe table inside an explicit list sits inside a list whose closing `explicit_list_end` is immediately followed on the same line by trailing content (e.g. spliced prose `gamma`), do not suppress `Table::process()`'s trailing `\n\n` so `Paragraph` wraps the post-table tail (`[[/li]]` or `after<br />`) in `<p>...</p>` while keeping EOF pipe-table tails bare. Also allow optional `\n` between `[[/li]]` and `[[/ul]]`/`[[/ol]]` in `hasScoredTrailingProseAfterLiClose()`.
- **#398** (`ExplicitListParser.php`): Count `[[/li]]` closers inside nested lists in `countLiClosersInScope()` so an outer `[[li]]` pairs with a `[[/li]]` inside a nested crossed `[[ol_]]`/`[[ul_]]` containing literal `[[li_]]` (and propagates `scored_li_had_blank` / `hasScoredTrailingProseAfterLiClose()` so trailing-prose variants wrap `sub2` in `<p>sub2</p>`). When enclosing open `[[li]]` frames already need all remaining `[[/li]]` closers in their scope (tracked with `$initialListDepth`), leave an inner `[[li]]` literal so the outer `[[li]]` pairs first, matching live Wikidot (`w64-s2-06`).
- **#399** (`Paragraph.php`): Do not suppress `<p>` wrapping on `explicit_none_item_end` or `no_li_root` `explicit_list_end` when the blank-line-split run does not contain `explicit_list_start` and has trailing literal text after `explicit_list_end` (e.g. `> [[ol_]]t3\n\nt5\n[[/ul]]t6`), so Stage 2 libtidy emits `<p>t5 t6</p>` while preserving bare `t5\n<ul>` at EOF (`w64-s2-07`).

## Verification

- 15 live-verified cases (4 corrections + 9 variations + 2 controls) on `sandbox-for-codex.wikidot.com` (Account A slugs `w64-s2-01`..`10` + Wave 63 witnesses `w63-s1-min-01b`, `w63-s1-min-01`, `w63-s1-min-02`, `w63-s1-04`, `w63-s1-min-03`).
- Full offline conformance sweep (`OFFLINE_LOCK=1 WIKIDOT_LIVE_DISABLED=1`): 168/168 verifiers passing.

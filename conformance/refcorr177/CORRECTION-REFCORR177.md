# REFCORR177 — Explicit List Loose-Tail, Nested Scored Lead, Pipe-Table Blank, Tabview Single-NL, and Unclosed Nested Opener Parity

Fixes five Wave 61 live-conformance issues on `Rokurolize/wikidot-php-reference`:

- **#385** (`ExplicitListParser.php`): Strip trailing horizontal whitespace before blank lines in loose text inside explicit lists so `Tighten` does not emit a spurious space when collapsing the blank line, and only set `no_li_root` on `loose_tail_blank_line` root closers at EOF so a following list/prose still wraps the loose tail in `<p>`.
- **#386** (`ExplicitListParser.php`, `Paragraph.php`): Propagate `scored_li_had_blank` to the root list frame `$stack[0]`, preserve the final blank line inside a scored `[[li]]` when trailing prose immediately follows the closing list tags, and tag the scored-list lead `explicit_raw_nl` token (`scored_list_lead`) so `Paragraph::runIsBlockLeadSegments()` wraps the lead line in `<p>` even when the run splits on an inner blank line.
- **#390** (`Table.php`): When `Table::parse()` matches a pipe table inside an explicit list (`insideExplicitLi`), consume immediately following blank-line newlines (unless leading into `Blockquote:end`, preserving REFCORR170 #361) so `Newline` does not emit a spurious `<br />` after `</table>`.
- **#391** (`ExplicitListParser.php`): Consume a single newline between `[[/ul]]`/`[[/ol]]` and an opening `[[tabview]]` so `Newline` does not emit a spurious `<br />` (while keeping `<br />` across a blank line per REFCORR130 #224; adds a non-destructive `REFCORR177_SUPERSEDED` addendum in `conformance/refcorr130/verify_refcorr130.py` for the stale offline control `i224-ctrl-ul-single-nl-tabview`, live-verified on `w62-s3-p09`).
- **#393** (`ExplicitListParser.php`): Leave nested lowercase `[[ul]]`/`[[ol]]` openers literal (and do not increment `$listDepth` in `countLiClosersInScope()`) when all remaining list closers are already needed by enclosing open lists on `$stack`, preserving the post-opener newline and keeping the enclosing `[[li]]` intact; emit explicit `</li>` when an outer `[[li]]` closes from inside a nested container list (`w62-s3-p08`).

## Verification

- 19 live-verified cases (9 corrections + 8 variations + 2 controls) on `sandbox-for-codex.wikidot.com` (Account B slugs `w62-s3-p01`..`p09` + Wave 61 witnesses).
- Full offline conformance sweep (`OFFLINE_LOCK=1 WIKIDOT_LIVE_DISABLED=1`): 165/165 verifiers passing.

# REFCORR420: nested `[[include]]` expansion depth limit is ten levels, not five

Live Wikidot expands up to ten nested `[[include]]` levels from the page being rendered and leaves the eleventh `[[include ...]]` as literal text in the same paragraph. The reference parser inherited a five-pass limit in `text-wiki/Text/Wiki/Parse/Default/Include.php` (`++$level < 5`), so deeper chains stopped early at level 5.

`Text_Wiki_Parse_Include::parse()` now stops at `++$level < 10`, matching live behavior without changing how unexpanded includes are emitted. `conformance/R2-INCLUDE.md` records the update alongside the original five-pass note.

The chain fixture pages `wpr-bh-incdepth-1` through `wpr-bh-incdepth-12` are stored byte-for-byte under `harness/live-pages/sandbox-for-codex/` (no trailing newline). The round pins both sides of the boundary plus a five-level control:

- `wpr-bh-incdepth-0` (`correction`, page `1470410891`, revision `1549285292`, `2026-12-28T07:58:49Z`): expands `LEVEL0` through `LEVEL10` and leaves `[[include wpr-bh-incdepth-11]]` literal in the `LEVEL10` paragraph.
- `wpr-bh-incdepth-2` (`correction`, page `1470410887`, revision `1549285279`, `2026-12-28T07:56:48Z`): requires exactly ten nested expansions and expands completely through `LEVEL12` / `END`.
- `wpr-bh-incdepth-7` (`control`, page `1470410873`, revision `1549285218`, `2026-12-28T07:50:07Z`): five nested expansions, unchanged.

All captures come from the pre-recorded `handoff-incdepth-capture.json` file (every page revision 0 with `saved_source_matches: true`). No live access was used in this round.

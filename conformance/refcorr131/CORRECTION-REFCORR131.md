# CORRECTION-REFCORR131: Wave 41 Batch C live-parity sweep (#220-#223)

REFCORR131 resolves the Wave 41 Batch C live-verified divergences filed from `sandbox-for-codex.wikidot.com` (`Rokurolize/wikidot-php-reference#220` through `#223`) and pins self-contained offline regression coverage (`OFFLINE_LOCK=1 WIKIDOT_LIVE_DISABLED=1`).

## Summary of fixes

- `#220` (`Parse/Default/Table.php`, `Strikethrough.php`, `Subscript.php`, `Strong.php`, `Emphasis.php`, `Underline.php`, `Superscript.php`): Record `'edge_trail' => $edgeTrail` on `Table` `cell_end` tokens alongside `cell_start`, and guard cell-final `--`, `,,`, `**`, `//`, `__`, and `^^` markers immediately before `cell_end` when `edge_trail` is set so a trailing-whitespace simple-table cell delimiter cannot open a cross-cell span, while keeping `edge_trail=false` controls (`w40-s8-33`) and local intra-cell pairs unchanged.
- `#221` (`Parse/Default/Table.php`): Narrow the REFCORR95 (`#2500 p13`) `$trailingClosers` rescue on the final row's `$cell[$last]` so `explicit_item_end`/`explicit_list_end` tokens are preserved after `</table>` only when `$cell[$last]` contains exclusively those list closers (and optional whitespace). When a mid-list `||` table swallows a following `[[li]]...[[/li]]` (`w40-s6-03`), live Wikidot drops the entire tail including `</li>\n</ul>`.
- `#222` (verified via regression controls): `[[size 120%]][[div class="d"]]\nin div\n[[/div]][[/size]]` (`w40-s6-16`) and multiline/list `[[size 120%]][[collapsible ...]]...[[/collapsible]][[/size]]` (`w40-s6-19`) were already resolved on `origin/main` (`408468f46f`) by REFCORR123 (`#182`) and are pinned as live-backed controls here.
- `#223` (verified via regression control): `[[span_ class="a"]]lead[[/span]]\n+ Heading` (`w40-s6-18`) already renders byte-identical to live Wikidot (`<span class="a">lead</span>\n<h1 id="toc0"><span>Heading</span></h1>`) on `origin/main` (`408468f46f`) and is pinned as a live-backed control here.

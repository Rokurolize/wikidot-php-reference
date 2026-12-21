# REFCORR372 — `Module` / `Module654` empty-body nesting parity (`r33-stage2-opq`)

Resolves the `Module`/`Module654` discrepancy surfaced in Round 33 (`r33-stage2-opq`, `wpr-p7r33-06`, page `1470374667`, `2026-12-21T03:05:18Z`, rev `0`) and confirmed by two minimal Round 34 probes (`capture-round34-20261221/out.json`: `wpr-p7r34-01` page `1470374691` and `wpr-p7r34-02` page `1470374692`, rev `0`, both `saved_source_matches: true`).

## Root cause and fix

1. `text-wiki/Text/Wiki/Parse/Default/Module654.php`: changed `(?:(.*?)\[\[\/module\]\])?` to `(?:(.+?)^\[\[\/module\]\])?` to match `Module.php`'s non-empty line-start-anchored closer requirement (`C2` + `REFCORR29`). Previously, when an outer empty `[[module nope]]\n[[/module]]` was rewritten to `[[module654 nope]]` before a body-bearing module (`wpr-p7r34-02`), `Module654` silently consumed the immediately following `[[/module]]` instead of leaving it literal as live does.
2. `text-wiki/Text/Wiki/Parse/Default/Module.php`: in Pass 2's empty/special-body re-emit guard, added `|| $this->textHasTokenRule($rawBody, 'Module')` alongside `Html`. Previously, in `wpr-p7r33-06` and `wpr-p7r34-01`, Pass 1 tokenized the trailing empty `[[module nope2]]\n` (leaving its `[[/module]]`), and Pass 2 then matched the preceding empty inner `[[module nope]]\n[[/module]]` across the already-tokenized `Module(nope2)` placeholder to `nope2`'s leftover closer, swallowing `nope2`. Re-emitting `$rawBody . $closer` lets `Module654` close on the second `[[/module]]` and leaves `nope2` plus its literal closer intact, matching all three live captures byte-for-byte.

## `Stage2Purifier.php` Category 3 check

None of the three `REFCORR372` cases trigger `Stage2Purifier::redistributeAnchorAcrossOpaqueConstructs()` (`L185-230`): `refcorr372-stage2-opq` matches live purely via `libtidy.so.58`. Those 25 lines remain unreachable post-`REFCORR350` and can be removed in a separate cleanup PR once desired.

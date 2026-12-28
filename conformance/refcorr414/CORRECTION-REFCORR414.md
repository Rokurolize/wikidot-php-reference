# REFCORR414: a page with many unclosed `[[div]]` tags is empty on live

No parser or renderer code changes. This round records a page that live fails to render and this reference deliberately renders.

| Case | Page on `sandbox-for-codex` | Page ID | Revision ID | Saved | Live `#page-content` |
| --- | --- | --- | --- | --- | --- |
| `packed-page` | `wpr-bh-doc1129-p1` | 1470410371 | 1549283921 | 2026-12-28T05:56:47Z | empty |
| `packed-page-first-half` | `wpr-bh-doc1129-p2` | 1470410373 | 1549283931 | 2026-12-28T05:57:23Z | as rendered here |
| `packed-page-second-half` | `wpr-bh-doc1129-p3` | 1470410374 | 1549283937 | 2026-12-28T05:57:59Z | as rendered here |
| `unclosed-divs` | `wpr-bh-doc1129-p4` | 1470410375 | 1549283943 | 2026-12-28T05:58:35Z | empty |
| `closed-divs` | `wpr-bh-doc1129-p5` | 1470410376 | 1549283952 | 2026-12-28T05:59:11Z | as rendered here |

`packed-page` is page `P002` of a probe run that put 29 cases on one page. The page is empty although both halves of it, saved alone, give the HTML of this reference.

The other two pages isolate the cause. Both hold the same 24 `[[div]]` openers with a line of text after each. With one `[[/div]]` at the end the page is empty; with 24 of them it renders. The empty page is the shorter one, 662 characters against 869, so neither the size nor the number of tags is the cause, but the openers without a closer.

**Why.** The original Div rule is a recursive pattern, `/(\n)?\[\[div(\s.*?)?\]\] *\n((?:(?R)|.)*?)\[\[\/div\]\] */msi`. For an opener without a closer it tries every way of nesting the openers after it. On PHP 8.6 with PCRE2 10.49 and JIT off, a page of this shape needs a backtrack limit of about 7,900 for 4 openers, 110,000 for 6, 1.5 million for 8 and 23 million for 10: nearly four times as much for each opener. When the limit is reached, `preg_replace_callback()` returns null and the text of the page is gone. The pattern returns null in this way for both empty pages, and not for `closed-divs`.

This explanation is an inference, as Wikidot does not show its errors. The limit of the live server stays unknown. It is not simply that of PHP 8.6: the pattern also gives up here on `packed-page-second-half`, which live renders.

**Decision.** The empty page is a limit of the server and not a meaning of the markup, so it is not imitated. `WikidotRecursiveScanner` finds the same pairs without the repeated work. The two cases say so in the new field `diverges`: `scripts/conformance_rounds.py` then requires a capture with full provenance and a render that differs from it.

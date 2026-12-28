# REFCORR427: long pages with a broken tabview are empty on live

No parser or renderer code changes. 34 pages of probe queue 2 (28 confirmed entries and six others) have an empty `#page-content` on live, although they have text. 33 of them have tab tags that never form a complete tabview; the other one, `MQ2-1390`, also has complete ones. The original tabview pattern tries every way to split tabs without a proper end, and [REFCORR419](../refcorr419/CORRECTION-REFCORR419.md) replaced it for that reason.

**Measurement.** `sweep_limits.php` parses a page up to the Tabview rule and finds the smallest `pcre.backtrack_limit` at which the original pattern gets through. It ran on those 34 pages and on 75 pages with a tabview that live renders. `limits.jsonl` has the result and the provenance of each. The counts are those of PHP 8.6.1 with PCRE2 10.49, JIT off.

| | Pages | Steps needed |
| --- | ---: | --- |
| rendered on live | 75 | at most 9,711,000 (`MQ2-1565`) |
| empty on live | 34 | at least 11,569,000 (`MQ2-1727`), for 6 of them more than 100,000,000 |

A limit between the two values reproduces all 109 pages, and 10,000,000 is one. The size of the page does not explain them: the smallest empty one has 2,265 bytes, and the largest rendered one 166,401.

**What this does not show.** The Div pattern of [REFCORR415](../refcorr415/CORRECTION-REFCORR415.md) needs a limit between 26.9 and 29.6 million, counted the same way. No single value gives both results on PCRE2 10.49, so live probably counts steps differently, and neither window is necessarily the number in its configuration.

**Decision.** As in REFCORR414, the empty pages are not imitated. The reference renders the text, and the case has the field `diverges`.

The case is saved page `wpr-bh-mq2s-mq2-2003` (page 1470410099, revision 1549283037, 2026-12-28T04:34:24Z). No live access was used in this round.

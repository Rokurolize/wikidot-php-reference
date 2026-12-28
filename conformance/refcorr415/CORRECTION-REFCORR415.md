# REFCORR415: where a page with unclosed `[[div]]` tags becomes empty on live

No parser or renderer code changes. This round measures the limit behind the empty pages of [REFCORR414](../refcorr414/CORRECTION-REFCORR414.md).

**Flip point.** With one `[[/div]]` at the end and `text N` after each opener, live renders 10 `[[div]]` openers and returns an empty page for 11.

In the case names, `n` is the number of openers and `c` the number of closers. `t` is the number of letters added to each text line, `a` the number added to each class name. All pages are on `sandbox-for-codex`.

| Case | Page | Page ID | Revision ID | Saved | Live `#page-content` |
| --- | --- | --- | --- | --- | --- |
| `n7-c1` | `wpr-bh-pcrefp-n7-c1` | 1470410632 | 1549284631 | 2026-12-28T06:59:39Z | as rendered here |
| `n8-c1` | `wpr-bh-pcrefp-n8-c1` | 1470410633 | 1549284632 | 2026-12-28T07:00:15Z | as rendered here |
| `n10-c1` | `wpr-bh-pcrefp-n10-c1` | 1470410639 | 1549284649 | 2026-12-28T07:02:05Z | as rendered here |
| `n11-c1` | `wpr-bh-pcrefp-n11-c1` | 1470410640 | 1549284653 | 2026-12-28T07:02:42Z | empty |
| `n12-c1` | `wpr-bh-pcrefp-n12-c1` | 1470410636 | 1549284642 | 2026-12-28T07:01:28Z | empty |
| `n16-c1` | `wpr-bh-pcrefp-n16-c1` | 1470410634 | 1549284639 | 2026-12-28T07:00:52Z | empty |
| `n9-c1-a180` | `wpr-bh-pcrefp-n9-c1-a180` | 1470410677 | 1549284722 | 2026-12-28T07:07:27Z | as rendered here |
| `n9-c1-t110` | `wpr-bh-pcrefp-n9-c1-t110` | 1470410644 | 1549284669 | 2026-12-28T07:04:53Z | empty |
| `n9-c1-t66` | `wpr-bh-pcrefp-n9-c1-t66` | 1470410675 | 1549284705 | 2026-12-28T07:06:05Z | as rendered here |
| `n9-c1-t84` | `wpr-bh-pcrefp-n9-c1-t84` | 1470410717 | 1549284771 | 2026-12-28T07:09:19Z | empty |
| `n9-c1-t85` | `wpr-bh-pcrefp-n9-c1-t85` | 1470410676 | 1549284713 | 2026-12-28T07:06:50Z | empty |
| `n10-c1-t1` | `wpr-bh-pcrefp-n10-c1-t1` | 1470410678 | 1549284728 | 2026-12-28T07:08:19Z | as rendered here |
| `n10-c1-t11` | `wpr-bh-pcrefp-n10-c1-t11` | 1470410673 | 1549284701 | 2026-12-28T07:05:28Z | empty |
| `n10-c1-t30` | `wpr-bh-pcrefp-n10-c1-t30` | 1470410642 | 1549284660 | 2026-12-28T07:03:40Z | empty |
| `n10-c1-t34` | `wpr-bh-pcrefp-n10-c1-t34` | 1470410643 | 1549284666 | 2026-12-28T07:04:16Z | empty |

**Identifying the limit.** `php conformance/refcorr415/sweep_limits.php [limit ...]` runs the original recursive Div pattern on these sources and the two small pages of REFCORR414, 17 in all. The only PHP on the machine used was 8.6.1 with PCRE2 10.49, so all step counts below are as that version counts them.

| Setting | `pcre.backtrack_limit` that reproduces all 17 pages |
| --- | --- |
| JIT off | 26,918,249 to 29,598,244 |
| JIT on | None. `n9-c1-a180` needs more than 21 million steps, and at that limit `n9-c1-t84` and `n9-c1-t85` render too. |
| Recursion made atomic, JIT on or off | None |

- The PHP defaults do not fit: 1,000,000 (100,000 before PHP 5.3.7) already fails on 8 openers, which live renders. Of the round values, 25 million is too low and 30 million too high.
- `pcre.recursion_limit` does not explain the pages. With JIT off, the page with 24 closers needs a depth of 401 and renders on live, while the page with 11 openers and one closer needs only 282 and is empty.
- The window moves by at most 0.6% if the pattern also accepts `[[div_]]`, as live does.

**What this does not show.** A flip point pins the value of a limit, not a PHP or PCRE version. Other versions may count steps differently, so the window is not necessarily the number in the server's configuration, and that it holds no round number may be a sign of this. For the same reason the rows for JIT and atomic recursion exclude those settings on PCRE2 10.49 only. PCRE before PCRE2 10.30 treated recursion as atomic, but the sweep emulates only that rule and no such version was run. A limit on time instead of steps is not excluded either.

**Decision.** As in REFCORR414, the empty pages are not imitated and carry the field `diverges`.

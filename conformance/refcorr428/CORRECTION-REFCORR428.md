# REFCORR428: a `[[collapsible]]` directly in a `[[ul]]` or `[[ol]]`

No parser or renderer code changes. No capture had shown what live prints around a complete `[[collapsible]]` that stands in a list without an `[[li]]`. Live wraps it in `<li style="list-style: none; display: inline">`, which Tidy adds, and so does the reference. The page covers a collapsible on one line in `[[ul]]`, one on lines of its own, and one in `[[ol]]`.

FTML expected `list-style: none` without `display: inline` here.

The case is page `wpr-bh-b3-ulcol` (page 1470413216, revision 1549292777, 2026-12-28T17:19:47Z), saved for this round with account A.

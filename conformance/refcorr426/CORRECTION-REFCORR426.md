# REFCORR426: `[[html]]` with a single `<iframe>` that can run a script

[REFCORR418](../refcorr418/CORRECTION-REFCORR418.md) found that live prints the `<iframe>` itself if an `[[html]]` block contains nothing else, and left open what happens to an event handler or a `javascript:` address. Live stores both as a page of their own, like any other `[[html]]` block. The reference printed them.

`[[embed]]` already refuses the same two things, so both renderers now share the checks in `Text/Wiki/Internal/ActiveContent.php`. The capture has one `<iframe>` with `onload` and one with a `javascript:` address. Spellings that only `[[embed]]` captures cover, such as `vbscript:`, are assumed to work the same way here. So is the breadth of the handler check: it also takes `on...=` within an address, as in `?online=1`, for a handler. None of the 794 `[[html]]` blocks with a single `<iframe>` in the local corpus contradicts the rule, because none has a handler or a script address.

The regression case is page `wpr-bh-b3-iframe` (page 1470413219, revision 1549292789, 2026-12-28T17:20:27Z), saved for this round with account A.

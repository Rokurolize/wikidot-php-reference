# REFCORR425: a module body with both code and another module

A `[[module]]` whose body holds a code block is printed on its own, and the body follows it with the closer. The closer is then free for a later opener. The reference did this only if the body had no other module opener. Otherwise it gave the whole match to the older `Module654` rule, and the last `[[module CSS]]` of the page stayed as text.

The body in the capture runs from a `[[MoDuLe rate]]` over a `[[code]]` block to the closer of a `[[module CSS]]`. The mixed case matters: a lower-case `[[module` would have started a match of its own. The check for code now comes first.

The live page is empty, because all of it is styles and a part that `[[iftags]]` hides. This is what the markup means and not a PCRE limit, so the capture has `"empty_page": true`. The conformance runner still rejects an empty capture without that field, since it may be a failed read. `refcorr425-visible-text` is the same mechanism with text to see, and has no capture.

The regression case is saved page `wpr-bh-mq2s-mq2-1283` (page 1470411671, revision 1549287623, 2026-12-28T11:06:26Z). No live access was used in this round.

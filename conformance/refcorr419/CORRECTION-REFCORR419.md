# REFCORR419: a tabview without a proper end no longer empties the page

On a page of 57 kB with six tabs, where the last `[[/tab]]` is damaged, live leaves the tab tags as text and renders the rest. The reference returned an empty page. The pattern of `Parse/Default/Tabview.php` repeated a group for each tab, and each `.*?` in it could also swallow the following tabs. When the end did not fit, PCRE tried every way to split the text, reached `pcre.backtrack_limit`, and returned null.

The tabs do not need to be split at this point, because `process()` does that itself. The pattern now takes one run of tabs. It steps over each opener that follows a closer, so an end within a tab's title does not count, and never goes back. If it finds no end that way, it takes the first end in the text.

On 6,000,000 random tag sequences (417,160 with a tabview) the old pattern without a limit and the new one differ on 1. `refcorr419-end-in-title` is a control for a title that contains the closing tags. It has no capture and only shows that the result has not changed.

The regression case is saved page `wpr-bh-mq2s-mq2-1788` (page 1470410082, revision 1549282891, 2026-12-28T04:22:21Z). No live access was used in this round.

# REFCORR388: the page being rendered exists

A `[[gallery]]` without sources looks its own page up and lists the images attached to it. On live that page always exists, so a page without images prints `Sorry, we couldn't find any images attached to this page.` In the harness `DB_PagePeer::selectByName()` only knew the fixed page map, did not find the page, and `Gallery.php` took its `Error selecting page.` branch.

The drivers now publish the page they render, and `selectByName()` returns it. `Gallery.php` was already right and did not change.

The regression case is saved page `wpr-bh-mq2-102` (page 1470399751, revision 1549253729, 2026-12-26T14:57:54Z). The verifier renders it under that page name and compares it with the captured HTML. No live access was used in this round.

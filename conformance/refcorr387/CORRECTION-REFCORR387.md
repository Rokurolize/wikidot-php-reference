# REFCORR387: captures render under their page name

Live puts the saved page's name into local file and image URLs: `/local--files/wpr-bh-mq261226-259/x`. The renderer already does this when it knows the page (`resolvePageSegment()` in `Text/Wiki/Render.php`), but `harness/batch.php` only read the name from `page`. Capture records call it `slug`, so replaying one rendered `/local--files//x`. `harness/transform.php` had no way to name a page at all.

`batch.php` now accepts `slug` when `page` is absent, and `transform.php` takes the page name as an optional second argument. No parser or renderer code changed.

The regression case is saved page `wpr-bh-mq261226-259` (page 1470398951, revision 1549250546, 2026-12-26T11:06:22Z). The verifier renders it under that page name and compares it with the captured HTML. No live access was used in this round.

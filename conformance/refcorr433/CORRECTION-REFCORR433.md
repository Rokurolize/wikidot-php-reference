# REFCORR433 — Include accepts multiple spaces before a site prefix

The Include parse rule now accepts one or more whitespace characters after `include`, matching saved-page behavior for `[[include  :site:page ...]]`. The round pins the two-space site form and five controls covering one space, two spaces without a site, a tab, an empty name, and a newline. These fixtures are offline controls and have no live capture.

The live page `jp/10th-interview-hub` is documented separately as a deliberate PCRE backtrack-limit divergence. Its unclosed `[[module654 Rate]]` scan reaches about 1.29 MB before the server-side limit returns an empty page. `Module654.php` remains unchanged.

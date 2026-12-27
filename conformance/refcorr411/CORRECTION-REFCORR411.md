# REFCORR411: page names, attributes, includes and math are plain rules again

Like REFCORR410, this removes code that imitated what Tidy or PHP already does. The simple form gives the live HTML, and on the three captures below the old code did not. They were taken from saved pages on `sandbox-for-codex` on 2026-12-27; `captures.json` has the full provenance.

**`page-name-separators`.** In a page name, each run of `-`, `_` and `:` leaves at most one separator, and what it leaves depends only on that run and on where it stands. A run at the end leaves nothing, unless it is exactly `:_`. So `a::_`, `a_:_` and `a-:_` are all the page `a`; the reference gave `a:_`. This one rule also reproduces all 335 different link targets in the earlier captures.

**`control-characters-in-attributes`.** Live keeps ESC and DEL in the attributes of tables and explicit lists, as it does for spans. It also adds `u-` to an id that starts with a space, `id=" u-list"`. The pins in REFCORR102 that said otherwise were harness output, and its verifier now holds the live form.

**`image-line-breaks`.** `[[image]]` accepts a line break at the start of `link` when the link is to a page. When it is an address elsewhere, the image stays literal text. The pins in REFCORR102 and `refcorr345-10` that rejected the first form were harness output.

What does the rest:

- **Attributes.** Tidy collapses the whitespace, drops control characters and encodes addresses. A value that holds a token is not valid UTF-8, so `htmlspecialchars` returns an empty string.
- **Math and raw text.** The same `htmlspecialchars` result explains why a formula or raw text that holds a token prints as nothing. The lists of rules that "suppress" a formula, and the source text kept for each token, were not needed: since REFCORR258, no rule whose text should come back runs before inline math.
- **Entities in `@<...>@`.** PHP's `html_entity_decode` with HTML 4.01 gives every captured result.
- **`[[include]]`.** The original single regular expression, with the site part added, gives every captured result.

A page cannot hold a NUL character: `wpr-bh-arch2-e02` (page 1470405365, revision 1549266623, 2026-12-27T05:43:11Z) was saved without the ones in its source. The REFCORR109 pin for a NUL in raw text is therefore removed.

The verifiers of REFCORR81, 87, 99, 122 and 133 no longer check internal tokens or replay one old file inside the current tree, which cannot work once the classes around it change. Their checks against captures and expected HTML are unchanged.

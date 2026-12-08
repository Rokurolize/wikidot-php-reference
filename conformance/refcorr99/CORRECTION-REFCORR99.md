# REFCORR99 — Live-parity fixes for described URL backslashes (`#2633`), local freelink `#fragment` space collapsing (`#2634`), and audit of skipped inter-block list newlines (`#2632`)

## Provenance

Zero live Wikidot network calls were made in this round (`live_access_in_this_round: false`). All fixes and audits rely solely on frozen saved-page captures already recorded on `sandbox-for-codex`:
- `y8-links-media-mod-20261208-210954-03fc15d6` (rev `1548886160`, page_id `1470240131`, `fetch_mode=amc_listpages_content`, `stable=true`) — cases `p01_url_descr_backslash_star` and `p09_freelink_pipe_whitespace_frag`.
- `y7-preproc-math-shield-20261208-210252-43605d81` (rev `1548886107`, page_id `1470240125`, `fetch_mode=amc_listpages_content`, `stable=true`) — cases `y7-28` and `y7-29`.

## Corrections applied

1. **Described URL backslash normalization (`Rokurolize/ftml#2633`)** — `text-wiki/Text/Wiki/Render/Xhtml/Url.php`:
   - Extended the backslash-to-forward-slash `href` normalization (`str_replace('\\', '/', $href)`) from `$type === 'inline'` to `$type === 'inline' || $type === 'descr'`.
   - Both `[*http://example.com/a\b\c star-bs]` and `[http://example.com/a\b\c plain-bs]` now emit `href="http://example.com/a/b/c"`, matching live Wikidot (`y8-p01-url-descr-backslash`), while inline URL link text continues to preserve raw backslashes (`http://example.com/a\b\c`) and standard URLs remain byte-identical.
2. **Local freelink `#fragment` space collapsing and `%20` encoding (`Rokurolize/ftml#2634`)** — `text-wiki/Text/Wiki/Render/Xhtml/Freelink.php`:
   - Collapsed consecutive ASCII spaces in the local freelink `$rawSuffix` (`#fragment` / `#/route`) to `%20` via `preg_replace('/ +/', '%20', $rawSuffix)` before non-ASCII bytewise percent-encoding.
   - `[[[  page  #  frag  |  ]]]` now emits `href="/page#%20frag"`, matching live Wikidot (`y8-p09-freelink-whitespace-frag`), while space-free fragments (`[[[page#frag | a | b | c]]]`) and non-ASCII fragments (`[[[a#ä]]]`) remain byte-identical.

## Audited candidate skipped (no code change)

1. **Inter-block newlines around `<ul>` (`Rokurolize/ftml#2632`)** — `text-wiki/Text/Wiki/Render/Xhtml/List.php`, `Paragraph.php`, `Wiki.php`:
   - **Skipped**: In `wikidot-php-reference`, normal pages intentionally emit pre-Tidy Stage 1 HTML (`Paragraph.php` emits `</p>\n\n` and `List.php` emits `</ul>` without a trailing newline at level 0), while Stage 2 `purifyRecoveredHtml()` (libtidy) runs only on structural-repair triggers. Live Wikidot's `purifyHtml` runs libtidy on saved pages, normalizing sibling block boundaries (`</p>\n\n<ul>` → `</p>\n<ul>` and `</ul><p>` → `</ul>\n<p>`).
   - Existing historical verifiers strictly pin raw pre-Tidy Stage 1 inter-block whitespace (`</p>\n\n<ul>` and `</ul><p>`), including `conformance/refcorr38/expected.json`, `conformance/refcorr41/expected.json`, `conformance/refcorr46/expected.json`, `conformance/refcorr55/expected.json`, and `conformance/refcorr97/expected.json`. Changing `Paragraph.php`, `List.php`, or `Wiki.php` to emit post-Tidy inter-block newlines would regress those historical verifiers without superseding them, so `#2632` is intentionally skipped and documented here.

## Validation

- `php -l` passed on `text-wiki/Text/Wiki/Render/Xhtml/Url.php` and `text-wiki/Text/Wiki/Render/Xhtml/Freelink.php`.
- `python3 conformance/refcorr99/verify_refcorr99_links.py`: PASS (2 live-backed corrections, 1 variation, 4 nonregression controls, 2/2 `snapshot-122` before-copies).
- `php-ref-refactor-gate.py --base-ref origin/main --tier 3 --corpus-limit 1000 --workers 8`: PASS (74/74 verifiers, 0 fail-flips).

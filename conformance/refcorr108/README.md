# REFCORR108 — AK/AL-Wave Master Live Wikidot Captures

## Provenance

- **Wave / Lane:** AK/AL-Wave offline-scan → live Wikidot verification, imported in Lane AM1 (`2026-12-09`)
- **Live site:** `sandbox-for-codex` (prefix `ak-wave-master`, `amc_listpages_content` fetch mode, 23 sandbox pages)
- **Live HTTP requests in this import round:** `0` (offline import from verified capture JSONs)
- **Imported count:** **93** clean, byte-exact, uncontaminated live captures out of 110 total captured cases:
  - Tier 1: **40** cases
  - Tier 2: **38** cases
  - Tier 3: **15** cases

Every imported record in `captures.json` has `found: true`, `stable: true`, and `saved_source_matches: true` (byte-exact round-trip of the saved wikitext source), along with full provenance (`site`, `page`, `url`, `revision_id`, `revision_no`, `capture_mode`, `tier`, `cluster`, `sources`, `orig_ids`, `wikitext`/`source`, `html`/`live_html`, and SHA-256 digests).

## Excluded Cases (17 of 110)

Seventeen cases from the 110-case live capture batch were intentionally omitted so that transport mutations and HTML wrapper artifacts are never imported as parser ground truth:

1. **Transport-modified on save (3 cases — `saved_source_matches: false`):**
   - `ak-030`: Wikidot stripped trailing whitespace at EOF on standalone page save; rendered HTML reflects the trimmed `saved_wikitext`.
   - `ak-082`, `ak-083`: Wikidot transport/storage stripped NUL (`0x00`) bytes on save; rendered HTML reflects the NUL-stripped source.
2. **Batch-page-contaminated (7 cases):**
   - `ak-010`, `ak-021`: Footnote cases rendered inside a shared batch page, causing shared footnote numbering and detached `<div class="footnotes-footer">` outside the per-case wrapper.
   - `ak-013`: `[[footnoteblock]]` on a shared batch page absorbed footnotes emitted by earlier cases on the same page.
   - `ak-012`, `ak-031`: Unbalanced `[[/div]]` closed the batch wrapper `<div>` prematurely, truncating the extracted case HTML.
   - `ak-020`: Batch wrapper context leaked an extra `<span>` / `<br />` boundary into the extracted block.
   - `ak-049`: `batch_clean` cross-case artifact from `ak-014` on the shared batch page (proven in Lane AM5), causing `[[=]]...[[/=]]` to fail to match normally.
3. **Standalone `#page-content` outer-`</div>`-absorption (7 cases):**
   - `ak-018`, `ak-099`, `ak-100`, `ak-107`, `ak-108`, `ak-109`, `ak-110`: Unclosed block containers (`[[div]]`, `[[collapsible]]`, `[[bibliography]]`) rendered on a standalone page absorbed the outer `#page-content` closing `</div>` during HTML extraction, producing synthetic trailing `</div>` tags that are not emitted by the wikitext parser itself.

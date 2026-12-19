# Live capture: obtaining provenance fields from a saved Wikidot page

Use this when capturing a live Wikidot page as evidence (a refcorr capture, or the live backing for a parity claim in an ftml PR). A capture records four provenance fields: the saved-page URL, the page ID, the revision ID, and the timestamp. This skill is the one home for how each field is obtained; `scripts/live_sandbox_harness.py` implements the same extraction.

- Saved-page URL: the canonical URL of the page after saving, on the sandbox site. Evidence comes only from saved pages; PagePreview output is provisional and is never a capture.
- Page ID: read `WIKIREQUEST.info.pageId` in the saved page's inline script (the harness extracts it with the regex `WIKIREQUEST\.info\.pageId\s*=\s*(\d+)\s*;`). There is no `WIKIDOT.pageId`; do not use it.
- Rendered HTML: the verbatim innerHTML of the `#page-content` element of the saved page.
- Source: read it back through the ViewSource module addressed by the numeric page ID and confirm it matches what was saved; `savePage` trims trailing whitespace and newlines, so a source ending in trailing whitespace will not read back byte-identical.
- Revision ID: the revision the page history shows for that save; a page's first save is revision 0.
- Timestamp: when the save was made, with its timezone.

Capture hygiene:

- Pace sequential saves (the convention recorded in existing captures is one save every 5.0 seconds) and reuse a capture instead of re-fetching the same page.
- Capture through a clean browser profile with no translation or ad-blocking extensions; extensions alter the DOM and contaminate the capture. A scripted route (the harness, or Playwright with an authenticated persistent profile) reads the page ID and `#page-content` through DOM evaluation, never from visible text or an accessibility tree.

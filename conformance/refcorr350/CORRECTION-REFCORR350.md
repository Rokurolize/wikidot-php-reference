# REFCORR350 — Authored anchor boundaries across paragraphs

An unscored anchor that spans blank lines is still one pair. In 63bd46e, Anchorlink split the source into paragraph-sized pieces and allocated a new pair around each one. That put a placeholder in front of later line syntax such as `: term : definition` and `= centered`. It also forced links to reopen after code. The Stage 2 workaround for this artificial split identified supposedly reopened anchors by comparing their HTML, which conflated separate links with identical attributes.

## Evidence

The saved pages were created sequentially on sandbox-for-codex, with a 5-second minimum interval after each completed save. Each capture records the page ID used for ViewSourceModule. The verifier compares the inner fragment of the authenticated saved page exactly, including line breaks and generated numbers.

The label in `[reader@example.org [[$x$]]]` exposes the reversed decimal Mathinline placeholder (REFCORR258). For two paragraphs in a single link, g01 exposes 9, while g04 exposes 11 for two separately authored links. The previous parser predicted 11 for both. For three paragraphs, g02 exposes 11 instead of 15. A blank final segment (g03), code (g05 and g06), a missing module (g08), and an opaque Raw token (g09) exhibit the same allocation rule. Scored and span-containing controls bound the change.

## Mechanism

Emit one start and end token around the entire matched body. Paragraph and later block rules then see the original line starts. In b12 and g05 the raw anchor crosses the paragraph close, code block and following paragraph. Unconditional libtidy closes it after the first paragraph, leaves an empty anchor inside the code div, and keeps the following text unlinked. The anchor before a second independent scored link in e10 and f04 must remain outside the code div even with identical attributes. Removing the redundant code-specific relocation lets Tidy distinguish the two cases. The module-specific Stage 2 path and Tidy configuration are unchanged.

Using the original 11,427 distinct corpus and conformance inputs, the correction changed the token table and raw HTML in 11 cases previously split across blank lines, with zero expansion or final HTML changes. Those intermediate differences are intentional and observable through the saved label probes. No old evidence or parity-invariant zone changed.

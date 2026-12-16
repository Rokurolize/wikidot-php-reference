# REFCORR353 — Module arguments and nested opaque spans

## Observation

Wikidot allocates the module family before Raw and Rawold. The reference parses in the established composition order and compacts temporary opaque tokens after parsing (REFCORR70). It previously restored only direct placeholders in the body. An argument containing one raw span advanced the next math token from 4 to 5. A double-backtick span containing an angle raw left its child allocated, even when the outer span was in a consumed module body.

In each saved page the reversed email label exposes the ID of an inline math token. With one module and the label paragraph, the label reads U+FFFD 4 U+FFFD. The same number appears with one or several raw arguments, including inside a double-backtick span. The reference at 1106104 gave 7 in bi06 and 6 in bi19. The inline, unclaimed module in bi14 and visible raw spans on either side in bi15 constrain the scope of compaction. The code body in bi16 is re-emitted and remains visible.

A form generates one temporary token per line, including blank lines. A module containing a three-line form reads 4 in bm05, identical to the module with one opaque span in bf06. Adding a line or a blank line leaves that number unchanged. An outer form still renders its literal module lines in bm12 and bm14. Code can cause the parser to re-emit a module body, in which case the visible form lines retain their allocations (bm17 and bn14). In bn01 a code block inside a hidden form still has its own allocation and the label reads 5.

## Tier 4 change

In renumberModuleFamilyBeforeRaw, restore the recorded source spans of opaque placeholders in both attr and module_body. Each pass can expose earlier placeholders in those source spans. Restore consumed form lines from their line text, leaving the existing newlines between them. Remove candidates in descending allocation order, when a discarded owner can no longer keep a child alive. Skip any placeholder still visible in the parsed source and retain any token referenced by surviving options or recorded spans. The rule order, module priority, renumbering map, literal U+FFFD recovery and Stage 2 purification are unchanged.

## Reproduction

The 51 pages were saved separately on the authenticated sandbox. Each source was checked by numeric ID with ViewSource. Run python3 conformance/refcorr353/verify_refcorr353.py to compare the three provenance records and the current saved-page render offline. The 34 changed cases all expose the allocation difference in final HTML.

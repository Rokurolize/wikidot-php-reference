# REFCORR354 — Allocate angle and double-at raw spans in separate passes

## Saved-page discriminators

An empty result after purification concealed two allocations. In bc04 a lone nested raw precedes an email label containing inline math. The earlier reference showed token 3. The saved label shows 7. One angle span, one outer raw and a paragraph pair account for the difference. The second angle in bc08 moves the number to 8. With no paragraph change the inline case bc09 moves by only two. The reversed label in be01 and be02 exposes both Raw IDs directly. The angle gets ID 1 even though the double-at span appears first in the source. This also explains the visible span after a four-at opener in bg01.

All 148 targeted pages matched on replay, including 107 differences from f2f74d6. Each pinned page was saved individually with source read back by numeric page ID. Run python3 conformance/refcorr354/verify_refcorr354.py to replay the exact saved bytes offline.

## Stage 1 and Stage 2

First consume each same-line angle raw through its first closer and decode its entities. Then scan the resulting bytes for a double-at opener with no preceding at sign. The first double-at closer wins and takes exactly two bytes. Extra at signs remain in the input for the opener lookbehind. The scanner advances to a closer or line boundary without backtracking over a long body. A nested angle placeholder suppresses the outer payload but leaves an empty Raw token with the claimed source span. Keeping the child reference lets opaque-body restoration and module compaction account for both passes.

The double-at body can end with a single LF when the next bytes are the closer. In be11 even a lone LF consumes a Raw ID. In be14 an inline delimiter cannot create an additional ID. The LF belongs in the pre-wrap span in render-raw. Tidy moves the resulting space or discards it in the surrounding markup. If the whole body is suppressed the LF goes with it (bg09 and bh15). A synthetic space sentinel or an extra Delimiter would change a label, an image head or the inline boundaries. The span and paragraph in bc04 are present before Tidy and absent afterwards.

In the external comparison bank the saved 2406_two_ml_raw_same_line fragment contains an empty paragraph between two letter paragraphs. An independent save of the bare source in br01 reproduces that exact output. Both raw spans retain a line break in Stage 1. Tidy removes their contents but keeps the paragraph around the intervening space. Adjacent spans in br18 give no such paragraph. The 22 follow-up cases covered extra spaces, tabs, comments, additional raw spans, EOF, containers and token labels.

## Historical evidence

The original REFCORR81 HTML stays intact. Its token assertions now reflect the saved be01 through be03 labels. The ledger updates two final renders. REFCORR121 used an image as a synthetic sentinel-leak control. Both bh01 and bh02 leave the image syntax literal. The page cited for the reduced REFCORR152 case, w47-s8-min-03 (ID 1470267231), actually contains the different full witness from that round. The independently saved bh15 reduction preserves precisely the original delimiters and confirms that no space remains.

The REFCORR81, 84, 152, 167 and 253 verifiers replay 112 frozen before-renders using complete predecessor trees. The pre-purification REFCORR84 archive is compared to its original Stage 1 records before applying Stage 2 once to the controls. No historical expected, capture, before-render or after-render file changed.

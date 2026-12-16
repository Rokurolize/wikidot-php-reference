# REFCORR368 — Preserve the closing position of scored outer links

## Mechanism

When an unscored link is nested in a scored one, Stage 1 can emit the outer close after the tail. Tidy closes the outer link at the inner opener. Its original closing placeholder still separates the line feeds on either side. The later Div, List, Newline and Paragraph rules can now see and consume those line feeds in order. A deferred close leaves the paragraph eligible for wrapping, and a following scored opener can trim its leading line feeds. A shared set tracks the deferred placeholders. Reuse the original end token when the tail finishes with a span or alignment closer.

In cm28 the previous parser allocated a break before the second bullet, leaving a literal star. The second list now forms and the saved math marker is 17. In cm01 the div opener consumes the malformed first line before Newline runs. Its marker is 10 instead of 11. In ee08 and ee09 the authored outer start already supplies the empty link after the heading when Tidy repairs the nesting. An extra synthetic pair shifted the marker by two.

The ef series distinguishes a line-feed-only gap from a horizontal space or tab followed by a line feed. Indices 9, 10 and 11 in ef01, ef04 and ef05 distinguish no extra token, one break and a paragraph pair. The ei and ek probes show that the scored join also consumes leading line feeds in front of later block syntax. An alignment opener that moves off the start of its line stays literal in ei13. Headings and quotes claimed before Anchorlink remain tokens.

## Evidence

All 228 source-verified saved pages across ci, cj, cm, ee, ef, eh, ei and ek match in full. The marker in the email label exposes the reversed Mathinline index even when the repaired fragments would otherwise look identical. Against d47b149 there are 80 corrections and 148 unchanged matches. This round retains all corrections and bounding variations and controls. All 12,899 pre-existing final renders remain byte-identical.

# REFCORR357 — Preserve the whitespace left by comment deletion

## Saved-page evidence

Deleting a comment allocates no token. On a line by itself `[!--gap--]` takes its immediately preceding newline with it. A space before the opener prevents that match. Prefilter already ran when the line still contained text, so this leaves a space between two newlines. In `cg02` both line breaks render, and the following inline math occupies slot 7. The previous parser produced the same breaks but allocated slot 8. A marker inside an email label exposes the original placeholder digits in reverse order in the saved HTML. The verifier compares the complete bytes, including those digits.

A non-rendering Comment token also changed which blocks saw an empty gap. `cg06` and `cg11` distinguish the blockquote and native list paths. `ce19` and `cf28` exercise the spaces between advanced table constructs. The `cj` cases move the same gap across scored links, list levels, code, notes, tag conditionals and simple tables.

## Mechanism

Use the ordinary callback for the original optional-LF comment pattern. Preserve every byte outside the match. Scored anchors consume intervening indentation and strip blank lines from the body, and scored spans likewise strip blank lines at their inner edges. No inspection of placeholder IDs is needed to identify whitespace.

Unscored spans must carry internal line breaks even when the body contains only whitespace. A literal blank line splits paragraphs across a token pair, whereas a line of spaces left by a comment yields two breaks. In `ck02`, `ck08` and `ck14` the following marker reaches slot 9 regardless of surrounding text. Dropping the boundaries early gave slots 5, 3 and 7 respectively. Stage 2 still removes the empty span where appropriate.

## Verification and scope

The 46 predecessor cases in REFCORR97, REFCORR171 and REFCORR222 use their complete historical trees. Combining old List, Newline or Div files with newer Comment or Anchorlink rules changes the old witness before those rules even run. The verifier checks the frozen files against the archives, compares the original pre-purification bytes for snapshot-119 and still checks the current render separately. Historical evidence is untouched.

The independent allocation of a synthetic break in a multi-paragraph footnote and the early conversion of a nested link tail into a break before Div runs remain separate investigations. Both also reproduce without a comment.

# REFCORR362 — Preserve empty divs and authored whitespace through Stage 1

## Evidence

Each input was saved independently on sandbox-for-codex and checked through ViewSource. In cy02–06 a heading crosses a closing div. With no gap, the heading ends in `</span>tail`. With one or two spaces, it ends in `</span> tail`. A line feed terminates the heading. A note produces the same contrast in cy07–11. Consuming spaces at the div closer and fabricating a line feed after every rendered closing div erased that distinction. The closer now ends at its last bracket. Scored divs, tabs and adjacent pipe delimiters exercise the same boundary in dc21–28 and de10–15.

## Empty elements

An empty div can split a span even when Tidy drops the div itself. In cy13–14 a single span becomes two. In de16–17 a span with an ID makes the repair visible inside both nested divs. The final df series varies depth, siblings, content and trailing whitespace. Stage 1 must emit the original pairs and keep their interior placeholders. The vanished flag still informs paragraph formation. Tidy owns splitting, reopening and discarding elements. In cy21–32 a broken table row also exposes the extra space from inserting a line feed before a div. No changes to the Tidy configuration are required.

## Corpus and replay

cw01 completes the p01564 save introduced in REFCORR361. cy01 and dc01 replay p02731 and p05573. The last two preserve the complete captured HTML. Their verifier binds the local tabview indices and script path to the saved per-widget IDs and versioned CDN prefix, then compares every byte including the JavaScript references. All other inputs compare directly.

The three L1E raw pins now have the authored adjacent tail. Their final HTML stays unchanged. REFCORR82 and REFCORR84 historically removed empty elements before Tidy. Their movement checks now compare the original revisions on either side of those changes. Current checks retain the token flags and final HTML, and now require the nested div and paragraph placeholders and exact Stage 1 wrappers. REFCORR197 replays its predecessor as a complete tree because its frozen Div parser consumed spaces that its contemporary renderer supplied again. The archived before and after records are unchanged.

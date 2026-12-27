# REFCORR410: inline pairs, spans, sizes, divs and lists are plain rules again

Live Wikidot parses these constructs with the simple rules of the original `Text_Wiki` and then runs Tidy. The code around the rules here imitated what Tidy does to their output. With that code removed, the simple rules give the live HTML, and on the eight corrections below the old code did not. All ten cases were captured from saved pages on `sandbox-for-codex` on 2026-12-27; `captures.json` has the full provenance.

| Case | What live shows |
| --- | --- |
| `nested-module-closer` | A module ends at the first `[[/module]]`, also when another opener stands before it. This contradicts REFCORR10. |
| `tighten-space-break` | A space before a line break stays in the text, and Tidy moves it. |
| `quoted-list-scored-span` | `[[span_]]` in a quoted list item leaves an opened, empty `<ul>` after the quote. The capture behind REFCORR108 `ak-036` lacks that `<ul>`; it was taken from a page that held many cases, and this page of its own supersedes it. |
| `bold-crosses-anchor` | `**[[a]]**z[[/a]]` is bold. |
| `strike-over-empty-raw` | A strike that starts and ends beside an empty raw text ends where its second marker is. |
| `list-token-order` | The items of `[[ul]]` and `[[ol]]` get their token numbers before the list itself does. Literal U+FFFD characters in the source make the numbers visible. |
| `uppercase-stray-closer` | A list ends at the first closer of any list. Items outside it are literal. |
| `size-line-end-space` | `[[/size]]` takes the text before it as it is, so a `# ` line at the end of the body is an empty item. |
| `html-module-order` (control) | `[[html]]` gets its token number before a module does. |
| `orphan-token-number` (control) | A number between two U+FFFD characters that belongs to no token is shown as text. |

**Whitespace at the end of a page.** Wikidot trims it when it saves the page. The parser used to imitate that in several rules, which was wrong for the same text inside a page. It no longer does. Where a capture or an entry in `superseded_overrides.json` records the stored text as `saved_source`, the round is rendered from that text. The final HTML of `refcorr200` still equals its pins for this reason.

**Pins from before Tidy ran on every render.** Rounds before 387 may hold such HTML. The round checker now runs those pins through Tidy, so `refcorr74`, `75`, `76`, `82`, `83`, `84` and `229` need no verifier of their own.

Against snapshot-202, 21 of 7,405 corpus sources render differently: the eight corrections, the two older cases with the same source as one of them (`refcorr75/1111-strike-two-lines`, `refcorr-next/1084-strong-anchor-start-control`), and eleven sources with whitespace at their end.

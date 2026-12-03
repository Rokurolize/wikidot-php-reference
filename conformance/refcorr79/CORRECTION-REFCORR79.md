# REFCORR79 — empty-element API route unsettled; four anchor-visible-reading closures

## Status

REFCORR79 is a measurement-closure round only. **No PHP parser, renderer,
harness, or configuration source is changed, and no correction is claimed.**

The authorized XML-RPC API route did not serve any page HTML, so the five
empty-element element-structure questions remain open. The only closures pinned
here are the four anchor/bold shapes whose frozen 2026-11-29 browser readings
already observed the decisive visible and link structure: **1085, 1024, 1027,
and 1028**.

## Live-access discipline and failed API route

The shared live index was consulted before live access and the consultation is
recorded in the lane artifact `index-consultation.json`: 16,578 rows, with the
grouped immutable `task31/triage-probes` and `task31/triage-probes-2` rows but
no exact per-source rows for the nine sources in this round. A preflight row
was appended to `/home/roku/.local/state/wikijump/muse-bhl/live-access-ledger.jsonl`
before any live request.

The credential environment was present (`WIKIDOT_APP_NAME` and
`WIKIDOT_API_KEY`). The credential values were not printed or stored. The lane
attempted only the brief-authorized `pages.get_one` API route against existing
sandbox pages; it did not create, edit, mutate, or successfully recapture any page (zero pages touched in the
ledger sense), and it did not use a browser probe or start any new probe cycle.

Observed request sequence, also preserved in `api-failure.json`:

1. Six authenticated Python `xmlrpc.client` `pages.get_one` attempts, one each
   for `muse-probe-t31-b`, `-c`, `-d`, `-e`, `-f`, and `-o` through
   `https://www.wikidot.com/xml-rpc-api.php`, each failed locally with
   `ProtocolError: 308 Permanent Redirect`. No XML-RPC application response and
   no page HTML was returned.
2. Two unauthenticated endpoint diagnostics (one HEAD and one empty POST, with
   no page method invoked) returned the expected HTTP 401 Basic-auth challenge.
3. A manual authenticated XML-RPC `pages.get_one` call for
   `site=sigma10-jp-test`, `page=muse-probe-t31-b` at
   `https://www.wikidot.com/xml-rpc-api.php` returned HTTP 200 with an XML-RPC
   fault: faultCode **403**, faultString **Access to this site through the API
   is forbidden (configure in "Manage Site > API")**. No page HTML was returned.
4. The same manual authenticated `pages.get_one` call through
   `https://sigma10-jp-test.wikidot.com/xml-rpc-api.php` returned the same
   XML-RPC faultCode **403** and faultString. No page HTML was returned.

Therefore the binding raw-byte comparison could not be formed for any page:
there were zero successful authenticated page reads, zero bytes of served page
HTML, zero page mutations, zero pages created, zero pages edited, and zero new
probe-page cycles. The 403 is a site API-access refusal, not evidence about the
renderer.

## Snapshot-95 empty-element rederivation — open, not adjudicated

The snapshot-95 reference renders the five disputed isolated sources as
follows. These are reference rederivations only. Because the API route failed,
they are **not** live measurements and no correction is made from them.

| finding | source | snapshot-95 reference render | question left open |
|---|---|---|---|
| 974 | `[[span]]\n= [[/span]]` | `<p style="text-align: center;"></p>` | whether live emits the empty centered paragraph or nothing |
| 968 | `[[div]]\n[[div]]\n[[/div]]\n[[/div]]` | `<div></div>` | whether live emits the empty div or nothing |
| 970 | `[[div]]\n{{}}\n[[/div]]` | `<div><p></p>\n\n</div>` | whether live emits the div containing an empty paragraph or nothing |
| 1041 | `x[[span]][[span]][[/span]][[/span]]` | `<p>x<span></span></p>` | whether live emits the empty span after `x` or only `x` |
| 1153 | `= [[span]][[/span]]` | `<p style="text-align: center;"></p>` | whether live emits the empty centered paragraph or nothing |

The browser run's visible-text evidence agrees with the reference at the
visible level for these five shapes (nothing visible, or only `x` for 1041),
but it did not expose outerHTML. That visible agreement is exactly why the
empty-element structure remains unobserved. REFCORR79 does not invent a reading.

## Measurement closures pinned

The following four pins are visible/element-reading closures. They are not raw
byte equality claims. Their evidence is the immutable browser capture record in
`/home/roku/.local/state/wikijump/muse-bhl/lanes/probe-t5-adjudicate/probe-captures-20261129.json`,
whose method explicitly did not expose raw outerHTML. The exact strings below
are the snapshot-95 reference render pins after stripping only trailing output
newlines, and the frozen browser readings observe the decisive structure stated
for each row.

| finding | source | exact reference pin | closed visible/element reading |
|---|---|---|---|
| 1085 | `[[a]]**[[/a]]**y` | `<p><a href=""></a>y</p>` | an empty-href, empty-text anchor followed by plain `y`; the `**` pair is consumed without visible bold or text |
| 1024 | `[[a]]** [[/a]]y` | `<p><a href="">** </a>y</p>` | the anchor's visible text is the literal `**`, followed by plain `y`; no bold forms |
| 1027 | `[[a]]** [[/a]] y**` | `<p><a href="">** </a> y**</p>` | the anchor's visible text is the literal `**`; ` y**` is plain text and no bold forms |
| 1028 | `[[a]]**[http://foo x]**[[/a]]y` | `<p><a href=""></a><a href="http://foo">x</a>y</p>` | the outer empty anchor is split by the nested link, producing an empty anchor, a sibling `http://foo` link with text `x`, then plain `y`, with no bold |

For 1024 and 1027 the exact reference strings include the space inside the
anchor because that is what the reference emits. The live browser reading did
not expose whitespace ownership. Accordingly, the pins close only the visible
reading described in the table; they do **not** close the live placement of
that space.

## Open remainders explicitly not claimed

- **974/968/970/1041/1153 empty-element structures:** API-unsettled because no
  served page HTML was read.
- **1008 `<li><span>` wrapping:** still open; the browser reading saw the list
  item `i` but could not expose whether its content is wrapped in a span.
- **1085 empty-`<strong>` presence:** still open; the browser reading established
  no visible bold, not whether an empty strong element exists in served HTML.
- **1024 space inside or outside the anchor:** still open; the browser reading
  established visible text and link ownership of `**`, not whitespace ownership.

## Pins and verifier

`cases.jsonl` contains the four closure sources. `expected.json` pins their
exact reference fragments. `captures.json` copies the frozen browser evidence
with provenance and explicitly marks `raw_html_available=false`.
`open-remainders.json` names the five API-unsettled empty-element questions and
the three other open sub-questions. `api-failure.json` records the request
sequence and the XML-RPC 403. `verdicts.jsonl` separates the four
`measurement-closure-visible-reading` rows from the five `open-api-unsettled`
rows.

`verify_refcorr79.py` checks exact reference render pins, source hashes,
capture validity flags, the precise visible-reading oracles, rederivation of
the five open reference renders without adjudicating them, the named open
remainders, and the API-failure record. Final verifier output:

```text
REFCORR79: 4 visible-reading closures; zero parser corrections; 5 empty-element questions open
  closure exact reference pins:  4/4 failures=[]
  capture/source hash pins:      4/4 failures=[]
  frozen capture validity pins:  4/4 failures=[]
  visible-reading oracles:       pass failures=[]
  open-shape reference rederive: 5/5 failures=[]
  named open remainders:         pass failures=[]
  API-failure record:            pass failures=[]
  verdicts:                      pass failures=[]
```

Because this round changes no parser or renderer behavior, it can cause no
correction-induced corpus movement. The full verifier sweep, frozen gates, and
corpus audit evidence are recorded in the lane RESULT.md for completeness.

## REFCORR84 supersession addendum

REFCORR79 correctly recorded findings 968, 970, and 1041 as API-unsettled at that time. The later PROBE-ELEM raw served-HTML pass settled all three, and `conformance/refcorr84/` now carries their exact correction pins. Their rows in `open-remainders.json` are retained under `superseded_empty_element_questions` for provenance. The 974/1153 rows are not reclassified here because those later measurement closures are outside this lane; this is a status update for the three corrected findings only, not a claim that REFCORR79 had raw-HTML evidence.

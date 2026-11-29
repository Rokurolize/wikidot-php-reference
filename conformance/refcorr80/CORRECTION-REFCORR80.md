# CORRECTION-REFCORR80: automatic-link href backslash normalization

## Evidence

REFCORR80 uses only the frozen immutable capture group `link/t5-needs-probe-a` in `/home/roku/.local/state/wikijump/muse-bhl/lanes/probe-t5-adjudicate/probe-captures-20261129.json`; no new live probe cycle was spent. The grouped probe page `muse-probe-t5-link-needs-probe-a` is indexed as valid and saved-source byte-exact. Its capture method exposes decoded href and link text and reconstructs fragment HTML from that inspection; raw entity spelling and target attributes were not exposed. The five direct readings are:

| row | source | live href | live link text |
|---|---|---|---|
| `t5-0581` | `http://ab|\c` | `http://ab|/c` | `http://ab|\c` |
| `t5-0616` | `[http://ab|\c]` | `http://ab|/c` | `http://ab|\c` |
| `t5-0619` | `[http://ab|\c<NBSP>label]` | `http://ab|/c%C2%A0label` | `http://ab|\c<NBSP>label` |
| `t5-0699` | `[*http://ab|\c]` | `http://ab|/c` | `http://ab|\c` |
| `t5-0702` | `[*http://ab|\c<NBSP>label]` | `http://ab|/c%C2%A0label` | `http://ab|\c<NBSP>label` |

The snapshot-95 reference kept the authored backslash in the href on all five shapes while already preserving that backslash in visible text and already percent-encoding the NBSP in the two NBSP hrefs. The bracketed forms are fallback automatic links rather than described links: no ASCII space separates a target and label. The starred forms add the reference's established `target="_blank"` surface; because the frozen inspection did not expose target attributes, that attribute is pinned only as an unchanged reference regression surface, not as new live evidence.

## Correction

`text-wiki/Text/Wiki/Render/Xhtml/Url.php` now normalizes backslashes to `/` in the emitted href only for Url tokens whose type is `inline`, the reference's automatic-link label surface. The rewrite is in the renderer's link-target normalization stage after the raw target has been copied for the external-link registry and before non-ASCII percent-encoding and HTML attribute escaping. The token text is not rewritten, described-link targets are outside this automatic-link surface, and targets without backslashes are byte-identical before and after the correction. The pre-correction file is `Url.php.before-refcorr80`.

## Pins

`cases.jsonl` carries the five live-backed shapes and five corresponding no-backslash scope controls. `captures.json` carries the frozen href/text/html readings with source and HTML hashes plus the inspection caveats. `expected.json` pins the corrected exact reference fragments after stripping only the harness driver's trailing newline. `before-render.jsonl` and `after-render.jsonl` pin the movement compactly. `verify_refcorr80.py` renders the cases in the current tree, reconstructs a temporary snapshot-95 baseline tree from the before-copy, and checks: exact source hashes; exact corrected render bytes; frozen capture validity and hashes; exact href and visible-text oracles; one-purify canonical live fidelity with only the unobserved target attribute masked; byte identity of all five no-backslash controls; replay of all five pre-correction renders; correction movement; preservation of the visible backslash; and the before-copy SHA/snapshot-95 provenance chain.

Final pin-verifier output:

```text
REFCORR80 pins: 5 live-backed automatic-link shapes + 5 no-backslash scope controls
  source hash pins:              10/10  failures=[]
  expected-render byte pins:     10/10  failures=[]
  frozen capture validity/SHA:   5/5  failures=[]
  exact href/text oracles:       5/5  failures=[]
  one-purify canonical fidelity: 5/5  failures=[]
  no-backslash byte identity:    5/5  failures=[]
  before-render replay pins:     5/5  failures=[]
  after-render record pins:      5/5  failures=[]
  correction movement/scope:     pass  failures=[]
  before-copy chain:             sha256=True snapshot-95=True
  evidence caveat:               target attributes and raw entity spelling unobserved; canonical live comparison masks only target
```

The canonical comparison follows the binding symmetric metric: frozen live fragment bytes are canonicalized directly, while reference output is canonicalized after exactly one purifyHtml/libtidy-equivalent pass and is never tidied twice. Because the capture did not expose target attributes, the comparison masks only that attribute on both sides; the separate exact oracle still pins the reference's unchanged `target="_blank"` regression surface on the two starred forms. Production was not accessed.

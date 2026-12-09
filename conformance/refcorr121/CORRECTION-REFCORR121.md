# REFCORR121: attributeless div wrapping only empty cross-line raws vanishes

Classification: `correction` for the bank-pinned gem shape; the remaining
shapes are `control` pins. Offline round: zero live HTTP requests.

## Symptom

Bank case `gem-m4-live-results::2406_div_two_ml_raw`
(`[[div]]\n@@\n@@\n@@\n@@\n[[/div]]`) was excluded from the equivalence
bank as a non-parser artifact (one of the 320). Stub-and-rerun audit (L1d
lane `sub-320-excl`) showed it is a false exclusion: live renders
`<div>\n<p><br /></p>\n</div>`, the reference rendered `<p><br /></p>` —
the div vanished.

## Mechanism (two layers; this round fixes layer 1)

1. Cross-line empty raw `@@ … @@` becomes the sentinel `\xFE\xFE`
   (`Raw.php:205,212`, no token). `Size.php` flattened the sentinel to a
   space immediately, so `Div.php` saw whitespace-only content
   (`trim($content) === ''`) and marked the pair `vanished`
   (REFCORR2 C-STAGE2-2 truly-empty suppression), and
   `Render/Xhtml/Div.php` dropped the tags.
2. The `@@@@` family instead produces a real Raw token with empty text;
   Div keeps the pair but `Tighten.php`'s invisible-container pass marks
   it vanished. Stage-2 libtidy then eats the resulting empty `<p></p>`.
   Layer 2 still diverges (see Residual) and needs its own live-pinned
   round.

## Fix (variant 2, measured by L1d verifier-B; hardened on review)

- `Size.php`: stop flattening `\xFE\xFE` to a space (sentinel survives to
  Div; Div can tell raw-derived space from source whitespace).
- `Newline.php`: flatten `\xFE\xFE` to a single space at the start of
  `parse()` (immediately before Paragraph, preserving the old downstream
  bytes; rule order Raw → Size → Div → Newline → Paragraph verified in
  `Wiki.php`) **and** flatten the sentinel in token string values captured
  by rules between Size and Newline (e.g. Image src baked `%FE%FE` into
  its token when only the source was flattened). Pre-REFCORR121 the Size
  flattening made both forms spaces; the token walk restores that.
- `Div.php`: an attributeless div is vanished only when content is
  whitespace-only with sentinel pairs counted as space **and** no
  paragraph run of ≥ 2 raw-only lines (counting `\xFE\xFE` pairs) is
  present. Truly-empty and whitespace-only divs keep the C-STAGE2-2
  suppression. (Review caught the first cut using raw `trim()`, which
  never strips `\xFE` and made the run detector dead code; the clause now
  uses the sentinel-replaced trim so the detector is live.)

Known remaining window (probe-only path): restricted renders that include
Size but not Newline can still leak the sentinel; full-pipeline renders
always flatten in Newline. Sets without Size already leaked pre-round.

## Residual (documented, not claimed fixed)

- `[[div]]\n@@\n@@\n[[/div]]` (2 raw lines) and `[[div]]\n@@@@\n[[/div]]`
  still render empty (layer-2 Tighten suppression). ftml keeps the
  wrapper for ≥2 raw-only lines; no offline live pin adjudicates the exact
  bytes for these shapes, so they are pinned here as unchanged controls
  pending a live-backed Tighten/Stage-2 round.
- The equivalence prover normalizes both sides through the reference
  libtidy, so `purify("<div>\n<p></p>\n</div>") == ""`: bank cases
  `2422_div_raw_space_raw` and `2406_two_ml_raw_same_line` read as match
  although no local tree reproduces live's bytes (verifier-B cross-cutting
  note). Out of scope here.

## Evidence

- `before-render.jsonl` / `after-render.jsonl`: only the gem case changes
  (`<p><br /></p>` → `<div>\n<p><br /></p>\n</div>`, byte-equal to the
  frozen live capture); all 9 controls byte-identical, including the
  image-crossline-raw leak guard (sentinel in a captured token value
  flattens back to the pre-round space) and blank-separated raw runs.
- `verify_refcorr121.py`: red on the `.before-refcorr121` files, green
  after.

# CORRECTION-REFCORR72: scp-cn-048 +2 collision residue is a measurement closure

REFCORR72 is a measurement closure, not an executable parser correction. No PHP parser or renderer source file is changed.

## Residue re-derived offline

The byte-exact `scp-cn-048` sandbox control from REFCORR70 was reused without re-probing it. In the snapshot-93 post-parse stream, the first disputed position is a literal U+FFFD followed by authored digit `4` immediately before the original Strong-end placeholder `68`; the collision consumes the placeholder opener and leaves `68` visible before `LN5`. At each `<S6m}S` position a literal U+FFFD followed by authored digit `1` stands before the original Typography-space placeholder `91`, with authored digit `7` after that placeholder; the collision inserts Module token `1` and leaves the visible concatenation `917`. Live instead serves `70` and `937` at the same positions. The REFCORR70 exact source contains one empty `[[footnoteblock]]`, and the Footnoteblock rule is ordered before Size, Strong, and Typography, so a live-only empty-block start/end pair was the named two-token allocation hypothesis.

## Probe evidence

Exactly four new immutable probe pages were created once on `sandbox-for-codex` after the 2026-11-29 00:00 UTC reset and were never edited: `muse-p-plus2-fnb-before`, `muse-p-plus2-fnb-after`, `muse-p-plus2-exact-nofnb`, and `muse-p-plus2-newline-ladder`. All four captures are valid, stable across two anonymous GETs, and saved-source byte-identical.

The empty-footnoteblock collision control and the position control both serve `<p><span style="font-size:large;">1x</span></p>`, byte-identical to the zero-Footnoteblock-token reference. If live allocated a start/end pair for the explicit empty block, the Size-start placeholder would move from `1` to `3` in both shapes because Footnoteblock is rule-pass ordered before Size. Position before or after the collision makes no difference. The explicit empty Footnoteblock allocation hypothesis is therefore excluded.

The exact-source ablation removes only the literal `[[footnoteblock]]` bytes and retains the surrounding newlines. Its live rendered bytes are exactly identical to the unablated REFCORR70 exact capture (`html_sha256` `bde0d9da8db592a2e6d82708ed07d548f6aa730b2f1e203990a3a85693aafbed` in both captures), while its source hash differs as intended. The reference token stream and render are also unchanged because the reference already allocated zero tokens for the empty block. Both sides therefore show zero digit movement under ablation: live remains `70` and `937/937`, while the reference remains `68` and `917/917`.

The newline/paragraph ladder uses a Rate module, an empty Raw atom, and an eight-blank-line run before the collision. Live is byte-identical to the settled REFCORR70 one-blank-line module/empty-Raw capture (`html_sha256` `8222cbdc53519f25407e6dd8eeb9f76a9ffe875fcd5156afbbc4f93f04dbf3a1`), and after the standard Rate-widget substitution the reference is byte-identical as well. The Size-start leak remains `3`; a length-dependent Newline/Paragraph invisible allocation is therefore excluded. Because this page has no explicit footnoteblock, the same digit also excludes a live-only empty Footnoteblock allocation from the end-of-document fallback: such a pair ordered before Size would have shifted the Size-start leak to `5`.

## Adjudication

After substitution of the fossil Rate marker by the live Rate widget, the ablated exact live and reference renders have the same length and differ only in the four digit character positions that form `70` versus `68` and the two instances of `937` versus `917`. Every other byte is identical. Under the binding collision-probe comparison discipline, masking only those named digit residues makes the exact ablation canonically identical.

The residue is therefore closed as a measurement residue of the corrupted U+FFFD numeric-collision oracle, not as a correctable parser allocation. This closure rules out a live-only empty Footnoteblock start/end pair whether the block appears before or after the collision, rules out any explicit-versus-fallback Footnoteblock contribution to the exact `scp-cn-048` token count, and rules out a blank-run-length-dependent invisible Newline/Paragraph allocation in the module/empty-Raw control shape. It does not justify editing Strong, Typography, or any other parser family: the granted probes found no token-allocation shift on which such an edit could be based.

## Pins and validation

`cases.jsonl` contains the four immutable sources; `captures.json` contains the stable byte-verified live captures; `expected.json` and `tokens.jsonl` pin the snapshot-93 reference outputs; `probe-design.json` records the four probe cells; `verdicts.jsonl` records the adjudications. `verify_refcorr72.py` checks capture validity, exact reference render and token pins, direct and canonical live fidelity of the three reduction controls, the exact ablation digit pin, the masked canonical equality of the ablated exact shape, and the zero-Footnoteblock token pin.

Final verifier output:

```text
REFCORR72 pins: 4 immutable measurement-closure probes checked
  capture validity:                   4/4  failures=[]
  expected-render byte pins:          4/4  failures=[]
  expected-token byte pins:           4/4  failures=[]
  direct live fidelity controls:      3/3  failures=[]
  one-purify canonical controls:      3/3  failures=[]
  empty-footnoteblock zero-shift:     pass  failures=[]
  newline-ladder zero-shift:          pass  failures=[]
  exact-ablation digit residue pin:   pass  failures=[]
  exact ablation masked canonical:    pass  failures=[]
  zero Footnoteblock token pin:       pass  failures=[]
  adjudication: measurement closure; no parser correction (Footnoteblock and Newline/Paragraph invisible-allocation hypotheses ruled out)
```

The four corpus audits, full tree verifier sweep, and frozen gates are the landing bar for a correction. Because this lane ships no parser/renderer implementation diff, there is no correction-induced corpus movement to audit; the new pin verifier itself is green. Production was not accessed.

# CORRECTION-REFCORR86: explicit-list loose text preservation

REFCORR86 corrects `snapshot-108` dropping loose text inside an explicit `[[ul]]`/`[[ol]]` block that also contains `[[li]]` items. Saved live Wikidot preserves that text; this round makes the PHP reference match the captured live fragments. No live Wikidot operation was performed for this round.

## Evidence

- Issue: `Rokurolize/ftml#2182` ("Reference bug: snapshot-108 drops saved-live loose text in explicit lists with [[li]] items").
- Saved page: `https://sandbox-for-codex.wikidot.com/ftml-batch-verify-20261207-141144-0b9626d4`.
- Page id `1470227051`, revision no `0`, revision id `1548860573`, saved source SHA-256 `0b9626d4fc2a8ed156ddcddbd196b2f7a574ca704eb0305554d433e870e383fd` (suffix `0b9626d4`), page content SHA-256 `54aeac3bc2ac2d4b0d94a0d36cc937c4085a2bd9384e6c41e3cf10c027864eb1`, double-fetch stable, `saved_source_matches` true, every case found and stable.
- Frozen evidence bundle on the lane host (hashes pinned in `captures.json`):
  - `/home/roku/.local/state/wikijump/muse-bhl/max-ftml-break-bq-list/ftml-c-live-batch-cases.json` (SHA-256 `3dce55e2aa3bbc64592bab5dcb43870fbcee940085114c2537dc5769537417de`)
  - `/home/roku/.local/state/wikijump/muse-bhl/max-ftml-break-bq-list/ftml-c-live-batch-results.json` (SHA-256 `081c6275eb911b109590e069a7cd4e37d2b9bb95273485795b2694cf8d7cf844`)

The per-case live fragments are exactly the issue table's bytes:

| case | saved live output |
| --- | --- |
| `ul-loose-before-li` | `<ul>\n<li style="list-style: none">loose</li>\n<li>a</li>\n</ul>` |
| `ul-loose-between-li` | `<ul>\n<li>aloose</li>\n<li>b</li>\n</ul>` |
| `ol-loose-before-li` | `<ol>\n<li style="list-style: none">loose</li>\n<li>a</li>\n</ol>` |

The batch page scopes each case fragment. A standalone top-level non-scored explicit list additionally ends with the established live root terminator `<br />` (see `conformance/listblocks/SECTION.md`, and the frozen root capture `/home/roku/.local/state/wikijump/muse-bhl/max-ftml-break-bq-list/ftml-c-root-captures.json`, key `plainul-textonly-root`, live `<ul>...</ul>\n<br />`). The verifier therefore requires the corrected root render to equal the frozen live fragment followed by exactly that terminator; no other normalization is applied.

## Mechanism

`text-wiki/Text/Wiki/Parse/Default/List.php` in `buildExplicitListBlock()` discarded the bytes between `[[li]]` matches. REFCORR86 scans that gap after nested-list placeholders are masked:

- loose text before the first `[[li]]` is emitted as one none-styled synthetic item (`explicit_none_item_start` / `explicit_none_item_end`), rendering `<li style="list-style: none">loose</li>`;
- loose text after an item and before the next `[[li]]` is appended to the preceding item's body, rendering `<li>aloose</li>`;
- whitespace-only gaps, nested-list placeholders, and text after the last item before the block closer are untouched, because the captured evidence covers only the two corrected shapes.

The only changed PHP file is `text-wiki/Text/Wiki/Parse/Default/List.php`. The pre-correction file is `List.php.before-refcorr86`, SHA-256 `93e5782ca02a9b462febe317fa8db3df68d93978d95b13242d203ea9e3373be5`, byte-identical to `snapshot-108:text-wiki/Text/Wiki/Parse/Default/List.php`.

## Cases

`cases.jsonl` carries exact source bytes and SHA-256 pins:

- `correction` (live-backed): `ul-loose-before-li`, `ul-loose-between-li`, `ol-loose-before-li`.
- `variation` (mechanism movement, no new live claim): `variation-ol-loose-between-li`, `variation-scored-ul-loose-before-li`.
- `control` (byte-identical before/after): ordinary items only; whitespace-only gap; loose text after the last item (deliberately unchanged); text-only block with no `[[li]]`; nested list attachment.

## Boundaries

- No new live Wikidot operation; only the frozen bytes from `ftml#2182` are used.
- `ftml#1932` remains blocked until this reference correction is published and FTML is re-pinned afterwards. No FTML or Wikijump file is touched here.
- The uppercase/raw-case explicit-list machinery and the no-item none-item path are unchanged; their existing pins stay green under the full verifier sweep.

## Validation

Run from the repository root:

```sh
python3 conformance/refcorr86/verify_refcorr86.py
python3 - <<'PY'
import pathlib, subprocess, sys
root = pathlib.Path.cwd()
scripts = sorted((root / 'conformance').rglob('verify_*.py'))
failed = []
for script in scripts:
    rel = script.relative_to(root)
    print(f'== {rel} ==', flush=True)
    rc = subprocess.run(['timeout', '360', 'python3', str(script)], cwd=root).returncode
    if rc:
        failed.append((str(rel), rc))
print(f'{len(scripts) - len(failed)}/{len(scripts)} passed; failures={failed}')
sys.exit(1 if failed else 0)
PY
```

Expected-runtime notes: PHP 8 with CLI FFI and libtidy 5.8.0 (`libtidy.so.58`) are required for full-fidelity rendering. The verifier uses a temporary baseline tree with only the preserved predecessor `List.php` restored; the working tree is never reverted.

## Addendum (REFCORR87)

Nonregression control `control-text-only-no-li` (`[[ul]]\nfirst\n\nsecond\n[[/ul]]`) was subsequently superseded by root saved-page live evidence in `Rokurolize/ftml#2184` (`ftml-c-root-explicit-20261208a-plainul-two-paragraph-root`) and fixed in `conformance/refcorr87/`: the final blank-line-separated run in a no-`[[li]]` explicit list stays bare at page root (`<ul>\n<li style="list-style: none">firstsecond</li>\n</ul>\n<br />`, restored for the terminator newline by porting `54fa9c031c94`) rather than wrapping `second` in `<p>`. Historical `expected.json`, `before-render.jsonl`, and `after-render.jsonl` remain untouched as snapshot-109 provenance; `verify_refcorr86.py` verifies `control-text-only-no-li` against the REFCORR87 expectation.

## Addendum (REFCORR100)

Nonregression control `control-loose-after-last-item` (`[[ul]]\n[[li]]a[[/li]]\ntail\n[[/ul]]`, originally marked `"tail-after-last-item handling deliberately unchanged (no live evidence)"`) was subsequently superseded by saved-page live evidence in `Rokurolize/ftml#2624` (`https://sandbox-for-codex.wikidot.com/ab1-explist-tail-20261208-215653-24f85b69`, rev 0 / `revision_id=1548886617`) and fixed in `conformance/refcorr100/`: live Wikidot appends trailing loose text after the final `[[/li]]` onto the last `<li>` item (`<ul>\n<li>atail</li>\n</ul><br />` at root). Historical `expected.json`, `before-render.jsonl`, and `after-render.jsonl` remain untouched as snapshot-109 provenance; `verify_refcorr86.py` verifies `control-loose-after-last-item` against the REFCORR100 expectation.

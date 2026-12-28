# wikidot-php-reference

A standalone, runnable PHP 8 reference implementation of Wikidot's wikitext parser, behavior-corrected rule by rule into an executable specification of live Wikidot saved-page rendering. It serves as the differential oracle for the Rust parser [ftml](https://github.com/Rokurolize/ftml) and its equivalence proofs, with frozen live captures and executable verifiers preserved in `conformance/`.

## Provenance

The codebase derives from the original Wikidot 1 open-source release (mirrored at [gabrys/wikidot](https://github.com/gabrys/wikidot)), principally its vendored `Text_Wiki` library. That archived upstream source provides the structural skeleton—an ordered pipeline of 71 active parse rules—while live Wikidot saved-page output is the sole behavioral authority. Every rule divergence discovered against live captures is corrected and pinned in `conformance/`. This project is not affiliated with Wikidot.

## Architecture

Rendering runs in two stages driven by `text-wiki/Text/Wiki.php`:

- **Stage 1 (Parse & Xhtml Render):** `Text_Wiki` applies 71 active parse rules in fixed order (`text-wiki/Text/Wiki/Parse/Default/`), allocating `\xFF`-delimited token placeholders and recording authored source spans, then renders tokens through `text-wiki/Text/Wiki/Render/Xhtml/`.
- **Stage 2 (Unconditional Structural Repair):** `Text_Wiki_Internal_Stage2Purifier::purifyStage2()` (`text-wiki/Text/Wiki/Internal/Stage2Purifier.php`) runs unconditionally on every rendered document (matching live Wikidot's `WikiTransformation::purifyHtml` pipeline), invoking `libtidy.so.58` directly via PHP FFI using live Wikidot's measured binding configuration (`indent=0`, `output-xhtml=1`, `wrap=0`, `preserve-entities=1`, `show-warnings=0`, `show-errors=0`, no `tidyCleanAndRepair`, `<!--wrapdelimiter-->` wrapper, and `muted=""`, `open=""` and `playsinline=""` on `<iframe>`, as live's older Tidy prints them).

[`docs/runtime-differences.md`](docs/runtime-differences.md) lists where PHP 8, PCRE2 and libtidy 5.8.0 differ from live Wikidot's runtime and how the code compensates.

## Layout

- `text-wiki/`: Standalone `Text_Wiki` library modernized for PHP 8 and corrected through `REFCORR117` (latest tag `snapshot-129`, plus PRs `#154` and `#155` on `main`), with parse rules under `Text/Wiki/Parse/Default/`, Xhtml renderers under `Text/Wiki/Render/Xhtml/`, and modular internal helpers (including `Stage2Purifier.php`) under `Text/Wiki/Internal/`.
- `wikidot-root/`: Minimal reconstructed runtime root (`lib/WDStringUtils.php`, `conf/wikiparser/`, a small `lib/PEAR.php` shim, and the external `lib/Text_Highlighter/` 2007-06-03 PEAR snapshot at upstream `0fab9c0`).
- `harness/`: Offline CLI drivers with no database or web server required:
  - `transform.php`: Renders or tokenizes a single wikitext document from stdin.
  - `batch.php`: JSONL batch driver supporting `expand` (Include-only expansion), `render` (full Stage 1 + Stage 2 Xhtml pipeline), `render-raw` (Stage 1 raw Xhtml before Stage 2 Tidy), and `tokens` (parse token table).
  - `probe-source.php`, `state-restricted.php`, `render-restricted.php`, `prefix-source.php`, `rule-bisect.php`, `batch-census.php`, `statics-probe.php`: Post-parse source inspection, rule-subset, and bisection drivers.
  - `pages.php`, `ozone-stubs.php`, `wiki-config.php`: In-memory page universe, runtime stubs, and production-equivalent parser configuration.
- `conformance/` and `conformance-ufffd/`: Provenance-backed differential records from R2 through `REFCORR117` (`conformance/refcorrNN/`), containing frozen live captures, exact expectations, before/after renders, predecessor snapshots, correction notes, `conformance/stage2_purify.py` (for purifying frozen pre-Stage-2 archive pins), and executable Python verifiers.
- `docs/runtime-differences.md`: Runtime differences from live Wikidot, with the evidence for each.
- `AGENTS.md`: Maintainer guidelines, REFCORR workflow, 4-Tier Refactoring Viability Matrix, and merge-gate requirements.

## Runtime requirements

- **PHP 8.6** (CLI) with the `FFI` extension enabled.
- **`libtidy.so.58`** (libtidy 5.8.0) resolvable by PHP FFI. Because Stage 2 runs unconditionally on every render, FFI + `libtidy.so.58` are required for full-fidelity output. The stock `tidy` CLI is not an equivalent oracle because it performs an extra clean-and-repair pass and decodes numeric entities by default. If FFI or `libtidy.so.58` is unavailable, `Text_Wiki_Internal_Stage2Purifier::purifyStage2()` falls back to returning the unrepaired Stage 1 fragment.
- **Python 3** for running the conformance verifier suite.

## Running it

Run commands from the repository root:

```sh
# Render a single document through the full pipeline (Stage 1 + Stage 2 Tidy)
printf '%s\n' 'Hello **bold** world.' | php harness/transform.php render

# Dump the parse-phase token array as JSON
printf '%s\n' 'Hello **bold** world.' | php harness/transform.php tokens

# Run the JSONL batch driver (modes: expand, render, render-raw, tokens)
printf '%s\n' '{"id":"x","source":"Hello **bold** world."}' | php harness/batch.php render
```

## Conformance and validation

`conformance/` holds the evidence: rounds of wikitext sources, the render expected for each, and captures of the saved Wikidot pages they come from. Run every suite from the repository root (about five seconds, no network):

```sh
python3 scripts/run_conformance.py
python3 scripts/conformance_index.py table    # which rounds are about tables
```

Structural refactors in `text-wiki/` and `harness/` are governed by the **4-Tier Refactoring Viability Matrix** in `AGENTS.md` and validated offline (zero live Wikidot calls) by the 4-stage automated refactoring gate (`php-ref-refactor-gate.py`):

- **Gate 0 (Syntax, Preflight & Tier Guard):** `php -l` passes on modified files, PHP FFI + `libtidy.so.58` smoke test, invalid UTF-8 and reused-instance determinism checks, and protection of Tier 4 `// PARITY-INVARIANT:` zones, frozen `conformance/refcorr*/` evidence, and `*.before-refcorr*` predecessors.
- **Gate 1 (Token & Post-Parse Equivalence):** `harness/batch.php` `tokens` and `expand` outputs match `origin/main` with zero drift.
- **Gate 2 (Full Verifier Sweep):** All suites of `scripts/run_conformance.py` must pass with 0 failures.
- **Gate 3 (Corpus Render Differential):** Byte-identical `harness/batch.php render` output against `origin/main` with 0 `E_ALL` warnings across the corpus differential set (or intentional diffs backed by a `REFCORR` round).

## Licenses and external code

This is a mixed-license tree governed by per-file headers:

- Wikidot-derived code is licensed under the GNU Affero General Public License v3 (`LICENSE.txt`).
- The `Text_Wiki` library is licensed under the GNU Lesser General Public License v2.1 (`LICENSE-LGPL-2.1.txt`).
- New material in `harness/` is Copyright (c) 2026 Rokurolize and distributed under AGPLv3.

External library boundaries:

- `wikidot-root/lib/Text_Highlighter/` is the 2007-06-03 PEAR snapshot (upstream `0fab9c0`) and is treated as an external evidence-bearing boundary rather than reimplemented parser logic.
- `libtidy.so.58` is driven directly via FFI as the unconditional Stage 2 HTML purification oracle (matching live Wikidot's 5.4/5.8 observational equivalence class).
- The original Wikidot 1 release bundled PHPMailer 2.0.0 rc1 for mail transport only; wikitext email parsing and obfuscated rendering are handled independently by the `Text_Wiki` `Email` rule.

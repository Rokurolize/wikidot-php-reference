# wikidot-php-reference

A standalone, runnable PHP 8 reference implementation of Wikidot's wikitext parser, behavior-corrected rule by rule into an executable specification of live Wikidot saved-page rendering. It serves as the differential oracle for the Rust parser [ftml](https://github.com/Rokurolize/ftml) and its equivalence proofs, with frozen live captures and executable verifiers preserved in `conformance/`.

## Provenance

The codebase derives from the original Wikidot 1 open-source release (mirrored at [gabrys/wikidot](https://github.com/gabrys/wikidot)), principally its vendored `Text_Wiki` library. That archived upstream source provides the structural skeleton—an ordered pipeline of 68 active parse rules—while live Wikidot saved-page output is the sole behavioral authority. Every rule divergence discovered against live captures is corrected and pinned in `conformance/`. This project is not affiliated with Wikidot.

## Architecture

Rendering runs in two stages driven by `text-wiki/Text/Wiki.php`:

- **Stage 1 (Parse & Xhtml Render):** `Text_Wiki` applies 68 active parse rules in fixed order (`text-wiki/Text/Wiki/Parse/Default/`), allocating `\xFF`-delimited token placeholders and recording authored source spans, then renders tokens through `text-wiki/Text/Wiki/Render/Xhtml/`.
- **Stage 2 (Structural Repair):** When literal-`U+FFFD` recovery (`renderLiteralUfffdRecovery()`) or specific structural-repair triggers fire, `purifyRecoveredHtml()` invokes `libtidy.so.58` directly via PHP FFI using live Wikidot's measured binding configuration (`output-xhtml=true`, `indent=false`, `wrap=0`, `preserve-entities=yes`, two save passes, no `tidyCleanAndRepair`).

## Layout

- `text-wiki/`: Standalone `Text_Wiki` library modernized for PHP 8 and corrected through `snapshot-124` (`REFCORR100`), with parse rules under `Text/Wiki/Parse/Default/` and Xhtml renderers under `Text/Wiki/Render/Xhtml/`.
- `wikidot-root/`: Minimal reconstructed runtime root (`WDStringUtils.php`, parser configuration, a small `PEAR.php` shim, and the external `Text_Highlighter` 2007-06-03 PEAR snapshot at upstream `0fab9c0`).
- `harness/`: Offline CLI drivers with no database or web server required:
  - `transform.php`: Renders or tokenizes a single wikitext document from stdin.
  - `batch.php`: JSONL batch driver supporting `expand` (Include-only expansion), `render` (full Xhtml pipeline), and `tokens` (parse token table).
  - `probe-source.php`, `state-restricted.php`, `render-restricted.php`: Post-parse source inspection and rule-subset drivers.
  - `pages.php`, `ozone-stubs.php`, `wiki-config.php`: In-memory page universe, runtime stubs, and production-equivalent parser configuration.
- `conformance/` and `conformance-ufffd/`: Provenance-backed differential records from R2 through `snapshot-124` (`conformance/refcorrNN/`), containing frozen live captures, exact expectations, before/after renders, predecessor snapshots, correction notes, and executable Python verifiers.
- `AGENTS.md`: Maintainer guidelines, REFCORR workflow, 4-Tier Refactoring Viability Matrix, and merge-gate requirements.

## Runtime requirements

- **PHP 8.6** (CLI) with the `FFI` extension enabled.
- **`libtidy.so.58`** (libtidy 5.8.0) resolvable by PHP FFI. The stock `tidy` CLI is not an equivalent oracle because it performs an extra clean-and-repair pass and decodes numeric entities by default. If FFI or `libtidy.so.58` is unavailable, `purifyRecoveredHtml()` falls back to returning the unrepaired fragment.
- **Python 3** for running the conformance verifier suite.

## Running it

Run commands from the repository root:

```sh
# Render a single document through the full pipeline
printf '%s\n' 'Hello **bold** world.' | php harness/transform.php render

# Dump the parse-phase token array as JSON
printf '%s\n' 'Hello **bold** world.' | php harness/transform.php tokens

# Run the JSONL batch driver (modes: expand, render, tokens)
printf '%s\n' '{"id":"x","source":"Hello **bold** world."}' | php harness/batch.php render
```

## Conformance and validation

The tree contains **79+** executable conformance verifiers (`conformance/**/verify_*.py`) covering all 68 active rules and post-R2 correction rounds through `snapshot-124` (`REFCORR100`) and beyond. Discover and run the full verifier suite dynamically from the repository root:

```sh
rg --files conformance | rg '(^|/)verify_[^/]*\.py$' | sort
```

Structural refactors in `text-wiki/` and `harness/` are governed by the **4-Tier Refactoring Viability Matrix** in `AGENTS.md` and validated offline (zero live Wikidot calls) by the 4-stage automated refactoring gate (`php-ref-refactor-gate.py`):

- **Gate 0 (Preflight & Tier Guard):** PHP FFI + `libtidy.so.58` smoke test, invalid UTF-8 and reused-instance determinism checks, and protection of frozen `conformance/refcorr*/` evidence and `*.before-refcorr*` predecessors.
- **Gate 1 (Full Verifier Sweep):** All tree-enumerated conformance verifiers must pass with 0 failures.
- **Gate 2 (Offline Live Prover):** Differential verification against the frozen live-capture bank with 0 regressions.
- **Gate 3 (Corpus Render Differential):** Byte-identical `harness/batch.php render` output against `origin/main` with 0 `E_ALL` warnings across the corpus differential set.

## Licenses and external code

This is a mixed-license tree governed by per-file headers:

- Wikidot-derived code is licensed under the GNU Affero General Public License v3 (`LICENSE.txt`).
- The `Text_Wiki` library is licensed under the GNU Lesser General Public License v2.1 (`LICENSE-LGPL-2.1.txt`).
- New material in `harness/` is Copyright (c) 2026 Rokurolize and distributed under AGPLv3.

External library boundaries:

- `wikidot-root/lib/Text_Highlighter/` is the 2007-06-03 PEAR snapshot (upstream `0fab9c0`) and is treated as an external evidence-bearing boundary rather than reimplemented parser logic.
- `libtidy.so.58` is driven directly via FFI as the Stage 2 HTML purification oracle (matching live Wikidot's 5.4/5.8 observational equivalence class).
- The original Wikidot 1 release bundled PHPMailer 2.0.0 rc1 for mail transport only; wikitext email parsing and obfuscated rendering are handled independently by the `Text_Wiki` `Email` rule.

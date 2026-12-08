# Agent instructions

## Purpose and authority

This repository is a standalone, runnable PHP reference implementation of Wikidot's wikitext parser, corrected rule by rule into an executable specification of live Wikidot behavior. Live Wikidot saved-page behavior is the single source of truth; never treat the fossil Text_Wiki source as authority merely because it is old, internally consistent, or already implemented here. Saved-page evidence outranks PagePreview evidence, and a PagePreview-only reading is provisional rather than a compatibility pin. When behavior is uncertain, adjudicate from live bytes or frozen provenance-backed captures before changing code.

Work only in the fork that owns this checkout. The upstream `scpwiki` repositories are read-only reference material; do not open, push, or merge changes there.

## Layout

`text-wiki/` is the working Text_Wiki library, with parse rules under `text-wiki/Text/Wiki/Parse/Default/`, Xhtml render rules under `text-wiki/Text/Wiki/Render/Xhtml/`, and the pipeline frame in `text-wiki/Text/Wiki.php`. The frame owns rule order, token allocation and source-span tracking, literal-U+FFFD recovery, render-time structural repair triggers, and the FFI-backed libtidy purifier.

`wikidot-root/` is the minimal reconstructed runtime root: parser configuration, `WDStringUtils.php`, a small PEAR shim, and the external Text_Highlighter boundary. Treat Text_Highlighter as external evidence-bearing code, not as a convenient place to restate parser behavior.

`harness/` contains the offline command-line drivers. `transform.php` renders or tokenizes one stdin document, `batch.php` implements the JSONL batch protocol, `probe-source.php` exposes post-parse source and tokens, `state-restricted.php` and `render-restricted.php` run restricted rule subsets, `pages.php` and `ozone-stubs.php` provide the in-memory page/runtime universe, and `wiki-config.php` mirrors the production parser configuration. No database, web server, or live service is part of the harness.

`conformance/` is the evidence base. Family directories preserve the R2 differential records; `conformance/refcorrNN/` directories preserve post-R2 correction rounds with inputs, frozen captures, exact expectations, before/after renders, predecessor file copies, correction records, and verifiers. `conformance-ufffd/` carries the U+FFFD family record. Historical conformance files are provenance: amend their interpretation explicitly when superseded, but do not erase the evidence.

`docs/` contains the inventory/provenance documents. `README.md` is the reader-facing correction history and runtime summary. Keep corrections, evidence, and behavior claims traceable to these records and the owning conformance round.

## Runtime requirements

Full-fidelity rendering requires PHP 8 with CLI FFI available and libtidy 5.8.0 resolvable as `libtidy.so.58`; Python 3 is required for the verifier scripts. The purifier intentionally returns the unrepaired fragment if FFI or libtidy is unavailable or malformed, so a missing dependency can masquerade as a behavior diff. Before diagnosing a failure, verify the runtime with `php -v`, `php --ini`, a small `FFI::cdef` smoke test, and the host libtidy version. The stock tidy CLI is not the same oracle as the library binding because it performs a different repair pipeline.

No network access is required for the ordinary harness or verifier sweep. Some older verifier scripts import mission-local census canonicalization helpers from outside this repository; inspect their `sys.path` setup and provide those offline helper checkouts on the host before interpreting import failures as product failures. Many verifiers also inspect git tags and historical objects, so run them inside the real git checkout rather than a source export.

## Rendering commands

Run commands from the repository root and wrap one-off render probes in a timeout so a malformed-input loop cannot wedge the caller. Render one wikitext document through the full pipeline:

```sh
printf '%s\n' 'Hello **bold** world.' | timeout 5 php harness/transform.php render
```

Dump the parse token array for one document:

```sh
printf '%s\n' 'Hello **bold** world.' | timeout 5 php harness/transform.php tokens
```

Run one JSONL batch render:

```sh
printf '%s\n' '{"id":"x","source":"Hello **bold** world."}' | timeout 5 php harness/batch.php render
```

`batch.php` accepts one JSON object per input line with at least `id` and `source`, and optionally `tags`. Its modes are `expand` for the Include-only expansion view, `render` for the full Xhtml pipeline, and `tokens` for the full parse token table. Restricted render probes use the same JSONL protocol with a comma-separated rule list, for example `timeout 5 php harness/render-restricted.php Paragraph,Strong,Tighten`.

## Verifier sweep

Discover the verifier set dynamically rather than hard-coding a count:

```sh
rg --files conformance | rg '(^|/)verify_[^/]*\.py$' | sort
```

Run the full sweep from the repository root with a per-script timeout:

```sh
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

A correction is not validated by the focused verifier alone. Run the focused round verifier, every neighboring verifier whose pins or supersessions were touched, and the full tree-enumerated verifier sweep before opening or updating the pull request. Record exact commands, counts, runtime prerequisites, and failures in the correction record and pull-request validation section.

## Adding a REFCORR round

Use the newest completed round as the structural template; at snapshot-107 that is `conformance/refcorr84/`. Create `conformance/refcorrNN/` for the new round and keep it self-contained: `cases.jsonl` with exact source bytes, roles, and SHA-256 values; `captures.json` with frozen evidence provenance and hashes; `expected.json` with exact corrected fragments after only the documented harness padding is stripped; `before-render.jsonl` and `after-render.jsonl`; a byte-exact `<Rule>.php.before-refcorrNN` copy for every touched PHP file; `CORRECTION-REFCORRNN.md`; and an executable `verify_refcorrNN.py`.

Classify cases honestly. A `correction` is live-backed behavior being fixed, a `variation` is a mechanism movement pinned to constrain scope, and a `control` is a close nonregression boundary. Do not claim live agreement for harness-derived controls. Preserve exact bytes and hashes; do not normalize away the property being tested unless the correction record explicitly says that a canonical one-purify comparison is an additional, non-binding or binding metric.

Build the before-renderer in a temporary copy of the tree by restoring the preserved predecessor files there, never by reverting the working tree. The verifier should check exact source hashes, exact render bytes, capture provenance and hashes, live fragment or absence oracles where available, correction movement, mechanism variation movement, control byte identity, before/after replay records, role inventory, relevant token or post-parse mechanism pins, and the predecessor file's SHA-256 plus git-tag chain.

When a later round supersedes an older pin, update the older verifier and correction record honestly: keep the original evidence, mark the contradicted expectation as superseded, name the newer round and evidence, and preserve the older round's historical claim boundary. Never delete or rewrite provenance to make the tree look as if it had always been correct.

Make the narrowest parser or renderer change that reproduces the evidenced live behavior. Do not substitute modern web hardening or fossil-source aesthetics for compatibility; observable live behavior controls even when it looks broken, insecure, obsolete, or pathological. If reproducing it is impossible or crosses an explicit deployment boundary, document the evidence and the deliberate divergence instead of silently hardening the implementation.

## Refactoring guardrails and merge gate

Any structural cleanup, modularization, or performance refactor in `text-wiki/` or `harness/` must stay within the **4-Tier Refactoring Viability Matrix** and pass the **4-Stage Automated Merge Gate** (`php-ref-refactor-gate.py`) before merge.

### 4-Tier Refactoring Viability Matrix

| Tier | Classification | Permitted scope | Parity constraint |
| --- | --- | --- | --- |
| **Tier 1** | Pure equivalence | Dead-code removal, linear-time indexing, local cleanup, and doc/comment updates | Byte-identical output across `expand`, `tokens`, and `render` modes; zero token-ID or HTML drift |
| **Tier 2** | Additive quirk-parameterized primitives | Extracting shared scanners, attribute parsers, placeholder-shielding helpers, token traits, or preprocessor/URI utilities | Every rule-specific live quirk must be explicitly parameterized per caller; never normalize away rule-specific edge cases behind a uniform abstraction |
| **Tier 3** | Stage 1 / Stage 2 Tidy split | Isolating Stage 1 (parse, token emission, raw Xhtml render) from Stage 2 (FFI-backed `libtidy` 5.8.0 structural repair via `purifyRecoveredHtml()`) | Preserve exact Stage 1 bytes, exact Stage 2 trigger predicates, and live's measured FFI tidy pipeline (`indent=false`, `output-xhtml=true`, `wrap=0`, `preserve-entities=yes`, two save passes, no `tidyCleanAndRepair`) |
| **Tier 4** | Do-Not-Over-Clean parity-invariant zones | Load-bearing parity mechanisms marked `// PARITY-INVARIANT:` in `text-wiki/Text/Wiki.php` (`$rules` application order, `renumberModuleFamilyBeforeRaw()`, `renderLiteralUfffdRecovery()`) | Off-limits to cleanup refactors; do not reorder rules, remove token renumbering/compaction, or simplify U+FFFD delimiter-collision / token-index-leak recovery. Any behavioral change requires live-backed evidence and a dedicated `REFCORR` round |

### 4-Stage Automated Merge Gate (`php-ref-refactor-gate.py`)

- **Gate 0 — Scope, Syntax, and Tier Guard**: Lint modified PHP files (`php -l`), confirm PHP CLI FFI + `libtidy.so.58` prerequisites, and verify no unauthorized executable edits inside Tier 4 `// PARITY-INVARIANT:` zones.
- **Gate 1 — Token and Post-Parse Equivalence**: Compare `harness/batch.php` `tokens` and `expand` outputs (and `probe-source.php` / `state-restricted.php` where relevant) against `origin/main` to verify zero drift in token allocation order, options, or residual source.
- **Gate 2 — Full Conformance Verifier Sweep**: Run the full tree-enumerated conformance verifier suite via `run_verifier_sweep.py` (`conformance/**/verify_*.py`); all verifiers must pass with 0 failures.
- **Gate 3 — Corpus Render Differential**: Diff `harness/batch.php render` HTML output against `origin/main` across the corpus differential set; pure refactors (Tiers 1–3) require 0 byte diffs, and any intentional movement must be backed by a `REFCORR` round.

## Pull requests and snapshots

Develop on a focused branch from current `origin/main`. Commit with a concise subject in the existing style and a body written as single flowing unwrapped lines. Push to this repository's `origin` fork, open the pull request explicitly against that fork's `main`, and include `## Summary`, `## Validation`, and `#### Test plan` sections. State whether live access was used; most correction rounds should use already frozen evidence and spend no live access at all.

Self-merge is the sanctioned publication shape for this fork when the operative mission authorizes it. After the merge reaches `main`, create an annotated signed `snapshot-NNN` tag on the merge commit and push that tag. The tag message should name the snapshot, REFCORR round, branch or mission, findings, and PR number in the style of the existing snapshot tags. Verify the tag object and the remote tag before reporting completion, leave the checkout clean on `main`, and report the PR URL, merge commit, tag, focused validation, and full sweep result.

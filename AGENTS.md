# Agent instructions

## Purpose and authority

This repository is a standalone, runnable PHP reference implementation of Wikidot's wikitext parser (71 active parse rules), aligned rule by rule with live Wikidot behavior. Live Wikidot saved-page output is the source of truth rather than the original Text_Wiki source, even when live behavior looks broken, obsolete, or insecure. PagePreview output is provisional because routes like `[[iftags]]` can differ from saved pages; pin changes against saved-page bytes or frozen provenance-backed captures.

Work only in this fork (`Rokurolize/wikidot-php-reference`). Upstream `scpwiki` repositories are read-only reference material.

## Layout

- `text-wiki/` — Working Text_Wiki library: parse rules (`Text/Wiki/Parse/Default/`), Xhtml render rules (`Text/Wiki/Render/Xhtml/`), modular internal helpers (`Text/Wiki/Internal/`, including `Stage2Purifier.php` which owns unconditional Stage 2 `libtidy.so.58` purification and anchor redistribution), and the pipeline frame (`Text/Wiki.php`, owning the 71-rule order, token allocation, module-family renumbering, and literal U+FFFD recovery).
- `wikidot-root/` — Minimal runtime root (`conf/wikiparser/`, `lib/WDStringUtils.php`, `lib/PEAR.php` shim, and the external `lib/Text_Highlighter/` boundary). Keep parser logic out of `Text_Highlighter`.
- `harness/` — Offline CLI drivers (`transform.php`, `batch.php`, `probe-source.php`, `state-restricted.php`, `render-restricted.php`, `prefix-source.php`, `rule-bisect.php`, `batch-census.php`, `statics-probe.php`, `pages.php`, `ozone-stubs.php`, `wiki-config.php`). No database, web server, or network access is needed.
- `conformance/` and `conformance-ufffd/` — Provenance-backed differential records (`refcorrNN/` rounds through `refcorr117`, `stage2_purify.py` for purifying frozen pre-Stage-2 archive pins, and the U+FFFD family). Historical evidence is append-only: when a later round supersedes an older pin, mark the old expectation superseded and name the new round rather than erasing prior evidence.

## Runtime and rendering commands

Full-fidelity rendering requires PHP 8 with CLI FFI enabled and `libtidy.so.58` (libtidy 5.8.0), plus Python 3 for verifiers. Because Stage 2 `libtidy.so.58` purification runs unconditionally on every render, missing FFI or `libtidy.so.58` causes `Text_Wiki_Internal_Stage2Purifier::purifyRecoveredHtml()` to return the unrepaired Stage 1 HTML fragment, which will fail post-Tidy verifiers and masquerade as a parser diff—confirm FFI and `libtidy.so.58` are active before diagnosing render mismatches. The stock `tidy` CLI uses a different repair pipeline and is not an equivalent oracle. Run verifiers inside the real git checkout because many inspect git tags and history.

Run harness probes from the repo root with a short timeout (e.g. `timeout 5`) so a malformed-input loop cannot wedge the session:

```sh
printf '%s\n' 'Hello **bold** world.' | timeout 5 php harness/transform.php render
printf '%s\n' 'Hello **bold** world.' | timeout 5 php harness/transform.php tokens
printf '%s\n' '{"id":"x","source":"Hello **bold** world."}' | timeout 5 php harness/batch.php render
```

`batch.php` reads JSONL objects (`id`, `source`, optional `tags`) and supports `expand` (Include-only), `render` (full Stage 1 + Stage 2 Tidy Xhtml), `render-raw` (Stage 1 raw Xhtml before Stage 2 Tidy), and `tokens` (parse token table). Restricted probes use the same protocol with a comma-separated rule list (e.g. `timeout 5 php harness/render-restricted.php Paragraph,Strong,Tighten`).

## Adding a REFCORR round

Model new rounds on the newest completed `conformance/refcorrNN/` directory. Keep each round self-contained (`cases.jsonl`, `captures.json`, `expected.json`, `before-render.jsonl`, `after-render.jsonl`, byte-exact `<Rule>.php.before-refcorrNN` copies for touched PHP files, `CORRECTION-REFCORRNN.md`, and an executable `verify_refcorrNN.py`).

Classify cases accurately: `correction` for live-backed fixes, `variation` for mechanism movements that bound scope, and `control` for nonregression boundaries (do not claim live agreement for harness-derived controls). Build the before-renderer by restoring predecessor copies in a temporary directory rather than reverting the working tree. Make the narrowest parser or renderer change that reproduces live behavior; if a deployment boundary prevents reproducing a live quirk, document the evidence and deliberate divergence explicitly.

## Refactoring guardrails and merge gate

Structural cleanup, modularization, or performance work in `text-wiki/` or `harness/` stays within the viability matrix below and passes the automated merge gate (`php-ref-refactor-gate.py` in `orchestrator/tools/`) before merge.

| Tier | Classification | Permitted scope | Parity constraint |
| --- | --- | --- | --- |
| **Tier 1** | Pure equivalence | Dead-code removal, linear-time indexing, local cleanup, docs/comments | Byte-identical `expand`, `tokens`, and `render` output; zero token-ID or HTML drift |
| **Tier 2** | Quirk-parameterized primitives | Shared scanners, attribute parsers, placeholder-shielding, token/URI helpers | Parameterize every rule-specific live quirk per caller; do not normalize away edge cases |
| **Tier 3** | Stage 1 / Stage 2 Tidy split | Isolating parse/raw-render (Stage 1) from unconditional FFI `libtidy.so.58` repair (Stage 2 in `Text/Wiki/Internal/Stage2Purifier.php`) | Preserve exact Stage 1 bytes (`render-raw`), unconditional Stage 2 execution (`uncond_prewrap_only`), anchor redistribution, `<iframe>` `playsinline=""` shim, `U+E001` empty pre-wrap span sentinel, and FFI tidy config (`indent=0`, `output-xhtml=1`, `wrap=0`, `preserve-entities=1`, `show-warnings=0`, `show-errors=0`, two save passes, no `tidyCleanAndRepair`) |
| **Tier 4** | Parity-invariant zones | Code marked `// PARITY-INVARIANT:` in `text-wiki/Text/Wiki.php` (`$rules` order, `renumberModuleFamilyBeforeRaw()`, `renderLiteralUfffdRecovery()`) | Off-limits to cleanup refactors; behavioral changes require live-backed evidence and a dedicated `REFCORR` round |

**Automated merge gate (`php-ref-refactor-gate.py`) and completion criteria:**

- **Gate 0 (Syntax and tier guard):** `php -l` passes on modified files, FFI + `libtidy.so.58` are active, and no unauthorized executable edits touch Tier 4 `// PARITY-INVARIANT:` zones.
- **Gate 1 (Token and post-parse equivalence):** `harness/batch.php` `tokens`/`expand` outputs match `origin/main` with zero drift.
- **Gate 2 (Full verifier sweep):** All `conformance/**/verify_*.py` scripts (98 currently; discovered dynamically via `rg --files conformance | rg '(^|/)verify_[^/]*\.py$' | sort`) pass with 0 failures.
- **Gate 3 (Corpus render differential):** `harness/batch.php render` matches `origin/main` with 0 byte diffs for Tiers 1–3; any intentional diff is backed by a `REFCORR` round.

## Pull requests and snapshots

Develop on a focused branch from `origin/main` with single-line unwrapped prose in commit bodies and Markdown. Open PRs against `Rokurolize/wikidot-php-reference` (`main`) with `## Summary`, `## Validation` (exact commands, pass counts, and whether live access was used), and `#### Test plan` sections.

When a mission authorizes self-merge, merge to `main`, create an annotated signed `snapshot-NNN` tag on the merge commit naming the snapshot, REFCORR round, mission/findings, and PR number, push the tag, and leave the checkout clean on `main`.

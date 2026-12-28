# Agent instructions

## Purpose and authority

This repository is a standalone, runnable PHP reference implementation of Wikidot's wikitext parser, aligned rule by rule with live Wikidot behavior. Live Wikidot saved-page output is the source of truth rather than the original `Text_Wiki` source, even when live behavior looks broken, obsolete, or insecure. PagePreview output is provisional because routes like `[[iftags]]` can differ from saved pages; pin changes against saved-page bytes or frozen provenance-backed captures.

Work only in this fork (`Rokurolize/wikidot-php-reference`). Upstream `scpwiki` repositories are read-only reference material.

## Layout

- `text-wiki/` — Working `Text_Wiki` library: parse rules (`Text/Wiki/Parse/Default/`), Xhtml render rules (`Text/Wiki/Render/Xhtml/`), modular internal helpers (`Text/Wiki/Internal/`, including `Stage2Purifier.php` which owns unconditional Stage 2 `libtidy.so.58` purification), and the pipeline frame (`Text/Wiki.php`, owning the fixed parse-rule order, token allocation, and delimiter pairing at render time).
- `wikidot-root/` — Minimal runtime root (`conf/wikiparser/`, `lib/WDStringUtils.php`, `lib/PEAR.php` shim, and the external `lib/Text_Highlighter/` boundary). Keep parser logic out of `Text_Highlighter`.
- `harness/` — Offline CLI drivers (`transform.php`, `batch.php`, `probe-source.php`, `state-restricted.php`, `render-restricted.php`, `prefix-source.php`, `rule-bisect.php`, `batch-census.php`, `statics-probe.php`, `pages.php`, `ozone-stubs.php`, `module-runtime.php`, `wiki-config.php`) and the live fixtures they read: `live-users.json` (accounts seen in captures; any other name is an unknown user), `live-pages/<site>/` (sources of included pages; a page that is not there renders as missing) and `live-modules/<page>.json` (module output recorded per page). No database, web server, or network access is needed.
- `scripts/` — Automation and verification runners: `run_conformance.py` (parallel offline conformance runner), `conformance_rounds.py` (what a round's data must satisfy), `conformance_index.py` (find rounds by construct or by changed source file), `render_diff.py` (differential of this tree against a base revision over the whole corpus), `live_sandbox_harness.py` (source SHA-256 deduplication, local batch runner, paced live sandbox capture, and `refcorrNNN` scaffolding), and `test_fleet_tools.py` (offline unit tests for the scripts).
- `docs/runtime-differences.md` — PHP, PCRE and Tidy differences from live Wikidot and the rounds that pin each compensation. Read it before changing escaping, `trim()` calls, paired-tag scanning or `Stage2Purifier.php`, and update it with them.
- `skills/` — Task-specific procedures an agent loads only when doing that task: `live-capture/SKILL.md` (how to obtain each provenance field when capturing a live Wikidot page).
- `conformance/` and `conformance-ufffd/` — Provenance-backed differential records (`refcorrNNN/` rounds, `superseded_overrides.json` for declarative overrides of superseded historical pins, `predecessors.json` for the parser revision before each older correction, `replay_predecessor.py` for the older verifiers that replay one themselves, `stage2_purify.py` for purifying frozen pre-Stage-2 archive pins, and the U+FFFD family). Historical evidence is append-only: never erase or rewrite historical `expected.json`, `captures.json`, or `after-render.jsonl` files.

## Runtime and frequent commands

Full-fidelity rendering requires PHP 8 with CLI FFI enabled and `libtidy.so.58` (libtidy 5.8.0), plus Python 3 for verifiers. Because Stage 2 `libtidy.so.58` purification runs unconditionally on every render, missing FFI or `libtidy.so.58` causes `Text_Wiki_Internal_Stage2Purifier::purifyStage2()` to return the unrepaired Stage 1 HTML fragment, which will fail post-Tidy verifiers and masquerade as a parser diff—confirm FFI and `libtidy.so.58` are active before diagnosing render mismatches. The stock `tidy` CLI uses a different repair pipeline and is not an equivalent oracle. Run verifiers inside the real git checkout because many inspect git tags and history.

Run commands from the repository root. Wrap ad-hoc harness probes with a short timeout (e.g. `timeout 5`) so a malformed-input loop cannot wedge the session:

```sh
# Single-document render and parse tokens
printf '%s\n' 'Hello **bold** world.' | timeout 5 php harness/transform.php render
printf '%s\n' 'Hello **bold** world.' | timeout 5 php harness/transform.php tokens

# JSONL batch oracle (modes: expand, render, render-raw, tokens)
printf '%s\n' '{"id":"x","source":"Hello **bold** world."}' | timeout 5 php harness/batch.php render

# Syntax-check modified PHP files
php -l text-wiki/Text/Wiki.php

# Run the full offline conformance suite in parallel (enforces OFFLINE_LOCK=1)
python3 scripts/run_conformance.py

# Run a targeted subset of verifiers or inspect slowest suites
python3 scripts/run_conformance.py --filter refcorrNNN
python3 scripts/run_conformance.py --jobs 16 --slowest 15

# Find earlier rounds about a construct, or about a source file, before changing it
python3 scripts/conformance_index.py table blockquote
python3 scripts/conformance_index.py --file Anchor.php

# Replay older rounds with the parser from before their correction (history, not part of the gate)
python3 scripts/run_conformance.py --replay

# Compare all four batch modes with origin/main over every conformance source (Gates 1 and 3)
python3 scripts/render_diff.py
python3 scripts/render_diff.py --corpus pages.jsonl --sample 2000 --mode render

# Run offline unit tests for scripts/
python3 -m unittest scripts/test_fleet_tools.py
```

`harness/batch.php` reads JSONL objects (`id`, `source`, optional `tags` array, optional `page` unix name, also accepted as `slug`, optional `private_sites` array with sites that `[[include]]` finds private) and supports `expand` (Include-only), `render` (full Stage 1 + Stage 2 Tidy Xhtml), `render-raw` (Stage 1 raw Xhtml before Stage 2 Tidy), and `tokens` (parse token table). A render that should match a saved page must name the page, because local file and image URLs contain it (`php harness/transform.php render <page>` for a single document). Naming the page also serves modules (`harness/module-runtime.php`): modules that print site state, such as ListPages or RecentPosts, replay the page's recording, and one without a recording keeps its `þmodule ...þ` marker. Record a new capture with `python3 scripts/record_live_modules.py CAPTURES.json CASE_ID`. Restricted probes use the same protocol with a comma-separated rule list (e.g. `timeout 5 php harness/render-restricted.php Paragraph,Strong,Tighten`).

Always prefer `python3 scripts/run_conformance.py` over manual shell loops: it renders data-only rounds in a few shared PHP processes, runs every `verify_*.py` beside them in parallel, and sets `OFFLINE_LOCK=1` and `WIKIDOT_LIVE_DISABLED=1`.

## Adding a REFCORR round

A round is data. Model it on the newest completed `conformance/refcorrNNN/` directory, or write its files with `scripts/live_sandbox_harness.py scaffold` (which also indexes existing `conformance/` source SHA-256 hashes to avoid duplicate cases and hard-blocks live network calls whenever `OFFLINE_LOCK=1`, `WIKIDOT_LIVE_DISABLED=1`, or `--local-only` is set). Keep each round self-contained:

- `cases.jsonl`, `captures.json`, `expected.json` and `CORRECTION-REFCORRNNN.md`; `refcorr387` is the smallest example. `scripts/run_conformance.py` finds the directory and checks it: `source_sha256`, capture provenance (`slug`, `page_id`, `revision_id`, `timestamp`, `saved_source_matches`), and render agreement with both `expected.json` and the live HTML. A case without a capture sets `"live": false`.
- Do not add a `verify_refcorrNNN.py`. A directory that has one is run through that script only, which is reserved for older rounds with checks of another kind.
- Wikidot's `savePage` trims trailing whitespace and newlines on save, so probe sources ending in trailing `\n` or spaces will fail `saved_source_matches` on ViewSource read-back; avoid trailing whitespace in probe sources unless specifically testing save normalization. The parser itself keeps such whitespace, as live does inside a page: where a capture records `saved_source`, the round is rendered from that text.
- Do not store copies of the parser from before the correction or renders made with it; git holds them.

Classify cases accurately: `correction` for live-backed fixes, `variation` for mechanism movements that bound scope, and `control` for nonregression boundaries (do not claim live agreement for harness-derived controls). Make the narrowest parser or renderer change that reproduces live behavior; if a deployment boundary prevents reproducing a live quirk, document the evidence and deliberate divergence explicitly. Such a case has role `divergence` and a `"diverges": "<reason>"` field in `cases.jsonl`; the checker then requires a capture and a render that differs from it (`refcorr414`). A page that is rightly empty on live needs `"empty_page": true` in its capture (`refcorr425`).

### Superseding older conformance pins

When a new live-backed round supersedes an expectation in an older `refcorrNNN/` suite (for example, an earlier synthetic control or cross-contaminated capture):

- Leave the older suite's `expected.json`, `captures.json`, and `after-render.jsonl` untouched as historical provenance.
- Add a declarative entry to `conformance/superseded_overrides.json` keyed by suite name (`refcorrNNN`) and `case_id`, with `expected_html`, `superseded_by`, and `reason`.
- Data-only rounds read that file by themselves. An older `verify_refcorrNNN.py` must load it rather than repeat the override inline.

## Refactoring guardrails and merge gate

Structural cleanup, modularization, or performance work in `text-wiki/` or `harness/` stays within the viability matrix below. When running under the external orchestrator, validate with `php-ref-refactor-gate.py` (in the external `orchestrator/tools/` directory) before merge; standalone work in this repository must satisfy the same gates locally.

| Tier | Classification | Permitted scope | Parity constraint |
| --- | --- | --- | --- |
| **Tier 1** | Pure equivalence | Dead-code removal, linear-time indexing, local cleanup, docs/comments | Byte-identical `expand`, `tokens`, and `render` output; zero token-ID or HTML drift |
| **Tier 2** | Quirk-parameterized primitives | The shared scanner, tag attributes, page names | Parameterize every rule-specific live quirk per caller; do not normalize away edge cases |
| **Tier 3** | Stage 1 / Stage 2 Tidy split | Isolating parse/raw-render (Stage 1) from unconditional FFI `libtidy.so.58` repair (Stage 2 in `Text/Wiki/Internal/Stage2Purifier.php`) | Preserve exact Stage 1 bytes (`render-raw`), unconditional Stage 2 execution (`purifyStage2()`), the `<iframe>` boolean attributes that live's older Tidy does not know (`muted=""`, `open=""`, `playsinline=""`), and FFI tidy config (`indent=0`, `output-xhtml=1`, `wrap=0`, `preserve-entities=1`, `show-warnings=0`, `show-errors=0`, no `tidyCleanAndRepair`) |
| **Tier 4** | Parity-invariant zones | Code marked `// PARITY-INVARIANT:` in `text-wiki/Text/Wiki.php` (`$rules` order, delimiter pairing in `renderStage1()`) | Off-limits to cleanup refactors; behavioral changes require live-backed evidence and a dedicated `REFCORR` round |

**Merge gate completion criteria:**

- **Gate 0 (Syntax and tier guard):** `php -l` passes on modified files, FFI + `libtidy.so.58` are active, and no unauthorized executable edits touch Tier 4 `// PARITY-INVARIANT:` zones.
- **Gate 1 (Token and post-parse equivalence):** `harness/batch.php` `tokens`/`expand` outputs match `origin/main` with zero drift (`python3 scripts/render_diff.py`).
- **Gate 2 (Full verifier sweep):** `python3 scripts/run_conformance.py` (all data-only rounds and `conformance/**/verify_*.py` suites) and `python3 -m unittest scripts/test_fleet_tools.py` pass with 0 failures.
- **Gate 3 (Corpus render differential):** `harness/batch.php render` matches `origin/main` with 0 byte diffs for Tiers 1–3 (`python3 scripts/render_diff.py`); any intentional diff is backed by a `REFCORR` round.

## Pull requests and snapshots

Develop on a focused branch from `origin/main` with single-line unwrapped prose in commit bodies and Markdown. The only GitHub Actions workflow is the informational Codecov coverage upload (`.github/workflows/coverage.yml`), which is not a merge gate, so run local verification before pushing. Open PRs against `Rokurolize/wikidot-php-reference` (`main`) with `## Summary`, `## Validation` (exact commands, pass counts, and whether live access was used), and `#### Test plan` sections.

When a mission authorizes self-merge, merge to `main`, create an annotated signed `snapshot-NNN` tag on the merge commit naming the snapshot, REFCORR round, mission/findings, and PR number, push the tag, and leave the checkout clean on `main`.

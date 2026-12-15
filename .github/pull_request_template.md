## Summary

<!-- Briefly describe the fix, refactor tier (Tier 1-4), or REFCORR round. Write each prose paragraph as one unwrapped line. -->

- <change, tier, and rationale>

## Evidence & Conformance

<!-- Note REFCORR round (`conformance/refcorrNNN/`), any `conformance/superseded_overrides.json` entries (historical pins stay append-only), and whether live Wikidot access was used (offline-only vs. saved-page captures with `saved_source_matches`). -->

- Live access: none (offline-only) / yes (cite sandbox waves and `saved_source_matches`)

## Validation

<!-- No GitHub Actions CI is configured; record exact local commands, pass counts, and gate outcomes. -->

- `php -l <modified PHP files>` (FFI + `libtidy.so.58` active)
- `python3 scripts/run_conformance.py`
- `python3 -m unittest scripts/test_fleet_tools.py`
- `OFFLINE_LOCK=1 WIKIDOT_LIVE_DISABLED=1 python3 /home/roku/src/Rokurolize/orchestrator/tools/php-ref-refactor-gate.py --repo "$PWD" --base-ref origin/main --tier <1-3> --corpus-limit 0 --workers 16 --json`

#### Test plan

- [ ] Verify targeted regression/REFCORR cases and Stage 1/Stage 2 parity.
- [ ] Confirm full offline conformance sweep and unit tests pass with 0 failures.

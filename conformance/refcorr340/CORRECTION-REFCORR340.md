# REFCORR340 — Consecutive [[table...]] opener demotion for attributed inner openers

Live-captured correction case `refcorr340-01` is pinned to the supplied live capture in `/tmp/oc_freeze_rc340_capture.json` (slug `oc-intent-20261214-05`, `https://sandbox-for-codex.wikidot.com`): source `[[table]][[table class="t"]][[row]][[cell]]x[[/cell]][[/row]][[/table]][[/table]]` renders live as `<p>[[table]]</p>` followed by `<table class="t">…</table>` followed by `<p>[[/table]]</p>`. Other cases are harness-derived non-regression controls/variations with no live claim.

## Issue Fixed

1. **Live correction (`refcorr340-01`)**: `Tableadv::process()` and `TableadvHelper::scanBlock()` only demoted consecutive openers when the inner opener was plain `[[table]]`, so a plain first opener followed by an attributed inner opener stayed entirely literal. The demotion invariant is generalized to attributed inner openers: a plain first opener demotes before a plain or attributed next opener (horizontal space or at most one LF for plain, no seam or at most one LF for attributed), and an attributed first opener demotes only before an attributed next opener on an adjacent/LF seam. Once triggered, the existing run loop consumes all consecutive plain or attributed openers, demoting all but the last to literal text and letting the last opener open the table with its own attributes. The same invariant is mirrored in `TableadvHelper::scanBlock()` (`$om[1]` plain check for plain inner, attributed-inner check for any outer) so the linear scanner and the direct regex path agree.

## Boundaries Preserved (controls)

- `refcorr340-02`: plain duplicate `[[table]][[table]]` still demotes the first opener (REFCORR85/97/118).
- `refcorr340-03`: `[[table class="a"]][[table class="b"]]` demotes the first opener; the second opens with `class="b"`.
- `refcorr340-04`: newline-separated plain → attributed (`[[table]]\n[[table class="t"]]…`) demotes the first opener.
- `refcorr340-05`: spaced attributed inner `[[table]] [[table class="i"]]…` remains literal, preserving the REFCORR118 boundary pin.
- `refcorr340-06`: attributed outer → plain inner remains literal, preserving the REFCORR85 control.
- `refcorr340-07`: attributed outer → plain inner openers on LF seams still opens on the outer `[[table class="x"]]` and swallows the plain inner openers, preserving the live REFCORR202 triple control.
- `refcorr340-08`: adjacent triple plain → attributed → attributed demotes the first two openers in one paragraph; the last opens with `class="b"`.
- `refcorr340-09`: two-newline seam remains literal (at most one LF).
- `refcorr340-10`: a single attributed table is unchanged.
- `refcorr340-11`: adjacent attributed outer → plain inner `[[table class="a"]][[table]]…` remains literal, preserving the REFCORR85 attributed-outer/plain-inner boundary.
- `refcorr340-12`: spaced attributed outer → attributed inner `[[table class="a"]] [[table class="b"]]…` remains literal (attributed seams demote only adjacent or at most one LF, never horizontal space alone).
- `refcorr340-13`: LF-separated attributed outer → attributed inner `[[table class="a"]]\n[[table class="b"]]…` demotes the first opener; the second opens with `class="b"`.
- `refcorr340-14`: two-newline plain → attributed seam `[[table]]\n\n[[table class="t"]]…` remains literal (at most one LF).
- `refcorr340-15`: spaced plain duplicate `[[table]] [[table]]…` demotes the first opener (REFCORR85/97 horizontal-seam boundary).

## Verification

- **Before fix**: `refcorr340-01` rendered literal `<p>[[table]][[table class=&quot;t&quot;]]…</p>`; **after fix**: `10/10 PASS, 0/10 FAIL` in `verify_refcorr340.py`, matching the supplied live HTML for `refcorr340-01` byte-exactly (after the verifier's normalization).
- Full validation: `php -l` on both modified PHP files, `python3 scripts/run_conformance.py --jobs 8`, and `python3 -m unittest scripts/test_fleet_tools.py` (see commit message for counts).

## Dedup refactor addendum (no behavior change)

The consecutive-opener seam duplicated in `Tableadv::process()` and `TableadvHelper::scanBlock()` by REFCORR340 is now the single shared `TableadvHelper::isConsecutiveOpenerSeam($head, $body)` helper backed by the `PLAIN_OPENER_SEAM_RE` / `ATTR_OPENER_SEAM_RE` constants, so the direct regex path and the linear scanner cannot drift; the `method_exists` fallback in `Tableadv::process()` mirrors those regexes only for frozen before-render replays that pair the current `Tableadv.php` with a pre-REFCORR340 `TableadvHelper` snapshot (REFCORR123/129/205). Cases `refcorr340-11`–`refcorr340-15` above are harness-derived controls (no live claim) whose expected renders were generated from the pre-refactor tree at `f6f6bf9` and verified byte-identical after the refactor, completing the outer plain/attributed × inner plain/attributed × adjacent/spaced/LF seam matrix.


Note: Synthetic unmeasured case(s) refcorr340-03, refcorr340-13 reconciled/superseded by live-verified REFCORR346.

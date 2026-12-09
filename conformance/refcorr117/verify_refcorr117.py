#!/usr/bin/env python3
"""Verify REFCORR117: Delimiter (U+FFFD / 0xFF) and Social live-backed captures.

Offline verifier (zero live HTTP calls): validates captures.json provenance and
checks all 8 REFCORR117 probes against harness/batch.php render.
"""
import json
import subprocess
import sys
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]

EXPECTED_PHP = {
    "ar5-delim-plain": "<p>before after</p>",
    "ar5-delim-raw-shield": '<p><span style="white-space: pre-wrap;">raw&#32;\ufffd&#32;text</span></p>',
    "ar5-delim-double": "<p>alpha <strong>bold</strong> beta</p>",
    "ar5-delim-neg-latin1": "<p>before \u00ff after</p>",
    "ar5-social-bare": "<p>\u00femodule &quot;wiki/social/SocialBookmarksModule&quot;\u00fe</p>",
    "ar5-social-sites": "<p>\u00femodule &quot;wiki/social/SocialBookmarksModule&quot; sites%3D%22facebook%2Creddit%22 \u00fe</p>",
    "ar5-social-upper-space": "<p>\u00femodule &quot;wiki/social/SocialBookmarksModule&quot; sites%3D%22digg%2C+del.icio.us%22 \u00fe</p>",
    "ar5-social-neg-colon": "<p>[[social:facebook]]</p>",
}

EXACT_LIVE_IDS = {
    "ar5-delim-plain",
    "ar5-delim-raw-shield",
    "ar5-delim-double",
    "ar5-delim-neg-latin1",
    "ar5-social-neg-colon",
}


def main() -> int:
    captures_path = HERE / "captures.json"
    data = json.loads(captures_path.read_text(encoding="utf-8"))
    prov = data.get("provenance", {})
    assert prov.get("round") == "REFCORR117", f"unexpected round: {prov.get('round')}"
    assert prov.get("saved_source_matches") is True, "saved_source_matches must be True"

    cases = data.get("cases", {})
    assert set(cases.keys()) == set(EXPECTED_PHP.keys()), (
        f"case key mismatch: {sorted(cases.keys())} vs {sorted(EXPECTED_PHP.keys())}"
    )

    payload = "".join(
        json.dumps({"id": cid, "source": cases[cid]["source"]}, ensure_ascii=False) + "\n"
        for cid in sorted(cases.keys())
    )
    proc = subprocess.run(
        ["php", str(ROOT / "harness" / "batch.php"), "render"],
        input=payload,
        text=True,
        capture_output=True,
        cwd=ROOT,
        timeout=30,
        check=True,
    )
    actual = {}
    for line in proc.stdout.splitlines():
        if line.strip():
            row = json.loads(line)
            actual[row["id"]] = row.get("output", "").strip()

    failures = []
    for cid, exp in EXPECTED_PHP.items():
        got = actual.get(cid)
        if got != exp:
            failures.append(f"{cid}: php output mismatch\n  expected: {exp!r}\n  actual:   {got!r}")
        if cid in EXACT_LIVE_IDS:
            live_html = cases[cid]["live_html"].strip()
            if got != live_html:
                failures.append(f"{cid}: live_html mismatch\n  live: {live_html!r}\n  php:  {got!r}")
        else:
            live_html = cases[cid]["live_html"]
            if '<span id="social' not in live_html:
                failures.append(f"{cid}: expected live SocialBookmarksModule span, got {live_html[:120]!r}")

    if failures:
        for msg in failures:
            print("FAIL:", msg, file=sys.stderr)
        return 1

    print(f"PASS: REFCORR117 verified {len(EXPECTED_PHP)}/8 cases (5/5 exact live==PHP, 3/3 Social module placeholders).")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())

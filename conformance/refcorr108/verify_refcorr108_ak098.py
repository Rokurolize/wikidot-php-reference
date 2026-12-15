#!/usr/bin/env python3
"""Verify REFCORR108 ak-098 (``> [[ol]]\\n[[/ol]]``) slim-parser regression.

Offline verifier (zero live HTTP calls): renders the ak-098 source and its
prover wrapped_eval form (inside ``[[div class="case-test"]]``) through
``harness/batch.php render`` and pins the snapshot-129 output. The slim
ExplicitListParser (snapshot-130) emitted a leading ``<br />`` before the
list (bare) / inside the case div (wrapped); live ak-098 html is empty and
the wrapped_eval recovery requires an empty case div.

Controls pin current snapshot-130 output for neighbouring blockquote/list
shapes so the ak-098 fix cannot silently move them.
"""
import json
import subprocess
import sys
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]

CASES = {
    # ak-098 bare: no leading <br /> before <ul>.
    "ak098-bare": "> [[ol]]\n[[/ol]]",
    # ak-098 wrapped (prover wrapped_eval context): empty case div.
    "ak098-wrapped": '[[div class="case-test"]]\n> [[ol]]\n[[/ol]]\n[[/div]]',
    # Controls (current behaviour, must not move).
    "ctrl-bq-ol-x": "> [[ol]]x[[/ol]]",
    "ctrl-bq-ul-li": "> [[ul]][[li]]x[[/li]][[/ul]]",
    "ctrl-ul-li": "[[ul]][[li]]x[[/li]][[/ul]]",
    "ctrl-bq-empty-ol-blank": "> [[ol]]\n\n[[/ol]]",
}

EXPECTED = {
    "ak098-bare": '<ul>\n<li style="list-style: none"><br />',
    "ak098-wrapped": '<div class="case-test"></div>',
    "ctrl-bq-ol-x": '<blockquote>\n<ol>\n<li style="list-style: none">x</li>\n</ol>\n<br /></blockquote>',
    "ctrl-bq-ul-li": '<blockquote>\n<ul>\n<li>x</li>\n</ul>\n<br /></blockquote>',
    "ctrl-ul-li": '<ul>\n<li>x</li>\n</ul>\n<br />',
    "ctrl-bq-empty-ol-blank": '<ul>\n<li style="list-style: none"><br />',
}


def main() -> int:
    pins = json.loads((ROOT / "conformance/superseded_overrides.json").read_text(encoding="utf-8"))
    overrides = {cid: row["expected_html"] for cid, row in pins["refcorr108"].items()}
    saved = json.loads((HERE / "captures.json").read_text(encoding="utf-8"))["cases"]
    cases = {**CASES, **{cid: saved[cid]["source"] for cid in overrides}}
    expected = {**EXPECTED, **overrides}
    payload = "".join(
        json.dumps({"id": cid, "source": src}, ensure_ascii=False) + "\n"
        for cid, src in cases.items()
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
    for cid, exp in expected.items():
        got = actual.get(cid)
        if got != exp:
            failures.append(f"{cid}: output mismatch\n  expected: {exp!r}\n  actual:   {got!r}")

    if failures:
        for msg in failures:
            print("FAIL:", msg, file=sys.stderr)
        return 1

    print(f"PASS: REFCORR108 verified {len(expected)}/{len(expected)} cases including isolated list boundaries.")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())

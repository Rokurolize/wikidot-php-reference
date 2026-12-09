#!/usr/bin/env python3
"""Verify REFCORR120: REFCORR98 Tabview appended-space correction.

Offline verifier (zero live HTTP): renders the round cases through
harness/batch.php and asserts (1) the p08 Stage-2 render starts with the
live capture prefix (no trailing space before the newline/script),
(2) the Stage-1 form has no space before <script, (3) controls match their
pinned after-bytes and are unchanged vs before-render.
"""
import json
import subprocess
import sys
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]


def render_all(mode):
    cases = {}
    for line in (HERE / "cases.jsonl").read_text(encoding="utf-8").splitlines():
        if line.strip():
            row = json.loads(line)
            cases[row["id"]] = row["source"]
    payload = "".join(
        json.dumps({"id": cid, "source": src}, ensure_ascii=False) + "\n"
        for cid, src in sorted(cases.items())
    )
    proc = subprocess.run(
        ["php", str(ROOT / "harness" / "batch.php"), mode],
        input=payload, text=True, capture_output=True, cwd=ROOT,
        timeout=30, check=True,
    )
    return {json.loads(l)["id"]: json.loads(l).get("output", "")
            for l in proc.stdout.splitlines() if l.strip()}


def main() -> int:
    expected = json.loads((HERE / "expected.json").read_text(encoding="utf-8"))
    captures = json.loads((HERE / "captures.json").read_text(encoding="utf-8"))
    live_prefix = 'class=&quot;x&quot; class=&quot;x&quot;\n<script'
    failures = []
    rendered = render_all("render")
    rendered_raw = render_all("render-raw")
    for cid, want in sorted(expected.items()):
        if rendered.get(cid) != want:
            failures.append(f"[render] {cid}: got {rendered.get(cid)!r} want {want!r}")
    p08 = rendered.get("w9-68-tabview-p08-view-class", "")
    if not p08.startswith(live_prefix):
        failures.append(f"[live-prefix] p08 render does not start with live bytes: {p08[:90]!r}")
    if 'class=&quot;x&quot; class=&quot;x&quot; \n<script' in p08:
        failures.append("[live-prefix] p08 still has REFCORR98 trailing space")
    stage1 = rendered_raw.get("w9-68-tabview-p08-view-class", "")
    if not stage1.startswith(' class=&quot;x&quot; class=&quot;x&quot;<script'):
        failures.append(f"[stage1] p08 raw form wrong: {stage1[:90]!r}")
    live = captures.get("live_html_w9_68", "")
    if live_prefix not in live:
        failures.append("[capture] refcorr98 live_html does not contain the no-space prefix")
    before = {json.loads(l)["id"]: json.loads(l)["output"]
              for l in (HERE / "before-render.jsonl").read_text(encoding="utf-8").splitlines() if l.strip()}
    for cid in ("tabview-noattrs", "tabview-text"):
        if rendered.get(cid) != before.get(cid):
            failures.append(f"[control] {cid}: changed vs before-render (blast radius)")

    if failures:
        print("FAIL REFCORR120:")
        for f in failures:
            print(" -", f)
        return 1
    print(f"PASS REFCORR120: {len(expected)} cases render-exact, live prefix matched, controls unchanged")
    return 0


if __name__ == "__main__":
    sys.exit(main())

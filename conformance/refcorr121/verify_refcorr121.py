#!/usr/bin/env python3
"""Verify REFCORR121: div wrapping only empty cross-line raws.

Offline verifier (zero live HTTP): renders the round cases through
harness/batch.php, asserts the pinned after-bytes, byte-equality of the
gem case with its frozen live capture, no \xFE sentinel leakage into any
output, and control identity vs before-render.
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
    overrides = json.loads((HERE.parent / "superseded_overrides.json").read_text(encoding="utf-8")).get(HERE.name, {})
    failures = []
    rendered = render_all("render")
    rendered_raw = render_all("render-raw")
    for cid, historical in sorted(expected.items()):
        want = overrides.get(cid, {}).get("expected_html", historical)
        if rendered.get(cid) != want:
            failures.append(f"[render] {cid}: got {rendered.get(cid)!r} want {want!r}")
    live = captures.get("live_html_gem_2406", "")
    gem = rendered.get("gem-2406-div-two-ml-raw", "")
    if gem != live:
        failures.append(f"[live] gem case != frozen live capture: got {gem!r} want {live!r}")
    for label, table in (("render", rendered), ("render-raw", rendered_raw)):
        for cid, got in sorted(table.items()):
            if "\xfe" in got or "%FE" in got.upper():
                failures.append(f"[{label}] {cid}: raw sentinel \\xFE leaked into output")
    before = {json.loads(l)["id"]: json.loads(l)["output"]
              for l in (HERE / "before-render.jsonl").read_text(encoding="utf-8").splitlines() if l.strip()}
    for cid in sorted(before):
        if cid == "gem-2406-div-two-ml-raw":
            continue
        if expected.get(cid) != before.get(cid):
            failures.append(f"[control] {cid}: changed vs before-render (blast radius)")

    if failures:
        print("FAIL REFCORR121:")
        for f in failures:
            print(" -", f)
        return 1
    print(f"PASS REFCORR121: {len(expected)} cases render-exact, gem == live capture, "
          f"no sentinel leaks, historical control identity verified")
    return 0


if __name__ == "__main__":
    sys.exit(main())

#!/usr/bin/env python3
"""Verify REFCORR119: ExplicitListParser ak-002 anchor cut token-id leak.

Offline verifier (zero live HTTP): renders the round cases through
harness/batch.php (render + render-raw) and asserts the pinned after-bytes,
the absence of token-id digit leaks on the leak shapes, and that controls
match their pinned bytes.
"""
import json
import re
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
    out = {}
    for line in proc.stdout.splitlines():
        if line.strip():
            row = json.loads(line)
            out[row["id"]] = row.get("output", "")
    return out


def main() -> int:
    expected = json.loads((HERE / "expected.json").read_text(encoding="utf-8"))
    after_rows = {}
    for line in (HERE / "after-render.jsonl").read_text(encoding="utf-8").splitlines():
        if line.strip():
            row = json.loads(line)
            after_rows[row["id"]] = row["output"]
    assert expected == after_rows, "expected.json disagrees with after-render.jsonl"

    overrides = json.loads((ROOT / "conformance" / "superseded_overrides.json").read_text(encoding="utf-8"))
    for cid, entry in overrides["refcorr119"].items():
        expected[cid] = entry["expected_html"]

    failures = []
    rendered = render_all("render")
    rendered_raw = render_all("render-raw")
    for cid, want in sorted(expected.items()):
        if rendered.get(cid) != want:
            failures.append(f"[render] {cid}: got {rendered.get(cid)!r} want {want!r}")
    digit_leak = re.compile(r"<blockquote>\d{6,}")
    for cid in ("leak-minimal", "corpus-quote-row-anchor"):
        for label, got in (("render", rendered.get(cid, "")), ("render-raw", rendered_raw.get(cid, ""))):
            if digit_leak.search(got):
                failures.append(f"[{label}] {cid}: token-id digit leak still present: {got!r}")
            if "71956284" in got:
                failures.append(f"[{label}] {cid}: leaked token ids still present")
    controls = {json.loads(l)["id"] for l in (HERE / "cases.jsonl").read_text(encoding="utf-8").splitlines() if l.strip()}
    controls -= {"leak-minimal", "corpus-quote-row-anchor"}
    before = {json.loads(l)["id"]: json.loads(l)["output"]
              for l in (HERE / "before-render.jsonl").read_text(encoding="utf-8").splitlines() if l.strip()}
    for cid in sorted(controls):
        if rendered.get(cid) != before.get(cid):
            failures.append(f"[control] {cid}: changed vs before-render (blast radius)")

    if failures:
        print("FAIL REFCORR119:")
        for f in failures:
            print(" -", f)
        return 1
    print(f"PASS REFCORR119: {len(expected)} cases render-exact, no digit leaks, "
          f"{len(controls)} controls unchanged")
    return 0


if __name__ == "__main__":
    sys.exit(main())

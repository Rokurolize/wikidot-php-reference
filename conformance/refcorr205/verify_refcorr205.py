#!/usr/bin/env python3
"""Verify REFCORR205: Wave 84 Slot 1 live-parity fixes for issues #477 and #479.

Offline verifier (zero live HTTP calls): validates captures.json provenance,
cases.jsonl SHA-256 pins, expected.json byte-exact renders against the current
tree, normalized live capture agreement, after-render.jsonl consistency, and
before-render.jsonl replay via temporary restoration of
Newline.php.before-refcorr205 and TableadvHelper.php.before-refcorr205.
"""
import hashlib
import json
import re
import shutil
import subprocess
import sys
import tempfile
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]

BEFORE_MAP = {
    "Newline.php.before-refcorr205": "text-wiki/Text/Wiki/Parse/Default/Newline.php",
    "TableadvHelper.php.before-refcorr205": "text-wiki/Text/Wiki/Internal/TableadvHelper.php",
}


def sha256(text: str) -> str:
    return hashlib.sha256(text.encode("utf-8")).hexdigest()


def norm_tabview(html: str) -> str:
    html = re.sub(r"tabView[0-9a-f]+", "tabView0", html)
    html = re.sub(r"wiki-tabview-[0-9a-f]+", "wiki-tabview-0", html)
    html = re.sub(r"https://d3g0gp89917ko0\.cloudfront\.net/v--[0-9a-f]+/", "/", html)
    return html


def run_batch(repo_root: Path, cases: list[dict]) -> dict[str, str]:
    payload = "".join(
        json.dumps({"id": c["id"], "source": c["source"]}, ensure_ascii=False) + "\n"
        for c in cases
    )
    proc = subprocess.run(
        ["php", str(repo_root / "harness" / "batch.php"), "render"],
        input=payload,
        text=True,
        capture_output=True,
        cwd=repo_root,
        timeout=60,
        check=True,
    )
    out = {}
    for line in proc.stdout.splitlines():
        if line.strip():
            row = json.loads(line)
            out[row["id"]] = row.get("output", "").strip()
    return out


def main() -> int:
    captures = json.loads((HERE / "captures.json").read_text(encoding="utf-8"))
    prov = captures.get("provenance", {})
    assert prov.get("round") == "REFCORR205", f"unexpected round: {prov.get('round')}"
    assert prov.get("saved_source_matches") is True

    cases = [
        json.loads(line)
        for line in (HERE / "cases.jsonl").read_text(encoding="utf-8").splitlines()
        if line.strip()
    ]
    expected = json.loads((HERE / "expected.json").read_text(encoding="utf-8"))
    after_rec = {
        json.loads(l)["id"]: json.loads(l)["output"]
        for l in (HERE / "after-render.jsonl").read_text(encoding="utf-8").splitlines()
        if l.strip()
    }
    before_rec = {
        json.loads(l)["id"]: json.loads(l)["output"]
        for l in (HERE / "before-render.jsonl").read_text(encoding="utf-8").splitlines()
        if l.strip()
    }

    failures = []
    for c in cases:
        cid = c["id"]
        if sha256(c["source"]) != c["source_sha256"]:
            failures.append(f"{cid}: source_sha256 mismatch")
        cap = captures["cases"].get(cid)
        if not cap or cap["source"] != c["source"]:
            failures.append(f"{cid}: captures.json mismatch")

    actual = run_batch(ROOT, cases)
    for c in cases:
        cid = c["id"]
        got = actual.get(cid)
        if got != expected[cid]:
            failures.append(
                f"{cid}: current render mismatch\n  want: {expected[cid]!r}\n  got:  {got!r}"
            )
        if got != after_rec.get(cid):
            failures.append(f"{cid}: after-render.jsonl mismatch")
        live_html = captures["cases"][cid]["live_html"]
        if norm_tabview(got or "") != norm_tabview(live_html):
            failures.append(f"{cid}: normalized live_html mismatch")

    with tempfile.TemporaryDirectory() as td:
        tmp = Path(td) / "repo"
        shutil.copytree(ROOT / "text-wiki", tmp / "text-wiki")
        shutil.copytree(ROOT / "wikidot-root", tmp / "wikidot-root")
        shutil.copytree(ROOT / "harness", tmp / "harness")
        for before_name, rel_dst in BEFORE_MAP.items():
            shutil.copy2(HERE / before_name, tmp / rel_dst)
        replayed = run_batch(tmp, cases)
        for c in cases:
            cid = c["id"]
            if replayed.get(cid) != before_rec.get(cid):
                failures.append(f"{cid}: before-render.jsonl replay mismatch")

    if failures:
        for f in failures:
            print(f"FAIL: {f}", file=sys.stderr)
        return 1

    print(f"REFCORR205 OK: {len(cases)}/{len(cases)} cases verified (after + before replay)")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())

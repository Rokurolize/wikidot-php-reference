#!/usr/bin/env python3
"""Verify REFCORR223: Wave 96 Slot 1 live-parity fix for #565 (scored [[ul_]]/[[ol_]] after native list).

Offline verifier (zero live HTTP calls): validates captures.json provenance,
cases.jsonl SHA-256 pins, live-vs-expected parity (normalizing only dynamic
ListPages footnote seed IDs), expected.json renders against the current tree,
after-render.jsonl consistency, and before-render.jsonl replay via temporary
restoration of ExplicitListParser.php.before-refcorr223.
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
    "ExplicitListParser.php.before-refcorr223": "text-wiki/Text/Wiki/Internal/ExplicitListParser.php",
}


def sha256(text: str) -> str:
    return hashlib.sha256(text.encode("utf-8")).hexdigest()


def norm_fn(html: str) -> str:
    html = re.sub(r"footnoteref-\d+-(\d+)", r"footnoteref-\1", html)
    html = re.sub(r"footnote-\d+-(\d+)", r"footnote-\1", html)
    return html.strip()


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
            out[row["id"]] = norm_fn(row.get("output", ""))
    return out


def main() -> int:
    captures = json.loads((HERE / "captures.json").read_text(encoding="utf-8"))
    prov = captures.get("provenance", {})
    assert prov.get("round") == "REFCORR223", f"unexpected round: {prov.get('round')}"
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
        if not cap or cap["source"] != c["source"] or cap.get("saved_source_matches") is not True:
            failures.append(f"{cid}: captures.json mismatch")
        elif norm_fn(cap["live_html"]) != expected[cid]:
            failures.append(f"{cid}: live_html vs expected mismatch")

    actual = run_batch(ROOT, cases)
    for c in cases:
        cid = c["id"]
        got = actual.get(cid)
        if got != expected[cid]:
            failures.append(f"{cid}: current render mismatch\n  want: {expected[cid]!r}\n  got:  {got!r}")
        if after_rec.get(cid) != expected[cid]:
            failures.append(f"{cid}: after-render.jsonl mismatch")

    with tempfile.TemporaryDirectory() as td:
        tmp_root = Path(td) / "repo"
        for sub in ("text-wiki", "wikidot-root", "harness"):
            shutil.copytree(ROOT / sub, tmp_root / sub)
        for bak, rel in BEFORE_MAP.items():
            shutil.copyfile(HERE / bak, tmp_root / rel)
        before_actual = run_batch(tmp_root, cases)

    for c in cases:
        cid = c["id"]
        if before_actual.get(cid) != before_rec.get(cid):
            failures.append(f"{cid}: before-render.jsonl replay mismatch")
        if c["kind"] == "correction" and before_actual.get(cid) == expected[cid]:
            failures.append(f"{cid}: correction case already matched before fix")

    if failures:
        for f in failures:
            print(f"FAIL: {f}", file=sys.stderr)
        return 1
    print(f"PASS: REFCORR223 ({len(cases)}/{len(cases)} cases verified)")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())

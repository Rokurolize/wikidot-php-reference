#!/usr/bin/env python3
"""Verify REFCORR233: Wave 99 Slot 3 live-parity fixes for #589 and #600-#606.

Offline verifier (zero live HTTP calls): validates captures.json provenance,
cases.jsonl SHA-256 pins, live-vs-expected parity (normalizing only ListPages
heading id="tocN" stripping, dynamic equation-<hex> IDs, and html iframe URL
slugs/nonces while preserving exact SHA-1 hashes), expected.json byte-exact
renders against the current tree, after-render.jsonl consistency, and
before-render.jsonl replay via temporary restoration of
Anchor.php.before-refcorr233 and Paragraph.php.before-refcorr233.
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
    "Anchor.php.before-refcorr233": "text-wiki/Text/Wiki/Parse/Default/Anchor.php",
    "Paragraph.php.before-refcorr233": "text-wiki/Text/Wiki/Parse/Default/Paragraph.php",
}


def sha256(text: str) -> str:
    return hashlib.sha256(text.encode("utf-8")).hexdigest()


def norm_live(html: str) -> str:
    html = re.sub(r'(<h[1-6])\s+id="toc\d+"(>)', r'\1\2', html)
    html = re.sub(r'equation-[0-9a-f]+-', 'equation-', html)
    html = re.sub(r'src="/(?:[^/"]+/)+html/([0-9a-f]{40})-\d+"', r'src="/html/\1-NONCE"', html)
    html = re.sub(r'src="/html/([0-9a-f]{40})-\d+"', r'src="/html/\1-NONCE"', html)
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
            out[row["id"]] = row.get("output", "").strip()
    return out


def main() -> int:
    captures = json.loads((HERE / "captures.json").read_text(encoding="utf-8"))
    prov = captures.get("provenance", {})
    assert prov.get("round") == "REFCORR233", f"unexpected round: {prov.get('round')}"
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
        elif norm_live(cap["live_html"]) != norm_live(expected[cid]):
            failures.append(f"{cid}: live_html vs expected mismatch")

    current = run_batch(ROOT, cases)
    for c in cases:
        cid = c["id"]
        if norm_live(current[cid]) != norm_live(expected[cid]):
            failures.append(f"{cid}: current render != expected")
        if norm_live(after_rec.get(cid, "")) != norm_live(expected[cid]):
            failures.append(f"{cid}: after-render.jsonl != expected")

    with tempfile.TemporaryDirectory(prefix="verify_refcorr233_") as td:
        tmp_root = Path(td)
        shutil.copytree(ROOT / "text-wiki", tmp_root / "text-wiki")
        shutil.copytree(ROOT / "wikidot-root", tmp_root / "wikidot-root")
        shutil.copytree(ROOT / "harness", tmp_root / "harness")
        for bak, rel in BEFORE_MAP.items():
            shutil.copy2(HERE / bak, tmp_root / rel)
        before_live = run_batch(tmp_root, cases)

    for c in cases:
        cid = c["id"]
        if norm_live(before_live[cid]) != norm_live(before_rec.get(cid, "")):
            failures.append(f"{cid}: before replay != before-render.jsonl")
        if c["kind"] == "correction" and norm_live(before_live[cid]) == norm_live(expected[cid]):
            failures.append(f"{cid}: correction did not change between before and after")
        if c["kind"] == "control" and norm_live(before_live[cid]) != norm_live(expected[cid]):
            failures.append(f"{cid}: control unexpectedly changed between before and after")

    if failures:
        for f in failures:
            print("FAIL:", f, file=sys.stderr)
        return 1
    print(f"PASS: REFCORR233 ({len(cases)}/{len(cases)} cases verified)")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())

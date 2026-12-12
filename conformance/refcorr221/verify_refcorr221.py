#!/usr/bin/env python3
"""Verify REFCORR221: Wave 95 Slot 2 live-parity fixes for #539, #540, #541, #553.

Offline verifier (zero live HTTP calls): validates captures.json provenance,
cases.jsonl SHA-256 pins, live-vs-expected parity (normalizing only
ListPagesModule's stripping of heading id="tocN"), expected.json byte-exact
renders against the current tree, after-render.jsonl consistency, and
before-render.jsonl replay via temporary restoration of *.before-refcorr221.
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
    "Span.php.before-refcorr221": "text-wiki/Text/Wiki/Parse/Default/Span.php",
    "Collapsible.php.before-refcorr221": "text-wiki/Text/Wiki/Parse/Default/Collapsible.php",
    "Deflist.php.before-refcorr221": "text-wiki/Text/Wiki/Parse/Default/Deflist.php",
    "Heading.php.before-refcorr221": "text-wiki/Text/Wiki/Parse/Default/Heading.php",
}


def sha256(text: str) -> str:
    return hashlib.sha256(text.encode("utf-8")).hexdigest()


def strip_toc_id(html: str) -> str:
    return re.sub(r'(<h[1-6])\s+id="toc\d+"', r"\1", html)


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
    assert prov.get("round") == "REFCORR221", f"unexpected round: {prov.get('round')}"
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
        elif strip_toc_id(cap["live_html"].strip()) != strip_toc_id(expected[cid]):
            failures.append(f"{cid}: live_html vs expected mismatch")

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

    with tempfile.TemporaryDirectory() as td:
        tmp = Path(td) / "repo"
        shutil.copytree(ROOT / "text-wiki", tmp / "text-wiki")
        shutil.copytree(ROOT / "wikidot-root", tmp / "wikidot-root")
        shutil.copytree(ROOT / "harness", tmp / "harness")
        for src_name, rel_dst in BEFORE_MAP.items():
            src_file = HERE / src_name
            assert src_file.is_file(), f"missing {src_file}"
            shutil.copy2(src_file, tmp / rel_dst)
        before_actual = run_batch(tmp, cases)

    corrections = 0
    variations = 0
    controls = 0
    for c in cases:
        cid = c["id"]
        b_got = before_actual.get(cid)
        if b_got != before_rec.get(cid):
            failures.append(
                f"{cid}: before-render replay mismatch\n  rec: {before_rec.get(cid)!r}\n  got: {b_got!r}"
            )
        if c["role"] == "correction":
            corrections += 1
            if b_got == expected[cid]:
                failures.append(f"{cid}: correction did not move")
        elif c["role"] == "variation":
            variations += 1
            if b_got == expected[cid]:
                failures.append(f"{cid}: variation did not move")
        else:
            controls += 1
            if b_got != expected[cid]:
                failures.append(f"{cid}: control moved")

    if failures:
        for msg in failures:
            print("FAIL:", msg, file=sys.stderr)
        return 1

    print(
        f"PASS: REFCORR221 verified {len(cases)}/{len(cases)} cases "
        f"({corrections} corrections + {variations} variations for #539/#540/#541/#553 + {controls} controls; "
        f"before-render replay 100% matched)."
    )
    return 0


if __name__ == "__main__":
    raise SystemExit(main())

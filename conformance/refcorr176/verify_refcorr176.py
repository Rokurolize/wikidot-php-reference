#!/usr/bin/env python3
"""Verify REFCORR176: Wave 62 Slot 2 live-parity fixes for issues #387, #388, #392.

Offline verifier (zero live HTTP calls): validates captures.json provenance,
cases.jsonl SHA-256 pins, expected.json byte-exact renders against the current
tree, after-render.jsonl consistency, and before-render.jsonl replay via
temporary restoration of Tableadv.php.before-refcorr176 and
Span.php.before-refcorr176.
"""
import hashlib
import json
import shutil
import subprocess
import sys
import tempfile
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]

BEFORE_MAP = {
    "Tableadv.php.before-refcorr176": "text-wiki/Text/Wiki/Parse/Default/Tableadv.php",
    "Span.php.before-refcorr176": "text-wiki/Text/Wiki/Parse/Default/Span.php",
}


def sha256(text: str) -> str:
    return hashlib.sha256(text.encode("utf-8")).hexdigest()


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
    assert prov.get("round") == "REFCORR176", f"unexpected round: {prov.get('round')}"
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
        if not cap:
            failures.append(f"{cid}: missing from captures.json")
        else:
            if cap["source_sha256"] != c["source_sha256"]:
                failures.append(f"{cid}: captures.json sha256 mismatch")
            if cap["live_html"] != expected.get(cid):
                failures.append(f"{cid}: expected.json != captures.json live_html")

    actual_after = run_batch(ROOT, cases)
    for c in cases:
        cid = c["id"]
        if actual_after.get(cid) != expected.get(cid):
            failures.append(
                f"{cid}: current render mismatch\n  want: {expected.get(cid)!r}\n  got:  {actual_after.get(cid)!r}"
            )
        if after_rec.get(cid) != expected.get(cid):
            failures.append(f"{cid}: after-render.jsonl != expected.json")

    with tempfile.TemporaryDirectory() as td:
        td_path = Path(td)
        for snap, rel in BEFORE_MAP.items():
            shutil.copy2(ROOT / rel, td_path / snap)
        try:
            for snap, rel in BEFORE_MAP.items():
                shutil.copy2(HERE / snap, ROOT / rel)
            actual_before = run_batch(ROOT, cases)
        finally:
            for snap, rel in BEFORE_MAP.items():
                shutil.copy2(td_path / snap, ROOT / rel)

    for c in cases:
        cid = c["id"]
        if actual_before.get(cid) != before_rec.get(cid):
            failures.append(f"{cid}: before-render replay mismatch")
        if c["role"] in ("correction", "variation"):
            if actual_before.get(cid) == actual_after.get(cid):
                failures.append(f"{cid}: {c['role']} did not move from before-render")
        elif c["role"] == "control":
            if actual_before.get(cid) != actual_after.get(cid):
                failures.append(f"{cid}: control unexpectedly changed from before-render")

    if failures:
        for f in failures:
            print(f"FAIL: {f}")
        return 1

    corrections = sum(1 for c in cases if c["role"] == "correction")
    variations = sum(1 for c in cases if c["role"] == "variation")
    controls = sum(1 for c in cases if c["role"] == "control")
    print(
        f"PASS: REFCORR176 verified {len(cases)}/{len(cases)} cases "
        f"({corrections} corrections + {variations} variations across #387/#388/#392 + {controls} controls; "
        f"before-render replay & live capture pins ok)"
    )
    return 0


if __name__ == "__main__":
    sys.exit(main())

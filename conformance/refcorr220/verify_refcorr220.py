#!/usr/bin/env python3
"""Verify REFCORR220: Wave 95 Slot 1 live-parity fixes for #542, #543, #544, #545, #546, #547.

Offline verifier (zero live HTTP calls): validates captures.json provenance,
cases.jsonl SHA-256 pins, normalized live-vs-expected parity, expected.json
byte-exact renders against the current tree, after-render.jsonl consistency,
and before-render.jsonl replay via temporary restoration of
ExplicitListParser.php.before-refcorr220.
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
    "ExplicitListParser.php.before-refcorr220": "text-wiki/Text/Wiki/Internal/ExplicitListParser.php",
}


def sha256(text: str) -> str:
    return hashlib.sha256(text.encode("utf-8")).hexdigest()


def norm_seeds(html: str) -> str:
    s = html.strip()
    s = re.sub(r"bibcite-(?:\d+-)?(\d+)-[0-9a-f]+", r"bibcite-SEED-\1-HEX", s)
    s = re.sub(r"bibitem-(?:\d+-)?(\d+)", r"bibitem-SEED-\1", s)
    s = re.sub(r"footnote-(?:\d+-)?(\d+)", r"footnote-SEED-\1", s)
    s = re.sub(r"footnoteref-(?:\d+-)?(\d+)", r"footnoteref-SEED-\1", s)
    return s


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
    assert prov.get("round") == "REFCORR220", f"unexpected round: {prov.get('round')}"
    assert prov.get("saved_source_matches") is True

    cases = [
        json.loads(line)
        for line in (HERE / "cases.jsonl").read_text(encoding="utf-8").splitlines()
        if line.strip()
    ]
    expected = json.loads((HERE / "expected.json").read_text(encoding="utf-8"))
    before_rec = {
        row["id"]: row.get("output", "").strip()
        for row in (
            json.loads(line)
            for line in (HERE / "before-render.jsonl").read_text(encoding="utf-8").splitlines()
            if line.strip()
        )
    }
    after_rec = {
        row["id"]: row.get("output", "").strip()
        for row in (
            json.loads(line)
            for line in (HERE / "after-render.jsonl").read_text(encoding="utf-8").splitlines()
            if line.strip()
        )
    }

    cap_cases = captures.get("cases", {})
    assert len(cases) == len(expected) == len(cap_cases) == len(before_rec) == len(after_rec)

    for c in cases:
        cid = c["id"]
        assert sha256(c["source"]) == c["source_sha256"], f"sha256 mismatch for {cid}"
        cap = cap_cases[cid]
        assert cap["saved_source_matches"] is True, f"saved_source_matches false for {cid}"
        assert cap["source"] == c["source"], f"capture source mismatch for {cid}"
        assert norm_seeds(cap["live_html"]) == norm_seeds(expected[cid]), (
            f"live vs expected mismatch for {cid}\n"
            f"live    : {norm_seeds(cap['live_html'])!r}\n"
            f"expected: {norm_seeds(expected[cid])!r}"
        )

    current = run_batch(ROOT, cases)
    for c in cases:
        cid = c["id"]
        assert current[cid] == expected[cid], (
            f"current render mismatch for {cid}\n"
            f"current : {current[cid]!r}\n"
            f"expected: {expected[cid]!r}"
        )
        assert after_rec[cid] == expected[cid], f"after-render mismatch for {cid}"

    with tempfile.TemporaryDirectory() as td:
        tmp = Path(td)
        for sub in ("text-wiki", "wikidot-root", "harness"):
            shutil.copytree(ROOT / sub, tmp / sub)
        for snap_name, rel_dst in BEFORE_MAP.items():
            shutil.copyfile(HERE / snap_name, tmp / rel_dst)
        replayed_before = run_batch(tmp, cases)

    changed = 0
    for c in cases:
        cid = c["id"]
        assert replayed_before[cid] == before_rec[cid], (
            f"before-render replay mismatch for {cid}\n"
            f"replayed: {replayed_before[cid]!r}\n"
            f"recorded: {before_rec[cid]!r}"
        )
        if replayed_before[cid] != expected[cid]:
            changed += 1
        elif c["role"] == "correction":
            raise AssertionError(f"correction case did not change from before-render: {cid}")

    print(f"REFCORR220 OK: {len(cases)}/{len(cases)} cases verified ({changed} changed from before-render)")
    return 0


if __name__ == "__main__":
    sys.exit(main())

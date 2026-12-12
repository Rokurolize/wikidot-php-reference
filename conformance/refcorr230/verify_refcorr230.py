#!/usr/bin/env python3
"""Verify REFCORR230: Fix Deflist/Image trailing text (#586), Span/Divalign (#587), and consecutive Divalign inside Size/Span (#588)

Offline verifier (zero live HTTP calls): validates cases.jsonl SHA-256 pins,
expected.json normalized renders against the current tree, captures.json provenance, temporary-directory before-render replay.
"""
from __future__ import annotations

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

BEFORE_MAP: dict[str, str] = {
    "Image.php.before-refcorr230": "text-wiki/Text/Wiki/Parse/Default/Image.php",
    "Divalign.php.before-refcorr230": "text-wiki/Text/Wiki/Parse/Default/Divalign.php"
}


def sha256(text: str) -> str:
    return hashlib.sha256(text.encode("utf-8")).hexdigest()


def norm_html(html: str) -> str:
    s = html.strip()
    s = re.sub(r"bibcite-(?:\d+-)?(\d+)-[0-9a-f]+", r"bibcite-SEED-\1-HEX", s)
    s = re.sub(r"bibitem-(?:\d+-)?(\d+)", r"bibitem-SEED-\1", s)
    s = re.sub(r"footnote-(?:\d+-)?(\d+)", r"footnote-SEED-\1", s)
    s = re.sub(r"footnoteref-(?:\d+-)?(\d+)", r"footnoteref-SEED-\1", s)
    s = re.sub(r"tabView[0-9a-f]+", "tabView0", s)
    s = re.sub(r"wiki-tabview-[0-9a-f]+", "wiki-tabview-0", s)
    s = re.sub(r"https?://d3g0gp89917ko0\.cloudfront\.net/v--[0-9a-f]+/", "/", s)
    return s


def run_batch(repo_root: Path, cases: list[dict]) -> dict[str, str]:
    payload = "".join(
        json.dumps(
            {k: c[k] for k in ("id", "source", "tags", "page") if k in c},
            ensure_ascii=False,
        )
        + "\n"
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
    out: dict[str, str] = {}
    for line in proc.stdout.splitlines():
        if line.strip():
            row = json.loads(line)
            out[row["id"]] = row.get("output", "").strip()
    return out


def main() -> int:
    cases = [
        json.loads(line)
        for line in (HERE / "cases.jsonl").read_text(encoding="utf-8").splitlines()
        if line.strip()
    ]
    expected = json.loads((HERE / "expected.json").read_text(encoding="utf-8"))
    assert len(cases) == 14, f"expected 14 cases, got {len(cases)}"

    captures_path = HERE / "captures.json"
    cap_cases: dict = {}
    if captures_path.is_file():
        captures = json.loads(captures_path.read_text(encoding="utf-8"))
        prov = captures.get("provenance", {})
        assert prov.get("round") == "REFCORR230", f"unexpected round: {prov.get('round')}"
        assert prov.get("saved_source_matches") is True
        cap_cases = captures.get("cases", {})

    for c in cases:
        cid = c["id"]
        assert sha256(c["source"]) == c["source_sha256"], f"sha256 mismatch for {cid}"
        assert cid in expected, f"missing expected for {cid}"
        if cap_cases:
            assert cid in cap_cases, f"missing capture for {cid}"
            assert cap_cases[cid]["source"] == c["source"], f"capture source mismatch for {cid}"
            assert cap_cases[cid]["saved_source_matches"] is True, f"saved_source_matches false for {cid}"
            assert norm_html(cap_cases[cid]["live_html"]) == norm_html(expected[cid]), (
                f"live != expected for {cid}"
            )

    current = run_batch(ROOT, cases)
    for c in cases:
        cid = c["id"]
        assert norm_html(current[cid]) == norm_html(expected[cid]), (
            f"current != expected for {cid}:\n  got={current[cid]!r}\n  exp={expected[cid]!r}"
        )

    after_path = HERE / "after-render.jsonl"
    if after_path.is_file():
        after_rec = {
            row["id"]: row.get("output", "").strip()
            for row in (
                json.loads(line)
                for line in after_path.read_text(encoding="utf-8").splitlines()
                if line.strip()
            )
        }
        for c in cases:
            cid = c["id"]
            assert norm_html(after_rec[cid]) == norm_html(expected[cid]), (
                f"after-render != expected for {cid}"
            )

    before_path = HERE / "before-render.jsonl"
    if BEFORE_MAP and before_path.is_file():
        before_rec = {
            row["id"]: row.get("output", "").strip()
            for row in (
                json.loads(line)
                for line in before_path.read_text(encoding="utf-8").splitlines()
                if line.strip()
            )
        }
        with tempfile.TemporaryDirectory(prefix="refcorr230_before_") as td:
            tmp_root = Path(td)
            for sub in ("text-wiki", "wikidot-root", "harness"):
                shutil.copytree(ROOT / sub, tmp_root / sub)
            for src_name, rel_dst in BEFORE_MAP.items():
                shutil.copy2(HERE / src_name, tmp_root / rel_dst)
            replayed = run_batch(tmp_root, cases)
            for c in cases:
                cid = c["id"]
                assert norm_html(replayed[cid]) == norm_html(before_rec[cid]), (
                    f"before-render replay mismatch for {cid}"
                )
                if c.get("role") == "correction":
                    assert norm_html(replayed[cid]) != norm_html(expected[cid]), (
                        f"correction case {cid} did not change between before and after"
                    )

    print("PASS: REFCORR230 verified {}/{} cases.".format(len(cases), len(cases)))
    return 0


if __name__ == "__main__":
    raise SystemExit(main())

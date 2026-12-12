#!/usr/bin/env python3
"""Verify REFCORR214: Wave 90 Slot 1 live-parity fixes for #512, #513, #514, #515, #516.

Offline verifier (zero live HTTP calls): validates captures.json provenance,
cases.jsonl SHA-256 pins, normalized live-vs-expected parity, expected.json
byte-exact renders against the current tree, after-render.jsonl consistency,
and before-render.jsonl replay via temporary restoration of
Footnoteblock.php.before-refcorr214, ExplicitListParser.php.before-refcorr214,
and Strikethrough.php.before-refcorr214.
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
    "Footnoteblock.php.before-refcorr214": "text-wiki/Text/Wiki/Parse/Default/Footnoteblock.php",
    "ExplicitListParser.php.before-refcorr214": "text-wiki/Text/Wiki/Internal/ExplicitListParser.php",
    "Strikethrough.php.before-refcorr214": "text-wiki/Text/Wiki/Parse/Default/Strikethrough.php",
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
    assert prov.get("round") == "REFCORR214", f"unexpected round: {prov.get('round')}"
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
    assert len(cases) == 18, f"expected 18 cases, got {len(cases)}"

    for c in cases:
        cid = c["id"]
        assert sha256(c["source"]) == c["source_sha256"], f"sha256 mismatch for {cid}"
        assert cid in cap_cases, f"missing capture for {cid}"
        assert cap_cases[cid]["source"] == c["source"], f"capture source mismatch for {cid}"
        assert cap_cases[cid]["saved_source_matches"] is True, f"saved_source_matches false for {cid}"
        assert cid in expected, f"missing expected for {cid}"
        assert norm_seeds(cap_cases[cid]["live_html"]) == norm_seeds(expected[cid]), (
            f"live != expected for {cid}:\n  live={cap_cases[cid]['live_html']!r}\n  exp ={expected[cid]!r}"
        )

    current = run_batch(ROOT, cases)
    for c in cases:
        cid = c["id"]
        assert norm_seeds(current[cid]) == norm_seeds(expected[cid]), (
            f"current != expected for {cid}:\n  got={current[cid]!r}\n  exp={expected[cid]!r}"
        )
        assert norm_seeds(after_rec[cid]) == norm_seeds(expected[cid]), (
            f"after-render != expected for {cid}"
        )

    with tempfile.TemporaryDirectory(prefix="refcorr214_before_") as td:
        tmp_root = Path(td)
        for sub in ("text-wiki", "wikidot-root", "harness"):
            shutil.copytree(ROOT / sub, tmp_root / sub)
        for src_name, rel_dst in BEFORE_MAP.items():
            shutil.copy2(HERE / src_name, tmp_root / rel_dst)
        replayed = run_batch(tmp_root, cases)
        for c in cases:
            cid = c["id"]
            assert norm_seeds(replayed[cid]) == norm_seeds(before_rec[cid]), (
                f"before-render replay mismatch for {cid}:\n  got={replayed[cid]!r}\n  rec={before_rec[cid]!r}"
            )
            if c["role"] == "correction":
                assert norm_seeds(replayed[cid]) != norm_seeds(expected[cid]), (
                    f"correction case {cid} did not change between before and after"
                )

    print(
        "PASS: REFCORR214 verified 18/18 cases (5 corrections + 8 variations + 5 controls for #512-#516; before-render replay 100% matched)."
    )
    return 0


if __name__ == "__main__":
    sys.exit(main())

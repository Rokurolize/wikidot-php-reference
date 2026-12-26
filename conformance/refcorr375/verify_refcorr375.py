#!/usr/bin/env python3
"""Offline conformance verifier for REFCORR375 (Module654 whitespace + css empty-body)."""

import hashlib
import json
import re
import subprocess
import sys
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]
sys.path.insert(0, str(HERE.parent))
from replay_predecessor import replay_predecessor

BEFORE_MAP = {
    "Module654.php.before-refcorr375": "text-wiki/Text/Wiki/Parse/Default/Module654.php",
}


def sha256(text: str) -> str:
    return hashlib.sha256(text.encode("utf-8")).hexdigest()


def strip_css_placeholder(html: str) -> str:
    return re.sub(r'^þmodule "css" [^\n]* þ\n?', "", html.strip())


def run_batch(tree: Path, cases: list[dict]) -> dict[str, str]:
    payload = "".join(json.dumps(c, ensure_ascii=False) + "\n" for c in cases)
    proc = subprocess.run(
        ["php", str(tree / "harness" / "batch.php"), "render"],
        input=payload,
        text=True,
        capture_output=True,
        cwd=tree,
        timeout=60,
        check=True,
    )
    out = {}
    for line in proc.stdout.splitlines():
        if line.strip():
            row = json.loads(line)
            out[row["id"]] = row.get("output", "").rstrip("\n")
    return out


def main() -> int:
    cases = [json.loads(l) for l in (HERE / "cases.jsonl").read_text(encoding="utf-8").splitlines() if l.strip()]
    captures = json.loads((HERE / "captures.json").read_text(encoding="utf-8"))
    expected = json.loads((HERE / "expected.json").read_text(encoding="utf-8"))
    before_rows = {
        r["id"]: r["output"].rstrip("\n")
        for r in (json.loads(l) for l in (HERE / "before-render.jsonl").read_text(encoding="utf-8").splitlines() if l.strip())
    }
    after_rows = {
        r["id"]: r["output"].rstrip("\n")
        for r in (json.loads(l) for l in (HERE / "after-render.jsonl").read_text(encoding="utf-8").splitlines() if l.strip())
    }

    assert captures["provenance"]["round"] == "REFCORR375"
    assert captures["provenance"]["saved_source_matches"] is True
    assert len(cases) == 2

    for c in cases:
        cid = c["id"]
        cap = captures["cases"][cid]
        assert sha256(c["source"]) == c["source_sha256"] == cap["source_sha256"], cid
        assert sha256(cap["live_html"]) == cap["live_html_sha256"], cid
        assert cap["saved_source_matches"] is True, cid

    overrides = json.loads((HERE.parent / "superseded_overrides.json").read_text(encoding="utf-8"))["refcorr375"]
    current = {**expected, **{cid: entry["expected_html"] for cid, entry in overrides.items()}}

    got = run_batch(ROOT, cases)
    before_got = replay_predecessor(HERE, "snapshot-168", BEFORE_MAP, run_batch, cases)

    for c in cases:
        cid = c["id"]
        assert expected[cid] == after_rows[cid], f"{cid}: historical pin mismatch"
        assert got[cid] == current[cid], f"{cid}: expected mismatch"
        assert before_got[cid] == before_rows[cid], f"{cid}: before replay mismatch"

    assert got["raw_double_space_outer"] != before_got["raw_double_space_outer"]
    assert got["raw_double_space_outer"].strip() == captures["cases"]["raw_double_space_outer"]["live_html"].strip()
    assert before_got["css_empty_then_nope"] == expected["css_empty_then_nope"]
    assert strip_css_placeholder(got["css_empty_then_nope"]) == captures["cases"]["css_empty_then_nope"]["live_html"].strip()

    print("REFCORR375: 2/2 passed (raw_double_space_outer moved + live-exact, css_empty_then_nope control verified)")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())

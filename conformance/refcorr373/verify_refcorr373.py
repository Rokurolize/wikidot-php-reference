#!/usr/bin/env python3
"""Offline conformance verifier for REFCORR373 (Round 35 live parity + coverage)."""

import hashlib
import json
import subprocess
import sys
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]
sys.path.insert(0, str(HERE.parent))
from replay_predecessor import replay_predecessor

BEFORE_MAP = {
    "Module654.php.before-refcorr373": "text-wiki/Text/Wiki/Parse/Default/Module654.php",
    "Include.php.before-refcorr373": "text-wiki/Text/Wiki/Parse/Default/Include.php",
    "WikidotInlineEdgeHelper.php.before-refcorr373": "text-wiki/Text/Wiki/Internal/WikidotInlineEdgeHelper.php",
    "pages.php.before-refcorr373": "harness/pages.php",
}

CORRECTIONS = {"r35-mod654-html", "r35-inc-dot-default", "r35-ufffd-span-div"}
CONTROLS = {
    "r35-iftags-expr-memo",
    "r35-size-raw-img-eof",
    "r35-alink-deflist",
    "r35-el-nested-li-ul",
}
HARNESS_SITE_BOUNDARY = {
    "r35-inc-dot-default": (
        '<div class="error-block">\n<p>Site sandbox-for-codex.wikidot.com. cannot be found.</p>\n</div>',
        '<div class="error-block">\n<p>Included page &quot;wpr-p7r32-02&quot; does not exist (<a href="https://sandbox-for-codex.wikidot.com..wikidot.com/wpr-p7r32-02/edit/true">create it now</a>)</p>\n</div>',
    )
}


def sha256(text):
    return hashlib.sha256(text.encode("utf-8")).hexdigest()


def run_batch(tree, cases):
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


def main():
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

    assert captures["provenance"]["round"] == "REFCORR373"
    assert captures["provenance"]["saved_source_matches"] is True
    assert len(cases) == 7

    for c in cases:
        cid = c["id"]
        cap = captures["cases"][cid]
        assert sha256(c["source"]) == c["source_sha256"] == cap["source_sha256"], cid
        assert sha256(cap["live_html"]) == cap["live_html_sha256"], cid
        assert cap["saved_source_matches"] is True, cid

    got = run_batch(ROOT, cases)
    before_got = replay_predecessor(HERE, "snapshot-164", BEFORE_MAP, run_batch, cases)

    for c in cases:
        cid = c["id"]
        assert got[cid] == expected[cid] == after_rows[cid], f"{cid}: expected mismatch"
        assert before_got[cid] == before_rows[cid], f"{cid}: before replay mismatch"
        live = captures["cases"][cid]["live_html"].strip()
        if cid in HARNESS_SITE_BOUNDARY:
            live_blk, stub_blk = HARNESS_SITE_BOUNDARY[cid]
            assert live.startswith(live_blk), f"{cid}: live prefix changed"
            assert got[cid].strip() == live.replace(live_blk, stub_blk, 1), f"{cid}: harness boundary mismatch"
        else:
            assert got[cid].strip() == live, f"{cid}: live mismatch"
        if cid in CORRECTIONS:
            assert got[cid] != before_got[cid], f"{cid}: correction did not move"
        if cid in CONTROLS:
            assert got[cid] == before_got[cid], f"{cid}: control moved"

    print(f"REFCORR373: {len(cases)}/{len(cases)} passed (3 fixes moved, 4 controls byte-exact, before-render replay verified)")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())

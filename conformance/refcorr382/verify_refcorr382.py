#!/usr/bin/env python3
"""Verify REFCORR382: keep explicit list items inside [[tabview]] in Paragraph flow."""

import hashlib
import json
import re
import subprocess
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]


def tabview_values(html: str, saved: str) -> str:
    """Bind the offline tab index and asset path to the saved page's deployment."""
    ids = re.findall(r'<div id="wiki-tabview-([0-9a-f]{32})"', saved)
    scripts = re.findall(
        r'src="(https://d3g0gp89917ko0\.cloudfront\.net/v--[0-9a-f]+)'
        r'/common--javascript/yahooui/tabview-min\.js"',
        saved,
    )
    path = "/common--javascript/yahooui/tabview-min.js"
    assert len(ids) == 1 and len(scripts) == 1
    assert html.count(f'src="{path}"') == 1
    seed = ids[0]
    key = "wiki-tabview-0"
    assert html.count(key) == 2
    assert html.count(f"var tabView0 = new YAHOO.widget.TabView('{key}');") == 1
    html = html.replace(key, f"wiki-tabview-{seed}").replace("var tabView0 =", f"var tabView{seed} =")
    return html.replace(f'src="{path}"', f'src="{scripts[0]}{path}"')


def main() -> int:
    cases = [
        json.loads(line)
        for line in (HERE / "cases.jsonl").read_text(encoding="utf-8").splitlines()
        if line.strip()
    ]
    captures = json.loads((HERE / "captures.json").read_text(encoding="utf-8"))
    expected = json.loads((HERE / "expected.json").read_text(encoding="utf-8"))
    assert captures["provenance"]["round"] == "REFCORR382"
    assert captures["provenance"]["saved_source_matches"] is True
    assert len(cases) == 3
    ids = [c["id"] for c in cases]
    assert set(ids) == set(captures["cases"]) == set(expected)

    for case in cases:
        cid = case["id"]
        cap = captures["cases"][cid]
        assert cap["saved_source_matches"] is True
        assert cap["source"] == case["source"]
        digest = hashlib.sha256(case["source"].encode("utf-8")).hexdigest()
        assert digest == case["source_sha256"] == cap["source_sha256"]
        assert cap["page_id"] == case["page_id"]
        assert cap["revision_id"] and cap["timestamp"]
        assert cap["live_html"] == expected[cid]

    payload = "".join(
        json.dumps({"id": c["id"], "source": c["source"], "page": c["slug"]}) + "\n"
        for c in cases
    )
    proc = subprocess.run(
        ["php", "harness/batch.php", "render"],
        cwd=ROOT,
        input=payload,
        text=True,
        capture_output=True,
        timeout=10,
        check=True,
    )
    rows = {r["id"]: r["output"] for r in (json.loads(l) for l in proc.stdout.splitlines() if l.strip())}
    for cid in ids:
        actual = tabview_values(rows[cid], captures["cases"][cid]["live_html"])
        assert actual == expected[cid] == captures["cases"][cid]["live_html"], (
            f"{cid}: expected {expected[cid]!r}, got {actual!r}"
        )
    print(f"PASS: REFCORR382 verified {len(ids)}/{len(ids)} cases.")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())

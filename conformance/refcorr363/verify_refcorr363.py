#!/usr/bin/env python3
"""Replay the source-verified saved pages for REFCORR363, offline."""
import hashlib
import re
import json
from pathlib import Path
import subprocess

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]


def tabview_values(html, saved, count):
    """Bind the offline tab indices and asset path to this page's deployment."""
    ids = re.findall(r'<div id="wiki-tabview-([0-9a-f]{32})"', saved)
    scripts = re.findall(
        r'src="(https://d3g0gp89917ko0\.cloudfront\.net/v--[0-9a-f]+)'
        r'/common--javascript/yahooui/tabview-min\.js"', saved,
    )
    path = '/common--javascript/yahooui/tabview-min.js'
    if len(ids) != count or len(set(ids)) != count or len(scripts) != count or len(set(scripts)) != 1:
        raise SystemExit("Unexpected saved tabview IDs or asset paths")
    if html.count(f'src="{path}"') != count:
        raise SystemExit("Unexpected local tabview assets")
    for index, seed in enumerate(ids):
        key = f"wiki-tabview-{index}"
        var = f"var tabView{index} = new YAHOO.widget.TabView('{key}');"
        if html.count(key) != 2 or html.count(var) != 1:
            raise SystemExit(f"Unexpected binding of {key}")
        html = html.replace(key, f"wiki-tabview-{seed}").replace(f"var tabView{index} =", f"var tabView{seed} =")
    return html.replace(f'src="{path}"', f'src="{scripts[0]}{path}"')


def main():
    cases = [json.loads(row) for row in (HERE / "cases.jsonl").read_text(encoding="utf-8").splitlines()]
    expected = json.loads((HERE / "expected.json").read_text(encoding="utf-8"))
    capture = json.loads((HERE / "captures.json").read_text(encoding="utf-8"))
    live = {r["id"]: r for r in capture["cases"]}
    ids = [c["id"] for c in cases]
    if (len(ids) != 145 or len(set(ids)) != len(ids) or len(capture["cases"]) != len(ids)
            or set(ids) != set(live) or set(ids) != set(expected)):
        raise SystemExit("Inconsistent REFCORR363 case IDs")
    for c in cases:
        row = live[c["id"]]
        digest = hashlib.sha256(c["source"].encode("utf-8")).hexdigest()
        if (digest != c["source_sha256"] or digest != row["source_sha256"]
                or c["source"] != row["source"] or c["slug"] != row["slug"]
                or row["saved_source_matches"] is not True):
            raise SystemExit(f"Invalid saved source for {c['id']}")

    payload = "".join(json.dumps(dict(id=c["id"], source=c["source"], page=c["slug"])) + "\n"
                      for c in cases)
    result = subprocess.run(
        ["php", "harness/batch.php", "render"], cwd=ROOT, input=payload, text=True,
        capture_output=True, check=True, timeout=20,
    )
    rows = [json.loads(line) for line in result.stdout.splitlines()]
    if [row["id"] for row in rows] != ids:
        raise SystemExit("Missing or reordered batch output")
    for row in rows:
        cid, actual = row["id"], row["output"]
        if cid in ("refcorr363-dk01", "refcorr363-dm01"):
            actual = tabview_values(actual, live[cid]["live_html"], 2 if cid.endswith("dk01") else 1)
        if actual != expected[cid] or actual != live[cid]["live_html"]:
            raise SystemExit(f"{cid} differs from the saved page or expected.json\n"
                             f"live={live[cid]['live_html']!r}\ngot={actual!r}")
    print(f"REFCORR363 passed {len(ids)}/{len(ids)} saved pages")


if __name__ == "__main__":
    main()

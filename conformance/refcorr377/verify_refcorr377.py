#!/usr/bin/env python3
"""Verify attachment discovery and isolation across revisions of the same page."""
import hashlib
import json
from pathlib import Path
import re
import subprocess

HERE = Path(__file__).resolve().parent
case = json.loads((HERE / "cases.jsonl").read_text())
key = case["id"]
pin = json.loads((HERE / "captures.json").read_text())["cases"][key]
expected = json.loads((HERE / "expected.json").read_text())[key]
assert pin["saved_source_matches"] is True and pin["source"] == case["source"]
assert pin["files"] == case["files"] and pin["slug"] == case["page"]
assert pin["page_id"] == case["page_id"] and pin["revision_id"] and pin["timestamp"]
assert hashlib.sha256(case["source"].encode()).hexdigest() == pin["source_sha256"] == case["source_sha256"]

# Only substitute deployment assets and the two per-request IDs. Require
# each selector to refer to its own container and retain all script bytes.
html = pin["live_html"]
ids = re.findall(r'id="gallery-box-(\d+)"', html)
assert len(ids) == len(set(ids)) == 2
for index, value in enumerate(ids):
    assert f"#gallery-box-{value} a'" in html
    html = re.sub(rf'gallery-box-{value}(?!\d)', f'gallery-box-{index}', html)
assert re.sub(r'https://d3g0gp89917ko0\.cloudfront\.net/v--[0-9a-f]+/', '/', html) == expected

empty = HERE.parent / "refcorr376"
previous = json.loads((empty / "cases.jsonl").read_text().splitlines()[0])
assert previous["source"] == case["source"] and previous["page"] == case["page"]
before = json.loads((empty / "expected.json").read_text())[previous["id"]]
payload = "".join(json.dumps(row) + "\n" for row in (previous, case, previous))
result = subprocess.run(["php", "harness/batch.php", "render"], cwd=HERE.parents[1],
                        input=payload, text=True, capture_output=True, check=True, timeout=10)
rows = [json.loads(line) for line in result.stdout.splitlines()]
assert [row["output"] for row in rows] == [before, expected, before]
print("REFCORR377: populated gallery and both empty controls matched")

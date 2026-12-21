#!/usr/bin/env python3
"""Compare both saved B1 revisions with the reference, including exact whitespace."""
import hashlib
import json
from pathlib import Path
import subprocess

HERE = Path(__file__).resolve().parent
payload = (HERE / "cases.jsonl").read_bytes()
cases = [json.loads(line) for line in payload.splitlines()]
captures = json.loads((HERE / "captures.json").read_bytes())["cases"]
expected = json.loads((HERE / "expected.json").read_bytes())
actual = subprocess.run(
    ["php", "harness/batch.php", "render"], cwd=HERE.parents[1],
    input=payload, capture_output=True, check=True, timeout=10,
)
rows = [json.loads(line) for line in actual.stdout.splitlines()]
assert len(cases) == len(rows) == len(captures) == len(expected) == 2
for case, row in zip(cases, rows):
    key = case["id"]
    pin = captures[key]
    assert row["id"] == key and pin["saved_source_matches"] is True
    assert case["source"] == pin["source"] and case["page"] == pin["slug"]
    assert case["page_id"] == pin["page_id"] and pin["revision_id"] and pin["timestamp"]
    digest = hashlib.sha256(case["source"].encode()).hexdigest()
    assert digest == case["source_sha256"] == pin["source_sha256"], key
    assert row["output"] == expected[key] == pin["live_html"], key
print("REFCORR376: 2 saved cases match exactly")

# Page existence and the include source share the harness page map.
# Compare against expanding the captured body directly, including Include's padding.
b1 = captures["refcorr376-b1"]
inputs = [
    {"id": "indirect", "source": "[[include " + b1["slug"] + "]]"},
    {"id": "direct", "source": "\n\n" + b1["source"] + "\n\n"},
]
expanded = subprocess.run(
    ["php", "harness/batch.php", "expand"], cwd=HERE.parents[1],
    input="".join(json.dumps(item) + "\n" for item in inputs),
    capture_output=True, text=True, check=True, timeout=10,
)
indirect, direct = [json.loads(line)["output"] for line in expanded.stdout.splitlines()]
assert indirect == direct and direct.strip()

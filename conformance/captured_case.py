"""Shared verifier for rounds that pin captured saved pages and nothing else.

A round directory holds cases.jsonl, captures.json and expected.json. Each case must have intact provenance, and its render under the captured page name must equal the live HTML. A case without a capture says so with "live": false and is compared with expected.json only. Edge whitespace is ignored because captures are stored stripped.
"""

import hashlib
import json
import subprocess
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / "scripts"))
from live_sandbox_harness import normalize_harness_noise


def verify(round_dir):
    root = round_dir.parents[1]
    cases = [json.loads(line) for line in (round_dir / "cases.jsonl").open(encoding="utf-8")]
    captures = json.loads((round_dir / "captures.json").read_text(encoding="utf-8"))["cases"]
    expected = json.loads((round_dir / "expected.json").read_text(encoding="utf-8"))
    assert {c["id"] for c in cases} == set(expected)
    assert {c["id"] for c in cases if c.get("live", True)} == set(captures)
    proc = subprocess.run(
        ["php", "harness/batch.php", "render"],
        cwd=root,
        input="".join(json.dumps(c) + "\n" for c in cases),
        text=True,
        capture_output=True,
        timeout=60,
        check=True,
    )
    rendered = {row["id"]: row for row in map(json.loads, proc.stdout.splitlines())}
    for case in cases:
        cid = case["id"]
        assert hashlib.sha256(case["source"].encode()).hexdigest() == case["source_sha256"], cid
        output = rendered[cid].get("output", rendered[cid].get("error")).strip()
        assert output == expected[cid], f"{cid}: want {expected[cid]!r}\n got {output!r}"
        if not case.get("live", True):
            continue
        capture = captures[cid]
        assert capture["source_sha256"] == case["source_sha256"], cid
        assert capture["saved_source_matches"] is True and capture["source"] == case["source"], cid
        assert capture["slug"] == case["slug"] and capture["page_id"] and capture["revision_id"] and capture["timestamp"], cid
        assert normalize_harness_noise(output) == normalize_harness_noise(capture["live_html"]), f"{cid}: live differs"
    print(f"PASS: {round_dir.name} {len(cases)}/{len(cases)}")

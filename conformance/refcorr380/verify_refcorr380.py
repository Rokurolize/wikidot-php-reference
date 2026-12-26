#!/usr/bin/env python3
"""Check the saved module registry at the caller-runtime boundary."""

from datetime import datetime
import hashlib
import json
from pathlib import Path
import re
import subprocess

HERE = Path(__file__).resolve().parent


def main():
    captures = json.loads((HERE / "captures.json").read_text())
    case = json.loads((HERE / "cases.jsonl").read_text())
    expected = json.loads((HERE / "expected.json").read_text())
    for record in captures["cases"].values():
        assert record["url"] == captures["provenance"]["site"] + "/" + record["slug"]
        assert record["page_id"].isdigit() and record["revision_id"] == 0
        assert datetime.fromisoformat(record["timestamp"]).tzinfo
        assert record["saved_source_matches"] and record["stable"]
        assert hashlib.sha256(record["source"].encode()).hexdigest() == record["source_sha256"]
    saved = captures["cases"][case["id"]]
    for field in ("source", "source_sha256", "slug", "page_id"):
        assert saved[field] == case[field]
    html = saved["live_html"]
    assert html.count("No such module") == 1
    assert "<em>Dh26Nonexistent</em>]] No such module" in html
    markers = re.findall(r"<p>DH[0-9]{2}</p>", html)
    assert markers == [f"<p>DH{i:02}</p>" for i in range(15)]
    boundary = "\n".join([*markers[:-1], html[html.index(markers[-1]):]])

    def render(row):
        result = subprocess.run(
            ["php", "harness/batch.php", "render"],
            cwd=HERE.parents[1],
            input=json.dumps(row) + "\n",
            text=True,
            capture_output=True,
            timeout=5,
            check=True,
        )
        return json.loads(result.stdout)["output"].strip()

    nameless = {key: value for key, value in case.items() if key != "slug"}
    assert render(nameless) == expected[case["id"]] == boundary
    # REFCORR391: the harness replays the recorded module output, so the render
    # now equals the whole saved page instead of only the parser's part of it.
    overrides = json.loads((HERE.parent / "superseded_overrides.json").read_text())["refcorr380"]
    output = render(case)
    assert output == overrides[case["id"]]["expected_html"] == html.strip()
    print("PASS REFCORR380, 14 runtime calls and one unknown control")


if __name__ == "__main__":
    main()

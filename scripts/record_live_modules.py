#!/usr/bin/env python3
"""Record what site-dependent modules printed on a captured page.

ListPages, RecentPosts, TagCloud and similar modules print the state of the live site, which the harness cannot compute. This script renders a capture's source, lines the result up with its live HTML, and stores the text live put in place of each remaining module marker in harness/live-modules/<slug>.json. harness/module-runtime.php replays it.

Everything outside the markers must already match the capture, so a rendering bug cannot be hidden in a recording.

Usage: python3 scripts/record_live_modules.py CAPTURES.json CASE_ID...
"""

import json
import re
import subprocess
import sys
from pathlib import Path
from urllib.parse import quote

ROOT = Path(__file__).resolve().parents[1]
OUT = ROOT / "harness" / "live-modules"
MARKER = re.compile(r'(þmodule "[^"]*"(?: \S* )?þ)')


def render(case, source):
    row = json.dumps({"id": "x", "source": source, "page": case["slug"]}) + "\n"
    proc = subprocess.run(["php", "harness/batch.php", "render"], cwd=ROOT, input=row, text=True, capture_output=True, check=True)
    return json.loads(proc.stdout)["output"]


def gap(marker):
    """Pattern for one module's output; the box prefix separates adjacent ListPages."""
    is_list = marker.lower().startswith('þmodule "listpages"')
    return r'(<div class="list-pages-box">.*?)' if is_list else r"(.*?)"


def record(case_id, case):
    path = OUT / (quote(case["slug"], safe="") + ".json")
    path.unlink(missing_ok=True)
    source = case["saved_source"] if case.get("saved_source_matches") is False else case["source"]
    pieces = MARKER.split(render(case, source).strip())
    markers = pieces[1::2]
    if not markers:
        return f"{case_id}: no module marker left"
    pattern = "".join(gap(p) if i % 2 else re.escape(p) for i, p in enumerate(pieces))
    match = re.fullmatch(pattern, case["live_html"].strip(), re.S)
    if match is None:
        return f"{case_id}: the page differs from its capture outside the modules; nothing recorded"
    record = {
        "url": case["url"],
        "page_id": case["page_id"],
        "revision_id": case["revision_id"],
        "timestamp": case["timestamp"],
        "modules": [{"marker": m, "output": o} for m, o in zip(markers, match.groups())],
    }
    OUT.mkdir(exist_ok=True)
    path.write_text(json.dumps(record, ensure_ascii=False, indent=1) + "\n", encoding="utf-8")
    return f"{case_id}: recorded {len(markers)} module(s)"


def main():
    captures = json.loads(Path(sys.argv[1]).read_text(encoding="utf-8"))
    cases = captures.get("cases", captures)
    for case_id in sys.argv[2:]:
        print(record(case_id, cases[case_id]))


if __name__ == "__main__":
    main()

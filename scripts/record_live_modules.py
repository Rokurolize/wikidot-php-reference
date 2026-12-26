#!/usr/bin/env python3
"""Record what site-dependent modules printed on a captured page.

ListPages, RecentPosts, TagCloud and similar modules print the state of the live site, which the harness cannot compute. This script renders a capture's source, lines the result up with its live HTML, and stores the text live put in place of each remaining module marker in harness/live-modules/<slug>.json. harness/module-runtime.php replays it.

Everything outside the markers must already match the capture, so a rendering bug cannot be hidden in a recording.

Usage: python3 scripts/record_live_modules.py CAPTURES.json CASE_ID...
"""

import json
import os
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
    proc = subprocess.run(["php", "harness/batch.php", "render"], cwd=ROOT, input=row, text=True, capture_output=True, check=True, env={**os.environ, "REF_KEEP_RATE_MARKER": "1"})
    return json.loads(proc.stdout)["output"]


def gap(marker):
    """Pattern for one module's output; a known opening tag separates it from its neighbours."""
    name = marker.split('"')[1].lower()
    box = {"listpages": "list-pages-box", "rate": "page-rate-widget-box"}.get(name)
    return rf'(<div class="{box}">.*?)' if box else r"(.*?)"


def record(case_id, case):
    path = OUT / (quote(case["slug"], safe="") + ".json")
    # Render without the recording being replaced, and keep it if this fails.
    previous = path.read_bytes() if path.exists() else None
    path.unlink(missing_ok=True)
    recording = message = None
    try:
        recording, message = build(case_id, case)
    finally:
        if recording is not None:
            OUT.mkdir(exist_ok=True)
            path.write_text(recording, encoding="utf-8")
        elif previous is not None:
            path.write_bytes(previous)
    return message


def build(case_id, case):
    source = case["saved_source"] if case.get("saved_source_matches") is False else case["source"]
    pieces = MARKER.split(render(case, source).strip())
    markers = pieces[1::2]
    if not markers:
        return None, f"{case_id}: no module marker left"
    pattern = "".join(gap(p) if i % 2 else re.escape(p) for i, p in enumerate(pieces))
    match = re.fullmatch(pattern, case["live_html"].strip(), re.S)
    if match is None:
        return None, f"{case_id}: the page differs from its capture outside the modules; nothing recorded"
    record = {
        # A capture straight from live_sandbox_harness.py has no revision yet.
        **{key: case[key] for key in ("url", "page_id", "revision_id", "timestamp") if key in case},
        "modules": [{"marker": m, "output": o} for m, o in zip(markers, match.groups())],
    }
    return json.dumps(record, ensure_ascii=False, indent=1) + "\n", f"{case_id}: recorded {len(markers)} module(s)"


def main():
    captures = json.loads(Path(sys.argv[1]).read_text(encoding="utf-8"))
    cases = captures.get("cases", captures)
    for case_id in sys.argv[2:]:
        print(record(case_id, cases[case_id]))


if __name__ == "__main__":
    main()

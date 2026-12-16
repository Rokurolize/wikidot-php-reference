#!/usr/bin/env python3
"""Replay the source-verified saved pages for REFCORR358, offline."""
import hashlib
import json
from pathlib import Path
import subprocess

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]


def main():
    cases = [json.loads(row) for row in (HERE / "cases.jsonl").read_text(encoding="utf-8").splitlines()]
    expected = json.loads((HERE / "expected.json").read_text(encoding="utf-8"))
    capture = json.loads((HERE / "captures.json").read_text(encoding="utf-8"))
    live = {r["id"]: r for r in capture["cases"]}
    ids = [c["id"] for c in cases]
    if (len(ids) != 116 or len(set(ids)) != len(ids) or len(capture["cases"]) != len(ids)
            or set(ids) != set(live) or set(ids) != set(expected)):
        raise SystemExit("Inconsistent REFCORR358 case IDs")
    for c in cases:
        row = live[c["id"]]
        digest = hashlib.sha256(c["source"].encode("utf-8")).hexdigest()
        if (digest != c["source_sha256"] or digest != row["source_sha256"]
                or c["source"] != row["source"] or c["slug"] != row["slug"]
                or row["saved_source_matches"] is not True):
            raise SystemExit(f"Invalid saved source for {c['id']}")

    # Preserve both sides of the context-dependent REFCORR95 observation.
    old = json.loads((HERE.parent / "refcorr95/captures.json").read_text(encoding="utf-8"))
    pin = old["cases"]["i2498-nested-tadv-bq-list"]
    whole = live["refcorr358-pwave01"]
    if (whole["slug"] != pin["pin"].split("@")[0]
            or whole["source"].count(pin["source"]) != 1
            or whole["live_html"].count(pin["live_html"]) != 1
            or pin["live_html"] not in live["refcorr358-ch02"]["live_html"]
            or pin["live_html"] in live["refcorr358-ch01"]["live_html"]):
        raise SystemExit("The archived p30 context no longer matches REFCORR95")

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
        if actual != expected[cid] or actual != live[cid]["live_html"]:
            raise SystemExit(f"{cid} differs from the saved page or expected.json\n"
                             f"live={live[cid]['live_html']!r}\ngot={actual!r}")
    print(f"REFCORR358 passed {len(ids)}/{len(ids)} saved pages")


if __name__ == "__main__":
    main()

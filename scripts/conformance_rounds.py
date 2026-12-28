"""Verify conformance rounds from their data.

A round is a directory conformance/<name>/ with cases.jsonl, expected.json and captures.json, and without a verify_*.py of its own. run_conformance.py renders the cases of many rounds in one PHP process and checks each case here:

- the source matches source_sha256;
- the render equals expected.json, or the entry in conformance/superseded_overrides.json;
- a page saved from a source with whitespace at its end is rendered from the trimmed text that Wikidot stored, where the capture or the override records it as saved_source;
- a captured source is the source of the case, and its recorded hashes are right;
- the render equals the live HTML of the capture. A case with "diverges": "<reason>" records a page that this repository deliberately renders otherwise. It needs a capture, and the two must differ.

Ids and hashes that Wikidot makes anew on each render are ignored where the recorded text comes from a live page. From round FIRST_STRICT_ROUND on, every case also needs a capture with full provenance, unless the case says "live": false.

Before FIRST_STRICT_ROUND, expected.json may hold HTML from before Tidy ran on every render. Such a pin is run through Tidy first.

conformance/predecessors.json names, for older rounds, the revision before the correction. `python3 scripts/run_conformance.py --replay` renders those rounds with that revision and compares the result with before-render.jsonl. Neither side of that comparison can change, so it is not part of a normal run.
"""

import hashlib
import json
import os
import subprocess
import sys
import tempfile
from pathlib import Path

from live_sandbox_harness import normalize_harness_noise

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / "conformance"))
from stage2_purify import purify_stage2_map  # noqa: E402

FIRST_STRICT_ROUND = 387
ROUND_FILES = ("cases.jsonl", "expected.json", "captures.json")


def discover_rounds(conformance):
    return [
        path.parent
        for path in sorted(conformance.glob("*/cases.jsonl"))
        if all((path.parent / name).is_file() for name in ROUND_FILES) and not any(path.parent.glob("verify_*.py"))
    ]


def read_jsonl(path):
    return [json.loads(line) for line in path.read_text(encoding="utf-8").split("\n") if line.strip()]


def read_json(path):
    return json.loads(path.read_text(encoding="utf-8"))


def read_captures(round_dir):
    """Return captures by case id. Rounds hold them as a map, as a list, or without the enclosing "cases"."""
    data = read_json(round_dir / "captures.json")
    data = data.get("cases", data)
    return {row["id"]: row for row in data} if isinstance(data, list) else data


def batch_input(key, case, capture, override=None):
    row = {name: case[name] for name in ("source", "tags", "users", "files", "private_sites") if name in case}
    row["source"] = (override or {}).get("saved_source") or capture.get("saved_source") or case["source"]
    return {"id": key, "page": case.get("page") or case.get("slug") or capture.get("slug") or "", **row}


def render(tree, rows, timeout):
    proc = subprocess.run(
        ["php", "harness/batch.php", "render"],
        cwd=tree,
        input="".join(json.dumps(row) + "\n" for row in rows),
        capture_output=True,
        text=True,
        timeout=timeout,
    )
    output = {}
    for line in proc.stdout.split("\n"):
        if line.strip():
            row = json.loads(line)
            output[row["id"]] = row.get("output", row.get("error", "")).strip()
    return output, proc.stderr.strip()


def sha256(text):
    return hashlib.sha256(text.encode("utf-8")).hexdigest()


def same_render(output, recorded):
    return output == recorded.strip() or normalize_harness_noise(output) == normalize_harness_noise(recorded)


def is_strict(round_name):
    number = round_name.removeprefix("refcorr")
    return not number.isdigit() or int(number) >= FIRST_STRICT_ROUND


def check_capture(case, capture, output, strict):
    if capture.get("source", case["source"]) != case["source"]:
        yield "captured source differs from the case"
    for field in ("source", "live_html"):
        recorded = capture.get(field + "_sha256")
        if recorded and isinstance(capture.get(field), str) and sha256(capture[field]) != recorded:
            yield f"wrong {field}_sha256 in the capture"
    same = isinstance(capture.get("live_html"), str) and same_render(output, capture["live_html"])
    if case.get("diverges"):
        if same:
            yield "the case says that it diverges, but the render equals live"
    elif isinstance(capture.get("live_html"), str) and not same:
        yield f"differs from live\n  live: {capture['live_html']!r}\n  got:  {output!r}"
    if strict:
        missing = [name for name in ("source", "live_html", "slug", "page_id", "revision_id", "timestamp") if not capture.get(name)]
        if capture.get("live_html") == "" and (case.get("diverges") or capture.get("empty_page") is True):
            missing.remove("live_html")  # The page came back empty.
        if missing:
            yield "the capture has no " + ", ".join(missing)
        if capture.get("saved_source_matches") is not True:
            yield "the capture does not confirm the saved source"


def check_case(case, capture, wanted, output, strict):
    """Yield every way in which one case is wrong."""
    if (strict or "source_sha256" in case) and sha256(case["source"]) != case.get("source_sha256"):
        yield "wrong source_sha256"
    if output is None:
        yield "no render"
        return
    # expected.json holds either the render itself or the live bytes, whose ids cannot be reproduced.
    from_live = wanted.strip() == str(capture.get("live_html", "")).strip()
    if output != wanted.strip() and not (from_live and same_render(output, wanted)):
        yield f"differs from expected\n  want: {wanted!r}\n  got:  {output!r}"
    if capture:
        yield from check_capture(case, capture, output, strict)
    elif strict and (case.get("live", True) or case.get("diverges")):
        yield "no capture"


def load_round(round_dir):
    cases = read_jsonl(round_dir / "cases.jsonl")
    expected = read_json(round_dir / "expected.json")
    captures = read_captures(round_dir)
    ids = [case["id"] for case in cases]
    if not ids or len(set(ids)) != len(ids) or set(ids) != set(expected):
        raise ValueError("cases.jsonl and expected.json must hold the same unique ids")
    if set(captures) - set(ids):
        raise ValueError(f"captures without a case: {sorted(set(captures) - set(ids))}")
    return cases, expected, captures


def verify_rounds(round_dirs, tree, timeout=120):
    """Render the cases of all given rounds in one PHP process. Return {round directory: (case count, failures)}."""
    overrides = read_json(tree / "conformance/superseded_overrides.json")
    loaded, results, rows = {}, {}, []
    for index, round_dir in enumerate(round_dirs):
        try:
            loaded[index] = load_round(round_dir)
        except (ValueError, KeyError) as error:
            results[round_dir] = (0, [f"unreadable round: {error}"])
            continue
        cases, _, captures = loaded[index]
        superseded = overrides.get(round_dir.name, {})
        rows += [batch_input(f"{index}:{case['id']}", case, captures.get(case["id"], {}), superseded.get(case["id"])) for case in cases]
    output, stderr = render(tree, rows, timeout)
    raw_pins = {
        f"{index}:{cid}": html
        for index, (_, expected, _) in loaded.items()
        if not is_strict(round_dirs[index].name)
        for cid, html in expected.items()
        if output.get(f"{index}:{cid}") != html.strip()
    }
    purified = purify_stage2_map(tree, raw_pins)
    for index, (cases, expected, captures) in loaded.items():
        name = round_dirs[index].name
        superseded = overrides.get(name, {})
        for cid in expected:
            if purified.get(f"{index}:{cid}") == output.get(f"{index}:{cid}", ""):
                expected[cid] = purified[f"{index}:{cid}"]
        failures = [f"override for an unknown case: {cid}" for cid in superseded if cid not in expected]
        for case in cases:
            cid = case["id"]
            wanted = superseded.get(cid, {}).get("expected_html", expected[cid])
            for problem in check_case(case, captures.get(cid, {}), wanted, output.get(f"{index}:{cid}"), is_strict(name)):
                failures.append(f"{cid}: {problem}")
        results[round_dirs[index]] = (len(cases), failures + ([stderr] if failures and stderr else []))
    return results


def replay_round(round_dir, repo, entry, timeout=120):
    """Render a round with the parser from before its correction. Return the failures."""
    cases, expected, captures = load_round(round_dir)
    with tempfile.TemporaryDirectory() as directory:
        tree = Path(directory)
        archive = subprocess.run(
            ["git", "archive", entry["revision"], "text-wiki", "wikidot-root", "harness"], cwd=repo, capture_output=True, check=True
        ).stdout
        subprocess.run(["tar", "-xf", "-"], cwd=tree, input=archive, check=True)
        failures = [
            f"{frozen} is not {target} of {entry['revision']}"
            for frozen, target in entry["files"].items()
            if (round_dir / frozen).read_bytes() != (tree / target).read_bytes()
        ]
        output, _ = render(tree, [batch_input(case["id"], case, captures.get(case["id"], {})) for case in cases], timeout)
    recorded = round_dir / "before-render.jsonl"
    if recorded.is_file():
        for row in read_jsonl(recorded):
            if not same_render(output.get(row["id"], ""), row.get("output", row.get("error", ""))):
                failures.append(f"{row['id']}: the predecessor no longer renders as recorded")
    for case in cases:
        if case.get("role") == "correction" and same_render(output.get(case["id"], ""), expected[case["id"]]):
            failures.append(f"{case['id']}: a correction, but the predecessor already renders it as expected")
    return failures

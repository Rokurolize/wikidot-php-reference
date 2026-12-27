#!/usr/bin/env python3
"""Find conformance rounds by the wikitext construct they exercise or the source file they changed.

    python3 scripts/conformance_index.py                          # constructs, with the number of rounds for each
    python3 scripts/conformance_index.py table                    # rounds about tables, closest first
    python3 scripts/conformance_index.py table blockquote         # rounds about both
    python3 scripts/conformance_index.py --file Stage2Purifier    # rounds that changed a source file
    python3 scripts/conformance_index.py --round refcorr340 --json -
    python3 scripts/conformance_index.py --check

The index is computed from the repository on each run and never stored, so it cannot fall behind. A construct is the name of a parse rule in lower case. A round is about a construct if one of its cases yields a token of that rule or has a block tag of that name, or if the round changed the rule's file. The changed files are those of the merge that added the round.
"""

import argparse
import collections
import json
import re
import subprocess
import sys
from pathlib import Path

from conformance_rounds import read_json, read_jsonl

REPO = Path(__file__).resolve().parents[1]
RULE_FILE = re.compile(r"text-wiki/Text/Wiki/(?:Parse/Default|Render/Xhtml)/(\w+)\.php")
MAX_CHANGE = 30
BLOCK_TAG = re.compile(r"\[\[/?\s*([a-z]+)", re.IGNORECASE)


def changed_files(repo):
    """Map each conformance directory to the source files that changed in the first-parent commit that added it.

    A commit that changes more than MAX_CHANGE files imported the parser and corrected nothing.
    """
    log = subprocess.run(
        ["git", "log", "--first-parent", "-m", "--reverse", "--name-status", "--format=format:@", "--", "conformance", "text-wiki", "wikidot-root"],
        cwd=repo, capture_output=True, text=True, check=True,
    ).stdout
    changed = {}
    for commit in log.split("@\n"):
        added, sources = set(), []
        for line in commit.split("\n"):
            status, _, path = line.partition("\t")
            if path.startswith("conformance/"):
                if status == "A" and path.count("/") > 1:
                    added.add(path.split("/")[1])
            elif path:
                sources.append(path.split("\t")[-1])
        for name in added:
            changed.setdefault(name, sorted(sources) if len(sources) <= MAX_CHANGE else [])
    return changed


def rules_by_case(repo, cases):
    """Map each case id to the rules that produced its tokens."""
    proc = subprocess.run(
        ["php", "harness/batch.php", "tokens"], cwd=repo, input="".join(json.dumps(case) + "\n" for case in cases), capture_output=True, text=True, check=True
    )
    rows = map(json.loads, filter(None, proc.stdout.split("\n")))
    return {row["id"]: {token[0].lower() for token in json.loads(row.get("output") or "{}").values()} for row in rows}


def build(repo):
    """Return {round: {title, cases, constructs, changed_constructs, files, superseded}}."""
    conformance = repo / "conformance"
    known = {path.stem.lower() for path in (repo / "text-wiki/Text/Wiki/Parse/Default").glob("*.php")}
    changed = changed_files(repo)
    overrides = read_json(conformance / "superseded_overrides.json")
    cases = {}
    for directory in sorted(path for path in conformance.iterdir() if path.is_dir()):
        path = directory / "cases.jsonl"
        cases[directory.name] = read_jsonl(path) if path.is_file() else []
    batch = [
        {**{field: case[field] for field in ("source", "tags", "users", "files") if field in case}, "id": f"{name}\n{number}"}
        for name, rows in cases.items()
        for number, case in enumerate(rows)
    ]
    rules = rules_by_case(repo, batch)
    index = {}
    for name, rows in cases.items():
        counts = collections.Counter()
        for number, case in enumerate(rows):
            tags = {tag.lower() for tag in BLOCK_TAG.findall(case["source"])}
            counts.update((rules[f"{name}\n{number}"] | tags) & known)
        docs = sorted((conformance / name).glob("CORRECTION-*.md"))
        title = docs[0].read_text(encoding="utf-8").split("\n")[0].lstrip("# ") if docs else name
        files = changed.get(name, [])
        index[name] = {
            "title": title,
            "case_ids": [case["id"] for case in rows],
            "constructs": dict(counts.most_common()),
            "changed_constructs": sorted({match[1].lower() for match in map(RULE_FILE.match, files) if match}),
            "files": files,
            "superseded": {cid: row["superseded_by"] for cid, row in overrides.get(name, {}).items()},
        }
    return index


def relevance(entry, constructs):
    """How much a round is about all the given constructs. 0 means not at all."""
    scores = [
        (construct in entry["changed_constructs"]) + entry["constructs"].get(construct, 0) / max(1, len(entry["case_ids"]))
        for construct in constructs
    ]
    return min(scores, default=1)


def query(index, constructs=(), file=None, round_name=None):
    found = [
        (name, entry)
        for name, entry in index.items()
        if relevance(entry, constructs) > 0
        and (file is None or any(file.lower() in path.lower() for path in entry["files"]))
        and (round_name is None or name == round_name)
    ]
    return sorted(found, key=lambda item: -relevance(item[1], constructs))


def check(index):
    """Return the broken links between rounds."""
    problems = []
    overrides = read_json(REPO / "conformance/superseded_overrides.json")
    for name in overrides:
        if name not in index and name.removeprefix("refcorr").isdigit():
            problems.append(f"superseded_overrides.json: no such round: {name}")
    for name in read_json(REPO / "conformance/predecessors.json"):
        if name not in index:
            problems.append(f"predecessors.json: no such round: {name}")
    for name, entry in index.items():
        for cid, by in entry["superseded"].items():
            if entry["case_ids"] and cid not in entry["case_ids"]:
                problems.append(f"{name}: override for an unknown case: {cid}")
            if by.lower() not in index:
                problems.append(f"{name}: {cid} is superseded by an unknown round: {by}")
    return problems


def main():
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    parser.add_argument("constructs", nargs="*", type=str.lower)
    parser.add_argument("--file", help="part of the path of a source file")
    parser.add_argument("--round", dest="round_name")
    parser.add_argument("--limit", type=int, default=40)
    parser.add_argument("--json", action="store_true", help="print the full entries")
    parser.add_argument("--check", action="store_true", help="fail if a link between rounds is broken")
    args = parser.parse_args()

    index = build(REPO)
    if args.check:
        problems = check(index)
        print("\n".join(problems) or f"OK: {len(index)} rounds")
        return 1 if problems else 0
    if not (args.constructs or args.file or args.round_name):
        rounds, changes = collections.Counter(), collections.Counter()
        for entry in index.values():
            rounds.update(set(entry["constructs"]))
            changes.update(entry["changed_constructs"])
        for construct in sorted(rounds | changes, key=lambda name: (-changes[name], -rounds[name])):
            print(f"{construct:20} changed by {changes[construct]:3} rounds, exercised by {rounds[construct]:3}")
        return 0
    found = query(index, args.constructs, args.file, args.round_name)
    if args.json:
        print(json.dumps(dict(found), indent=2, ensure_ascii=False))
        return 0
    for name, entry in found[: args.limit]:
        used = ", ".join(f"{construct} {entry['constructs'].get(construct, 0)}/{len(entry['case_ids'])}" for construct in args.constructs)
        superseded = f"; {len(entry['superseded'])} superseded" if entry["superseded"] else ""
        print(f"{name:14} {entry['title'][:110]}\n{'':14} {used or str(len(entry['case_ids'])) + ' cases'}{superseded}; changed: {', '.join(entry['changed_constructs']) or '-'}")
    print(f"{len(found)} rounds" + (f", {args.limit} shown" if len(found) > args.limit else ""))
    return 0


if __name__ == "__main__":
    sys.exit(main())

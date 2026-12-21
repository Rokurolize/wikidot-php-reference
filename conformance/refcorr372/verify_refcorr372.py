#!/usr/bin/env python3
"""Offline conformance verifier for REFCORR372 (Module/Module654 empty-body nesting)."""
import hashlib
import json
import subprocess
import sys
from pathlib import Path

HERE = Path(__file__).resolve().parent
REPO = HERE.parent.parent
sys.path.insert(0, str(HERE.parent))
from replay_predecessor import replay_predecessor

BEFORE_REV = "ad9ac6422cbb9b4c9284b53a86a981226ed154e5"
BEFORE_MAP = {
    "Module.php.before-refcorr372": "text-wiki/Text/Wiki/Parse/Default/Module.php",
    "Module654.php.before-refcorr372": "text-wiki/Text/Wiki/Parse/Default/Module654.php",
}


def run_batch(root: Path, cases: list[dict]) -> dict[str, str]:
    payload = "\n".join(
        json.dumps({"id": c["id"], "source": c["source"], "page": c["page"]}, ensure_ascii=False)
        for c in cases
    ) + "\n"
    proc = subprocess.run(
        ["php", str(root / "harness" / "batch.php"), "render"],
        input=payload,
        text=True,
        capture_output=True,
        cwd=root,
        check=True,
    )
    return {
        rec["id"]: rec["output"].strip()
        for line in proc.stdout.splitlines()
        if line.strip()
        for rec in [json.loads(line)]
    }


def main() -> int:
    cases = [
        json.loads(line)
        for line in (HERE / "cases.jsonl").read_text(encoding="utf-8").splitlines()
        if line.strip()
    ]
    expected = json.loads((HERE / "expected.json").read_text(encoding="utf-8"))
    captures = json.loads((HERE / "captures.json").read_text(encoding="utf-8"))
    cap_by_id = {c["id"]: c for c in captures["cases"]}
    after = {
        rec["id"]: rec["output"]
        for line in (HERE / "after-render.jsonl").read_text(encoding="utf-8").splitlines()
        if line.strip()
        for rec in [json.loads(line)]
    }
    before = {
        rec["id"]: rec["output"]
        for line in (HERE / "before-render.jsonl").read_text(encoding="utf-8").splitlines()
        if line.strip()
        for rec in [json.loads(line)]
    }

    for c in cases:
        cid = c["id"]
        sha = hashlib.sha256(c["source"].encode("utf-8")).hexdigest()
        if sha != c["source_sha256"]:
            print(f"FAIL: {cid}: source_sha256 mismatch", file=sys.stderr)
            return 1
        if not cap_by_id[cid].get("saved_source_matches"):
            print(f"FAIL: {cid}: saved_source_matches is not True", file=sys.stderr)
            return 1

    actual = run_batch(REPO, cases)
    before_actual = replay_predecessor(HERE, BEFORE_REV, BEFORE_MAP, run_batch, cases)

    failures = []
    for c in cases:
        cid = c["id"]
        got = actual[cid]
        exp = expected[cid].strip()
        live = cap_by_id[cid]["live_html"].strip()
        if got != exp:
            failures.append((cid, "expected.json", exp, got))
        elif got != after[cid]:
            failures.append((cid, "after-render.jsonl", after[cid], got))
        elif got != live:
            failures.append((cid, "live_html", live, got))
        if before_actual[cid] != before[cid]:
            failures.append((cid, "before-render.jsonl", before[cid], before_actual[cid]))
        elif before_actual[cid] == exp:
            failures.append((cid, "did-not-move", exp, before_actual[cid]))

    if failures:
        for cid, kind, want, got in failures:
            print(f"FAIL: {cid}: {kind} mismatch\n  want: {want!r}\n  got:  {got!r}", file=sys.stderr)
        return 1

    print(f"REFCORR372: {len(cases)}/{len(cases)} passed (before-render replay verified)")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())

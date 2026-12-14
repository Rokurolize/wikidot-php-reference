#!/usr/bin/env python3
"""Verify REFCORR125: Wave 40 Batch A live-parity fixes for issues #194-#198.

Offline verifier (zero live HTTP calls): validates captures.json provenance,
cases.jsonl SHA-256 pins, expected.json byte-exact renders against the current
tree, after-render.jsonl consistency, and before-render.jsonl replay via
temporary restoration of all 8 *.before-refcorr125 snapshots.
"""
import hashlib
import json
import shutil
import subprocess
import sys
import tempfile
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]

BEFORE_MAP = {
    "Strong.php.before-refcorr125": "text-wiki/Text/Wiki/Parse/Default/Strong.php",
    "Emphasis.php.before-refcorr125": "text-wiki/Text/Wiki/Parse/Default/Emphasis.php",
    "Underline.php.before-refcorr125": "text-wiki/Text/Wiki/Parse/Default/Underline.php",
    "Strikethrough.php.before-refcorr125": "text-wiki/Text/Wiki/Parse/Default/Strikethrough.php",
    "Superscript.php.before-refcorr125": "text-wiki/Text/Wiki/Parse/Default/Superscript.php",
    "Subscript.php.before-refcorr125": "text-wiki/Text/Wiki/Parse/Default/Subscript.php",
    "Tt.php.before-refcorr125": "text-wiki/Text/Wiki/Parse/Default/Tt.php",
    "Anchor.php.before-refcorr125": "text-wiki/Text/Wiki/Parse/Default/Anchor.php",
}


def sha256(text: str) -> str:
    return hashlib.sha256(text.encode("utf-8")).hexdigest()


def run_batch(repo_root: Path, cases: list[dict]) -> dict[str, str]:
    payload = "".join(
        json.dumps({"id": c["id"], "source": c["source"]}, ensure_ascii=False) + "\n"
        for c in cases
    )
    proc = subprocess.run(
        ["php", str(repo_root / "harness" / "batch.php"), "render"],
        input=payload,
        text=True,
        capture_output=True,
        cwd=repo_root,
        timeout=60,
        check=True,
    )
    out = {}
    for line in proc.stdout.splitlines():
        if line.strip():
            row = json.loads(line)
            out[row["id"]] = row.get("output", "").strip()
    return out


def load_superseded_overrides(suite: str) -> dict[str, str]:
    """Return {case_id: expected_html} from conformance/superseded_overrides.json."""
    data = json.loads(
        (HERE.parent / "superseded_overrides.json").read_text(encoding="utf-8")
    )
    return {
        case_id: entry["expected_html"]
        for case_id, entry in data.get(suite, {}).items()
    }


def main() -> int:
    captures = json.loads((HERE / "captures.json").read_text(encoding="utf-8"))
    prov = captures.get("provenance", {})
    assert prov.get("round") == "REFCORR125", f"unexpected round: {prov.get('round')}"
    assert prov.get("saved_source_matches") is True

    cases = [
        json.loads(line)
        for line in (HERE / "cases.jsonl").read_text(encoding="utf-8").splitlines()
        if line.strip()
    ]
    expected = json.loads((HERE / "expected.json").read_text(encoding="utf-8"))
    after_rec = {
        json.loads(l)["id"]: json.loads(l)["output"]
        for l in (HERE / "after-render.jsonl").read_text(encoding="utf-8").splitlines()
        if l.strip()
    }
    before_rec = {
        json.loads(l)["id"]: json.loads(l)["output"]
        for l in (HERE / "before-render.jsonl").read_text(encoding="utf-8").splitlines()
        if l.strip()
    }

    failures = []
    for c in cases:
        cid = c["id"]
        if sha256(c["source"]) != c["source_sha256"]:
            failures.append(f"{cid}: source_sha256 mismatch")
        cap = captures["cases"].get(cid)
        if not cap or cap["source"] != c["source"]:
            failures.append(f"{cid}: captures.json mismatch")

    superseded_refcorr336 = load_superseded_overrides(HERE.name)
    actual = run_batch(ROOT, cases)
    for c in cases:
        cid = c["id"]
        got = actual.get(cid)
        want = superseded_refcorr336.get(cid, expected[cid])
        if got != want:
            failures.append(f"{cid}: current render mismatch\n  want: {want!r}\n  got:  {got!r}")
        if got != superseded_refcorr336.get(cid, after_rec.get(cid)):
            failures.append(f"{cid}: after-render.jsonl mismatch")

    with tempfile.TemporaryDirectory() as td:
        tmp = Path(td) / "repo"
        shutil.copytree(ROOT / "text-wiki", tmp / "text-wiki")
        shutil.copytree(ROOT / "wikidot-root", tmp / "wikidot-root")
        shutil.copytree(ROOT / "harness", tmp / "harness")
        for src_name, rel_dst in BEFORE_MAP.items():
            src_file = HERE / src_name
            assert src_file.is_file(), f"missing {src_file}"
            shutil.copy2(src_file, tmp / rel_dst)
        before_actual = run_batch(tmp, cases)

    corrections = 0
    controls = 0
    for c in cases:
        cid = c["id"]
        b_got = before_actual.get(cid)
        if b_got != before_rec.get(cid):
            failures.append(f"{cid}: before-render replay mismatch\n  rec: {before_rec.get(cid)!r}\n  got: {b_got!r}")
        if c["role"] == "correction":
            corrections += 1
            if b_got == expected[cid]:
                failures.append(f"{cid}: correction did not move")
        else:
            controls += 1
            if b_got != expected[cid]:
                failures.append(f"{cid}: control moved")

    if failures:
        for msg in failures:
            print("FAIL:", msg, file=sys.stderr)
        return 1

    print(
        f"PASS: REFCORR125 verified {len(cases)}/{len(cases)} cases "
        f"({corrections} corrections across #194-#198 + {controls} controls; "
        f"before-render replay 100% matched)."
    )
    return 0


if __name__ == "__main__":
    raise SystemExit(main())

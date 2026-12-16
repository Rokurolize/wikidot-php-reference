#!/usr/bin/env python3
"""Verify REFCORR158: Wave 50 Slot 4 live-parity fixes for issues #306, #307, #309 (+ Size half of #311).

Offline verifier (zero live HTTP calls): validates captures.json provenance,
cases.jsonl SHA-256 pins, expected.json byte-exact renders against the current
tree, after-render.jsonl consistency, and before-render.jsonl replay via
an isolated archive of the original parser and its matching renderer.
"""
import hashlib
import json
import subprocess
import sys
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]

sys.path.insert(0, str(HERE.parent))
from replay_predecessor import replay_predecessor

BEFORE_MAP = {
    "Anchor.php.before-refcorr158": "text-wiki/Text/Wiki/Parse/Default/Anchor.php",
    "Size.php.before-refcorr158": "text-wiki/Text/Wiki/Parse/Default/Size.php",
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


def main() -> int:
    captures = json.loads((HERE / "captures.json").read_text(encoding="utf-8"))
    prov = captures.get("provenance", {})
    assert prov.get("round") == "REFCORR158", f"unexpected round: {prov.get('round')}"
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

    # Preserve the historical movement check against both original records.
    # Only the current renderer uses the live-backed replacement.
    ledger = json.loads((HERE.parent / "superseded_overrides.json").read_text(encoding="utf-8"))
    overrides = {cid: row["expected_html"] for cid, row in ledger[HERE.name].items()}
    actual = run_batch(ROOT, cases)
    for c in cases:
        cid = c["id"]
        if expected[cid] != after_rec.get(cid):
            failures.append(f"{cid}: after-render.jsonl mismatch")
        want = overrides.get(cid, expected[cid])
        if actual.get(cid) != want:
            failures.append(
                f"{cid}: current render mismatch\n  want: {want!r}\n  got: {actual.get(cid)!r}"
            )

    before_actual = replay_predecessor(
        HERE, "8a3920f92cb7850879e842120eaec65d10cf1845", BEFORE_MAP, run_batch, cases,
    )

    corrections = 0
    variations = 0
    controls = 0
    for c in cases:
        cid = c["id"]
        b_got = before_actual.get(cid)
        if b_got != before_rec.get(cid):
            failures.append(
                f"{cid}: before-render replay mismatch\n  rec: {before_rec.get(cid)!r}\n  got: {b_got!r}"
            )
        if c["role"] == "correction":
            corrections += 1
            if b_got == expected[cid]:
                failures.append(f"{cid}: correction did not move")
        elif c["role"] == "variation":
            variations += 1
            if b_got == expected[cid]:
                failures.append(f"{cid}: variation did not move")
        else:
            controls += 1
            if b_got != expected[cid]:
                failures.append(f"{cid}: control moved")

    if failures:
        for msg in failures:
            print("FAIL:", msg, file=sys.stderr)
        return 1

    print(
        f"PASS: REFCORR158 verified {len(cases)}/{len(cases)} cases "
        f"({corrections} corrections + {variations} variations for #306/#307/#309/#311 + {controls} controls; "
        f"before-render replay 100% matched)."
    )
    return 0


if __name__ == "__main__":
    raise SystemExit(main())

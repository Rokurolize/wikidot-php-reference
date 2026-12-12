#!/usr/bin/env python3
"""Verify REFCORR128: Wave 40 Slot 5 live-parity fixes for issues #204-#207.

Offline verifier (zero live HTTP calls): validates captures.json provenance,
cases.jsonl SHA-256 pins, expected.json byte-exact renders against the current
tree, after-render.jsonl consistency, and before-render.jsonl replay via
temporary restoration of all 4 *.before-refcorr128 snapshots.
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
    "Gallery.parse.php.before-refcorr128": "text-wiki/Text/Wiki/Parse/Default/Gallery.php",
    "Gallery.render.php.before-refcorr128": "text-wiki/Text/Wiki/Render/Xhtml/Gallery.php",
    "Footnoteblock.php.before-refcorr128": "text-wiki/Text/Wiki/Parse/Default/Footnoteblock.php",
    "Heading.php.before-refcorr128": "text-wiki/Text/Wiki/Parse/Default/Heading.php",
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
    assert prov.get("round") == "REFCORR128", f"unexpected round: {prov.get('round')}"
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

    actual = run_batch(ROOT, cases)
    # REFCORR194 (#431) addendum: live Wikidot saved pages (including `w39-s8-22`,
    # `w75-s7-min-05`, `w75-s7-min-11`, `w76-s4-c01..c05`) confirm numbered
    # whitespace-only heading lines emit `<hN id="tocN"></h1>` in the body.
    # Keep expected.json and after-render.jsonl untouched as historical provenance.
    superseded_refcorr194 = {
        "i207-empty-heading-toc": expected["i207-empty-heading-toc"].replace(
            '<h1><span>Unnumbered</span></h1>\n<h2 id="toc2">',
            '<h1><span>Unnumbered</span></h1>\n<h1 id="toc1"></h1>\n<h2 id="toc2">',
        ),
        "i207-empty-h2-shifts-toc": expected["i207-empty-h2-shifts-toc"].replace(
            '</table>\n<h3 id="toc1">',
            '</table>\n<h2 id="toc0"></h2>\n<h3 id="toc1">',
        ),
        "i207-ctrl-empty-h2-alone": '<h2 id="toc0"></h2>',
    }
    for c in cases:
        cid = c["id"]
        got = actual.get(cid)
        want_cur = superseded_refcorr194.get(cid, expected[cid])
        if got != want_cur:
            failures.append(f"{cid}: current render mismatch\n  want: {want_cur!r}\n  got:  {got!r}")
        if got != superseded_refcorr194.get(cid, after_rec.get(cid)):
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
        f"PASS: REFCORR128 verified {len(cases)}/{len(cases)} cases "
        f"({corrections} corrections across #204-#207 + {controls} controls; "
        f"before-render replay 100% matched)."
    )
    return 0


if __name__ == "__main__":
    raise SystemExit(main())

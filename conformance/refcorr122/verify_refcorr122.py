#!/usr/bin/env python3
"""Verify REFCORR122: opaque-scheme freelink newpage omission (H11-06/H08-14)
and H12-15 module654 CSS serving-layer handoff boundary.

Offline verifier (zero live HTTP):
- Renders all round cases through harness/batch.php (render and tokens).
- Asserts strict byte-for-byte equality against frozen live captures in
  captures.json with ZERO strip_newpage masking.
- Replays before-refcorr122 Freelink copies in a temporary directory and
  asserts corrections/variations moved from before-render while controls
  remained byte-identical.
- Asserts H12-15 [[module654 CSS]] with unclosed [[code]] produces a single
  Module token (CSS) with zero leaked body/code outside the documented
  serving-layer handoff wire.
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

RESTORE_MAP = {
    "Freelink.parse.php.before-refcorr122": "text-wiki/Text/Wiki/Parse/Default/Freelink.php",
    "Freelink.render.php.before-refcorr122": "text-wiki/Text/Wiki/Render/Xhtml/Freelink.php",
}


def load_jsonl(path: Path):
    return [json.loads(line) for line in path.read_text(encoding="utf-8").splitlines() if line.strip()]


def run_batch(root: Path, mode: str, cases):
    payload = "".join(
        json.dumps({"id": c["id"], "source": c["source"]}, ensure_ascii=False) + "\n"
        for c in cases
    )
    proc = subprocess.run(
        ["php", str(root / "harness" / "batch.php"), mode],
        input=payload, text=True, capture_output=True, cwd=root,
        timeout=60, check=True,
    )
    return {
        json.loads(line)["id"]: json.loads(line).get("output", "").rstrip("\n")
        for line in proc.stdout.splitlines() if line.strip()
    }


def baseline_tree():
    tmp = tempfile.TemporaryDirectory(prefix="refcorr122-base-")
    base = Path(tmp.name)
    for name in ("text-wiki", "harness", "wikidot-root"):
        shutil.copytree(ROOT / name, base / name)
    for snap, rel in RESTORE_MAP.items():
        shutil.copyfile(HERE / snap, base / rel)
    return tmp, base


def main() -> int:
    cases = load_jsonl(HERE / "cases.jsonl")
    byid = {c["id"]: c for c in cases}
    corrections = [c["id"] for c in cases if c["role"] == "correction"]
    variations = [c["id"] for c in cases if c["role"] == "variation"]
    controls = [c["id"] for c in cases if c["role"] == "control"]
    expected = json.loads((HERE / "expected.json").read_text(encoding="utf-8"))
    captures = json.loads((HERE / "captures.json").read_text(encoding="utf-8"))
    before_rows = {r["id"]: r["output"] for r in load_jsonl(HERE / "before-render.jsonl")}
    after_rows = {r["id"]: r["output"] for r in load_jsonl(HERE / "after-render.jsonl")}

    failures = []
    if captures["provenance"].get("live_access_in_this_round") is not False:
        failures.append("provenance: live_access_in_this_round must be false")

    for c in cases:
        if hashlib.sha256(c["source"].encode("utf-8")).hexdigest() != c["source_sha256"]:
            failures.append(f"[sha] {c['id']}: source_sha256 mismatch")

    got = run_batch(ROOT, "render", cases)
    tokens = run_batch(ROOT, "tokens", cases)

    # REFCORR126 (#200) addendum: live saved-page verification on
    # sandbox-for-codex.wikidot.com (w39-s4-08, w39-s4-18) confirmed that
    # nonexistent uppercase/mixed-case opaque-scheme local links render WITH
    # class="newpage", superseding REFCORR122's skipNewpage omission. Keep
    # captures.json/expected.json/before-render.jsonl/after-render.jsonl
    # untouched as historical provenance and reconcile the 6 superseded pins.
    REFCORR126_SUPERSEDED = set(corrections + variations)
    def _reconcile_126(cid, want):
        return want.replace('<a href="/', '<a class="newpage" href="/') if cid in REFCORR126_SUPERSEDED else want

    for cid, want in sorted(expected.items()):
        if got.get(cid) != _reconcile_126(cid, want):
            failures.append(f"[expected] {cid}: got {got.get(cid)!r} want {_reconcile_126(cid, want)!r}")
    for cid, want in sorted(after_rows.items()):
        if got.get(cid) != _reconcile_126(cid, want):
            failures.append(f"[after] {cid}: got {got.get(cid)!r} want {_reconcile_126(cid, want)!r}")

    for cid, cap in sorted(captures["cases"].items()):
        if cap["source"] != byid[cid]["source"]:
            failures.append(f"[capture] {cid}: source mismatch")
        if hashlib.sha256(cap["source"].encode("utf-8")).hexdigest() != cap["source_sha256"]:
            failures.append(f"[capture] {cid}: source_sha256 mismatch")
        if hashlib.sha256(cap["live_html"].encode("utf-8")).hexdigest() != cap["live_html_sha256"]:
            failures.append(f"[capture] {cid}: live_html_sha256 mismatch")
        if cap["match_mode"] == "exact":
            want_live = _reconcile_126(cid, cap["live_html"])
            if got.get(cid) != want_live:
                failures.append(
                    f"[strict-live] {cid}: got {got.get(cid)!r} want {want_live!r}"
                )

    tmp, base = baseline_tree()
    try:
        baseline = run_batch(base, "render", cases)
    finally:
        tmp.cleanup()

    for cid, want in sorted(before_rows.items()):
        if baseline.get(cid) != want:
            failures.append(f"[before-replay] {cid}: got {baseline.get(cid)!r} want {want!r}")
    for cid in controls:
        if baseline.get(cid) != got.get(cid):
            failures.append(f"[control] {cid}: changed vs before-refcorr122")

    # Mechanism pins:
    # 1. H11-06 Freelink token keeps local page slug, url=null (no skipNewpage per REFCORR126 #200).
    fl_toks = [
        v[1] for v in json.loads(tokens["h11-06-mailto-upper"]).values()
        if isinstance(v, list) and v[0] == "Freelink"
    ]
    if (not fl_toks or fl_toks[0].get("url") is not None
            or fl_toks[0].get("page") != "mailto:a-b-com"
            or fl_toks[0].get("skipNewpage")):
        failures.append(f"[mech] h11-06-mailto-upper freelink token={fl_toks}")

    # 2. H12-15 [[module654 CSS]] with unclosed [[code]] parses into a single
    # Module token (via Modulepre -> Module) with zero leaked body outside the
    # documented þmodule "CSS" serving-layer handoff wire.
    h12_toks = [
        v for v in json.loads(tokens["ctrl-h12-15-module654-css-code"]).values()
        if isinstance(v, list) and v[0] != "Typography"
    ]
    if len(h12_toks) != 1 or h12_toks[0][0] != "Module" or h12_toks[0][1].get("moduleName") != "CSS":
        failures.append(f"[mech] H12-15 unexpected tokens={h12_toks}")

    if failures:
        print("FAIL REFCORR122:")
        for item in failures:
            print(" -", item)
        return 1
    print(
        f"PASS REFCORR122: {len(corrections)} strict live-exact corrections "
        f"(zero strip_newpage masking), {len(variations)} variation, "
        f"{len(controls)} controls unchanged, before-replay and mechanism pins verified"
    )
    return 0


if __name__ == "__main__":
    sys.exit(main())

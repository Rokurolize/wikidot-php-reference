#!/usr/bin/env python3
"""Verify REFCORR386: a scored [[a_]] closer discards the indentation of the next line.

Offline verifier (zero live HTTP calls). Page `wpr-bh-261225-span01` (page 1470395763,
revision 1549239037, 2026-12-25T15:50:57Z) proves on live that a scored anchor drops
the horizontal indentation that follows its trailing line break, exactly as [[span_]]
does (Span.php already behaved this way):

    B1pre\\n[[a_ href="#b1"]]B1x[[/a]]\\n  B1post
        -> <p>B1pre<a href="#b1">B1x</a>B1post</p>
    B3pre \\n[[a_ href="#b3"]]B3x[[/a]]\\n B3post
        -> <p>B3pre <a href="#b3">B3x</a>B3post</p>
    B4pre\\n[[a_ href="#b4"]]B4x[[/a]]\\n  [[div]]\\nB4d\\n[[/div]]
        -> B4pre<a href="#b4">B4x</a>\\n<div>\\n<p>B4d</p>\\n</div>

Before the fix Anchorlink.php consumed only the line breaks and left the indentation,
rendering `</a> B1post`, `</a> B3post` and `</a><br />\\n<div>`. The whitespace-only
line in B2 is not indentation and is unchanged.

Pages `wpr-bh-261225-span02`..`04` are live controls for the Span rule (tag grammar,
image and late-rule constructs, mixed nesting and block contexts); every span block on
all four pages rendered identically before and after the fix. The v-cases are minimal
inputs whose expected output is the captured in-page fragment of page 1 between its
`<hr />` separators.

Provenance notes:
  - Page 1 was submitted with six tabs. ViewSourceModule displays a line-leading tab as
    four spaces (five lines), so the submitted text does not read back byte-identical.
    `source` is the ViewSource read-back text; `submitted_source` is kept beside it and
    both are rendered and required to equal `live_html`.
  - Page 3 carries a [[html]] block whose iframe src ends in a page-dependent token
    (live -1729774043669770633, harness stub -926650517174250593). Only that token is
    normalised for page 3; `expected.json` holds the harness form.
"""

import hashlib
import json
import re
import subprocess
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]

P1 = "refcorr386-p1-scored-anchor-trail-indent"
P3 = "refcorr386-p3-span-image-late-rules"
HTML_TOKEN_RE = re.compile(r'src="[^"]*/html/([0-9a-f]{40})-\d+"')


def norm_html_token(s: str) -> str:
    return HTML_TOKEN_RE.sub(r'src="/html/\1-TOKEN"', s)


def render(cases: list[dict]) -> dict[str, str]:
    payload = "".join(
        json.dumps({"id": c["id"], "source": c["source"], "page": c.get("page", c.get("slug", ""))}, ensure_ascii=False) + "\n"
        for c in cases
    )
    proc = subprocess.run(
        ["php", "harness/batch.php", "render"],
        cwd=ROOT,
        input=payload,
        text=True,
        capture_output=True,
        timeout=60,
        check=True,
    )
    return {r["id"]: r["output"] for r in (json.loads(l) for l in proc.stdout.splitlines() if l.strip())}


def main() -> int:
    cases = [
        json.loads(line)
        for line in (HERE / "cases.jsonl").read_text(encoding="utf-8").splitlines()
        if line.strip()
    ]
    captures = json.loads((HERE / "captures.json").read_text(encoding="utf-8"))
    expected = json.loads((HERE / "expected.json").read_text(encoding="utf-8"))
    assert captures["provenance"]["round"] == "REFCORR386"
    assert captures["provenance"]["saved_source_matches"] is True
    assert len(cases) == 10
    ids = [c["id"] for c in cases]
    assert len(set(ids)) == len(ids)
    assert set(ids) == set(expected)
    assert set(captures["cases"]) == {c["id"] for c in cases if c["role"] != "variation"}
    assert {c["role"] for c in cases} == {"correction", "control", "variation"}

    rows = render(cases)
    for case in cases:
        cid = case["id"]
        digest = hashlib.sha256(case["source"].encode("utf-8")).hexdigest()
        assert digest == case["source_sha256"], cid
        if cid not in captures["cases"]:
            continue
        cap = captures["cases"][cid]
        assert cap["saved_source_matches"] is True, cid
        assert cap["source"] == case["source"], cid
        assert digest == cap["source_sha256"], cid
        assert cap["page_id"] == case["page_id"], cid
        assert cap["slug"] == case["slug"], cid
        assert cap["revision_id"] and cap["timestamp"], cid
        assert rows[cid] == expected[cid], f"{cid}: expected {expected[cid]!r}, got {rows[cid]!r}"
        if cid == P3:
            assert norm_html_token(expected[cid]) == norm_html_token(cap["live_html"]), cid
            assert expected[cid] != cap["live_html"], cid  # only the page token differs
        else:
            assert rows[cid] == expected[cid] == cap["live_html"], (
                f"{cid}: live {cap['live_html']!r}, got {rows[cid]!r}"
            )

    # Page 1: the submitted text (line-leading tabs) must render to the same live HTML
    # as the ViewSource read-back text pinned as `source`.
    p1cap = captures["cases"][P1]
    assert p1cap["submitted_source_matches_viewsource"] is False
    assert hashlib.sha256(p1cap["submitted_source"].encode("utf-8")).hexdigest() == p1cap["submitted_source_sha256"]
    assert p1cap["submitted_source"] != p1cap["source"]
    submitted_row = render([{"id": "submitted", "source": p1cap["submitted_source"], "page": p1cap["slug"]}])["submitted"]
    assert submitted_row == expected[P1] == p1cap["live_html"]

    # The three divergent blocks and the unchanged control appear verbatim in the capture.
    live_p1 = p1cap["live_html"]
    for frag in (
        '<p>B1pre<a href="#b1">B1x</a>B1post</p>',
        '<p>B2pre<a href="#b2">B2x</a>B2post</p>',
        '<p>B3pre <a href="#b3">B3x</a>B3post</p>',
        'B4pre<a href="#b4">B4x</a>\n<div>\n<p>B4d</p>\n</div>',
    ):
        assert live_p1.count(frag) == 1, frag
    for frag in (
        '<p>B1pre<a href="#b1">B1x</a> B1post</p>',
        '<p>B3pre <a href="#b3">B3x</a> B3post</p>',
        'B4pre<a href="#b4">B4x</a><br />\n<div>',
    ):
        assert frag not in live_p1, frag

    # Variations: expectations are captured in-page fragments of page 1.
    for case in cases:
        if case["role"] == "variation":
            assert case["derived_from"] == P1
            assert expected[case["id"]] in live_p1, case["id"]
            assert rows[case["id"]] == expected[case["id"]], case["id"]
    assert expected["refcorr386-v1-anchor-indent-text"] == '<p>B1pre<a href="#b1">B1x</a>B1post</p>'
    assert expected["refcorr386-v3-anchor-indent-div"] == 'B4pre<a href="#b4">B4x</a>\n<div>\n<p>B4d</p>\n</div>'
    print(f"PASS: REFCORR386 verified {len(ids)}/{len(ids)} cases.")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())

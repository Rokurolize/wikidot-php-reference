#!/usr/bin/env python3
"""L1e untested-surfaces regression verifier (offline, zero live HTTP).

Pins the L1e fixes:
- E_ALL-clean wikitext paths that previously warned (Button set-tags
  empty label, Image/Gallery digit-less flickr ids, Gallery/Iftags unset
  page vars via transform.php, Toc strtolower(null) in tokens mode).
- Tighten B1 (edge-hoist pass bound), B2 (whitespace-only residual
  segment invisibility), B3 (edge trim through invisible placeholders):
  render-raw bytes after the fix, finals unchanged from pre-fix finals.
- Multi-call transform() state: sequential batch cases restart footnote,
  TOC and equation counters (subagent C negative result, pinned here).

Gallery href/src quote escaping is deliberately NOT pinned byte-exact:
its live shape is undecidable offline (see live-probe backlog cases
appended by L1e); only warning-freedom is asserted for that input.
"""
import json
import subprocess
import sys
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]
FAILURES = []


def run(args, inp, timeout=10):
    return subprocess.run(
        args, input=inp, text=True, capture_output=True, cwd=ROOT, timeout=timeout
    )


def check(name, cond, detail=""):
    if cond:
        print(f"PASS {name}")
    else:
        print(f"FAIL {name}: {detail}")
        FAILURES.append(name)


def transform_render(source):
    return run(["php", "harness/transform.php", "render"], source)


def batch(mode, cases):
    payload = "".join(
        json.dumps({"id": cid, "source": src}, ensure_ascii=False) + "\n"
        for cid, src in cases
    )
    proc = run(["php", "harness/batch.php", mode], payload, timeout=30)
    out = {}
    for line in proc.stdout.splitlines():
        if line.strip():
            row = json.loads(line)
            out[row["id"]] = row.get("output", row.get("error", ""))
    return proc, out


# --- A. transform.php E_ALL (warnings visible there) -------------------
A_CASES = [
    # (name, source, exact_output_or_None, required_substrings)
    ("button-settags-empty", '[[button set-tags text=""]]',
     "<p><a class=\"wiki-standalone-button\" href=\"javascript:;\" "
     "onclick=\"WIKIDOT.page.listeners.updateTagsByButton(event, '')\"></a></p>",
     []),
    ("button-settags-zero", '[[button set-tags text="0"]]',
     "<p><a class=\"wiki-standalone-button\" href=\"javascript:;\" "
     "onclick=\"WIKIDOT.page.listeners.updateTagsByButton(event, '')\"></a></p>",
     []),
    ("image-flickr-digitless", "[[image flickr:]]", None,
     ["Cannot fetch Flickr photo (id: )"]),
    ("gallery-flickr-digitless", "[[gallery]]\n: flickr:\n[[/gallery]]", None,
     ["Error fetching flickr image (id: $s)"]),
    ("gallery-remote", "[[gallery]]\n: http://e/x.jpg\n[[/gallery]]", None,
     ["gallery-box-0", "http://e/x.jpg"]),
    ("gallery-local-noslash", "[[gallery]]\n: x.png\n[[/gallery]]", None,
     ["/local--files//x.png", "/local--resized-images//x.png/thumbnail.jpg"]),
    ("gallery-quote-warningfree",
     '[[gallery]]\n: http://example.com/x"onclick="alert(1)\n[[/gallery]]',
     None, ["gallery-box-0"]),
    ("iftags-alpha-dropped", "[[iftags alpha]]x[[/iftags]]", "", []),
    ("iftags-neg-kept", "[[iftags -alpha]]x[[/iftags]]", None, ["<p>x</p>"]),
]

for name, source, exact, subs in A_CASES:
    proc = transform_render(source)
    check(f"A:{name}:no-stderr", proc.returncode == 0 and proc.stderr == "",
          f"rc={proc.returncode} stderr={proc.stderr[:300]!r}")
    if exact is not None:
        check(f"A:{name}:exact", proc.stdout == exact + "\n",
              f"got {proc.stdout!r}")
    for s in subs:
        check(f"A:{name}:contains:{s[:30]}", s in proc.stdout,
              f"stdout[:300]={proc.stdout[:300]!r}")

# --- B. Tighten B1/B2/B3 render-raw pins -------------------------------
D8_SRC = "**//__--^^,,##red|[[span]] x [[/span]]##,,^^--__//**"
D9_SRC = "**//__--^^,,##red|[[span]][[size 120%]] x [[/size]][[/span]]##,,^^--__//**"
B_CASES = [
    ("tighten-d8", D8_SRC,
     '<p><strong><em><span style="text-decoration: underline;">'
     '<span style="text-decoration: line-through;"><sup><sub>'
     '<span style="color: red"><span>x</span></span></sub></sup></span>'
     '</span></em></strong></p>\n\n'),
    ("tighten-d9", D9_SRC,
     '<p><strong><em><span style="text-decoration: underline;">'
     '<span style="text-decoration: line-through;"><sup><sub>'
     '<span style="color: red"><span><span style="font-size:120%;">x</span>'
     '</span></span></sub></sup></span></span></em></strong></p>\n\n'),
    # REFCORR351 keeps authored empty wrappers until Tidy sees their whitespace.
    ("heading-ws-atom", "+ [[span]] [[/span]]\n\nbody",
     '\n<h1 id="toc0"><span><span> </span></span></h1>\n<p>body</p>\n\n'),
    ("heading-empty-atom", "+ [[span]][[/span]]\n\nbody",
     '\n<h1 id="toc0"><span><span></span></span></h1>\n<p>body</p>\n\n'),
    # REFCORR362 leaves the authored tail adjacent to the closing tag.
    ("div-ws-atom-edge", "[[div]]\n[[span]] [[/span]]x\n[[/div]]tail",
     '<div><p><span> </span>x</p>\n\n</div>tail'),
    ("div-visible-atom-edge", "[[div]]\n[[span]]y [[/span]]x\n[[/div]]tail",
     '<div><p><span>y</span> x</p>\n\n</div>tail'),
    ("div-ws-atom-trail-edge", "[[div]]\nx [[span]] [[/span]]\n[[/div]]tail",
     '<div><p>x <span> </span></p>\n\n</div>tail'),
]
_, bout = batch("render-raw", [(n, s) for n, s, _ in B_CASES])
for name, _src, exact in B_CASES:
    check(f"B:{name}", bout.get(name) == exact, f"got {bout.get(name)!r}")

# --- C. Finals for B2/B3 are the pre-fix tidy finals --------------------
_, cout = batch("render", [
    ("heading-ws-atom", "+ [[span]] [[/span]]\n\nbody"),
    ("heading-empty-atom", "+ [[span]][[/span]]\n\nbody"),
    ("div-ws-atom-trail-edge", "[[div]]\nx [[span]] [[/span]]\n[[/div]]tail"),
    ("div-ws-atom-edge", "[[div]]\n[[span]] [[/span]]x\n[[/div]]tail"),
])
check("C:heading-final", cout.get("heading-ws-atom") == '<h1 id="toc0"></h1>\n<p>body</p>',
      f"got {cout.get('heading-ws-atom')!r}")
check("C:div-final", cout.get("div-ws-atom-edge") == "<div>\n<p>x</p>\n</div>\ntail",
      f"got {cout.get('div-ws-atom-edge')!r}")

check("C:heading-empty-final", cout.get("heading-empty-atom") == '<h1 id="toc0"></h1>\n<p>body</p>',
      f"got {cout.get('heading-empty-atom')!r}")
check("C:div-trail-final", cout.get("div-ws-atom-trail-edge") == "<div>\n<p>x</p>\n</div>\ntail",
      f"got {cout.get('div-ws-atom-trail-edge')!r}")

# --- D. Multi-call state restart (footnote / TOC / equation) ------------
FN = "[[footnote]]n1[[/footnote]] [[footnote]]n2[[/footnote]]"
TOC = "+ H1\n+ H2"
EQ = ("[[math eq1]]\nx\n[[/math]]\n\n[[math eq2]]\ny\n[[/math]]\n\n"
      "see [[eref eq1]] and [[eref eq2]]")
_, dout = batch("render", [
    ("fn1", FN), ("toc1", TOC), ("eq1", EQ),
    ("fn2", FN), ("toc2", TOC), ("eq2", EQ),
])
check("D:footnote-restart", dout.get("fn1") == dout.get("fn2")
      and "footnoteref-1" in dout.get("fn1", ""), f"fn={dout.get('fn1')!r} vs {dout.get('fn2')!r}")
check("D:toc-restart", dout.get("toc1") == dout.get("toc2") == '<h1 id="toc0"><span>H1</span></h1>\n<h1 id="toc1"><span>H2</span></h1>',
      f"toc={dout.get('toc1')!r} vs {dout.get('toc2')!r}")
check("D:equation-restart", dout.get("eq1") == dout.get("eq2")
      and "(1)" in dout.get("eq1", "") and "equation-2" in dout.get("eq1", ""),
      f"eq1={dout.get('eq1')!r} eq2={dout.get('eq2')!r}")

# --- F. Newline _blockSkipList cross-instance static leak ---------------
proc = run(["php", str(HERE / "blockskiplist_driver.php")], "")
check("F:blockskiplist-clean", proc.returncode == 0 and proc.stderr == "",
      f"rc={proc.returncode} stderr={proc.stderr[:300]!r}")
try:
    skips = json.loads(proc.stdout)
except Exception:  # noqa: BLE001
    skips = {}
check("F:blockskiplist-per-instance",
      skips.get("a") == ["alpha"] and skips.get("b") == ["beta"],
      f"got {skips!r} (pre-fix both were ['alpha'])")

# --- G. B3 must stay U+FFFD-gated (pr-reviewer blocking issue) ----------
# Ungated B3 deleted the space between a literal U+FFFD and a placeholder,
# manufacturing the adjacency renderLiteralUfffdRecovery treats as a leak
# run ("a13" for the first case). Gated output must equal the 2ecf738
# baseline raw+final for every UFFFD shape (verified against a baseline
# worktree at 2ecf738 during the fix).
# REFCORR373 (live 1470374789): emptyAtom emits its two-token Span pair even
# with U+FFFD present, so Stage 1 retains <span> </span> while the B3 gate
# in Tighten.php still preserves the separating space and prevents leaks.
G_RAW = {
    "ufffd-at-paraend": ("a\ufffd [[span]] [[/span]]", "<p>a <span> </span></p>\n\n"),
    "ufffd-at-parastart": ("[[span]] [[/span]]\ufffdd", "<p><span> </span>d</p>\n\n"),
    "ufffd-mid": ("x\ufffd [[span]] [[/span]]y", "<p>x <span> </span>y</p>\n\n"),
}
_, gout_raw = batch("render-raw", [(n, s) for n, (s, _e) in G_RAW.items()])
_, gout_fin = batch("render", [(n, s) for n, (s, _e) in G_RAW.items()])
for name, (_src, exact_raw) in G_RAW.items():
    check(f"G:{name}:raw-baseline", gout_raw.get(name) == exact_raw,
          f"got {gout_raw.get(name)!r}")
check("G:ufffd-at-paraend:no-leaked-index",
      gout_fin.get("ufffd-at-paraend") == "<p>a</p>",
      f"got {gout_fin.get('ufffd-at-paraend')!r} (ungated B3 gave '<p>a13</p>')")
check("G:ufffd-at-parastart:final", gout_fin.get("ufffd-at-parastart") == "<p>d</p>",
      f"got {gout_fin.get('ufffd-at-parastart')!r}")
check("G:ufffd-mid:final", gout_fin.get("ufffd-mid") == "<p>x y</p>",
      f"got {gout_fin.get('ufffd-mid')!r}")

# --- E. Toc tokens mode under true E_ALL --------------------------------
proc = run(["php", str(HERE / "eall_tokens_driver.php")], "[[toc]] + H\n+ H2")
check("E:toc-tokens-eall-clean", proc.returncode == 0 and proc.stderr == "",
      f"rc={proc.returncode} stderr={proc.stderr[:300]!r}")
try:
    toks = json.loads(proc.stdout)
    has_toc = any(v[0] == "Toc" for v in toks.values())
except Exception as exc:  # noqa: BLE001
    has_toc = False
    proc_out = f"unparsable stdout: {exc}"
else:
    proc_out = ""
check("E:toc-tokens-present", has_toc, proc_out or proc.stdout[:200])

print()
if FAILURES:
    print(f"L1E FAILURES ({len(FAILURES)}): {FAILURES}")
    sys.exit(1)
print("L1E all checks passed")

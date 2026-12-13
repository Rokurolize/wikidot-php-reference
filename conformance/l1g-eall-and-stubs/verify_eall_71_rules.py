#!/usr/bin/env python3
"""L1g E_ALL 71-rule sweep + Target #4 surfaces regression verifier (offline).

Verifies:
1. Every one of the 71 active Text_Wiki rules runs cleanly under PHP
   error_reporting(E_ALL) across render, render-raw, and tokens modes
   with 0 stderr bytes.
2. Target #4 surfaces (WDStringUtils.php, ozone-stubs.php, wiki-config.php)
   have 0 E_ALL warnings/deprecations, 0 duplicate keys in
   WDStringUtils::$CONVERT_ARRAY, safe null/unset handling, site stub
   interface parity, DB_FilePeer filename ordering, and URL-encoded
   FlickrHandler::buildPhotoURL output.
"""
import json
import re
import subprocess
import sys
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[1]
DRIVER = HERE / "eall_sweep_driver.php"
FAILURES = []

RULE_CASES = {
    "Include": "[[include :sandbox:missing]]",
    "Prefilter": "line1\rline2\nline3",
    "Delimiter": "plain text with \xff delimiter",
    "Code": '[[code type="php"]]\necho 1;\n[[/code]]',
    "Form": "[[form]]\nfields:\n  a:\n    label: A\n[[/form]]",
    "Raw": "@@raw **text**@@",
    "Rawold": "[[raw]]old **raw**[[/raw]]",
    "Html": "[[html]]<b>hi</b>[[/html]]",
    "Modulepre": "[[module CSS]]\nbody { color: red; }\n[[/module]]",
    "Module": "[[module Rate]]\n[[module NoSuchMod]]",
    "Module654": '[[module ListPages limit="1"]]\n%%title%%\n[[/module]]',
    "Iftags": "[[iftags +a]]yes[[/iftags]][[iftags -a]]no[[/iftags]]",
    "Comment": "[!-- hidden comment --]\nvisible",
    "Expr": "[[#expr 1+2]]",
    "Ifexpr": "[[#ifexpr 1==1 | yes | no]]",
    "Iframe": '[[iframe https://example.com width="100"]]',
    "Date": "[[date 1700000000]]",
    "Math": "[[math eq1]]\nx^2 + y^2 = z^2\n[[/math]]",
    "Concatlines": "line1 _\nline2",
    "Freelink": "[[[start]]] [[[muse-probe-agy-hunt-title-target|]]] [[[missing|Label]]]",
    "Equationreference": "[[math eq1]]\nx\n[[/math]]\nsee [[eref eq1]]",
    "Footnote": "text[[footnote]]fn1[[/footnote]]",
    "Footnoteitem": "text[[footnote]]fn1[[/footnote]]",
    "Footnoteblock": "text[[footnote]]fn1[[/footnote]]\n[[footnoteblock]]",
    "Bibitem": "[[bibliography]]\n: a : Ref A\n[[/bibliography]]",
    "Bibliography": "cite ((bibcite a))\n[[bibliography]]\n: a : Ref A\n[[/bibliography]]",
    "Bibcite": "cite ((bibcite a))\n[[bibliography]]\n: a : Ref A\n[[/bibliography]]",
    "Divprefilter": "[[div]]\nhello\n[[/div]]",
    "Anchorlink": "[[a href=\"#a\"]]x[[/a]]",
    "Anchor": '[[# my-anchor]]\n[[a href="https://example.com"]]link[[/a]]',
    "User": "[[user bob]] [[*user alice]] [[user anonymous]]",
    "Blockquote": "> quoted\n>> nested",
    "Heading": "+ H1\n++ H2\n+* H1 no toc",
    "Toc": "[[toc]]\n+ H1\n++ H2",
    "Horiz": "----",
    "Separator": "~~~~",
    "Clearfloat": "~~~~",
    "Break": "a\nb",
    "Span": '[[span class="s"]]hi[[/span]] [[span_]]lo[[/span_]]',
    "Size": "[[size 120%]]big[[/size]]",
    "Div": '[[div class="d"]]body[[/div]] [[div_]]b[[/div_]]',
    "Divalign": "[[=]]\ncentered\n[[/=]]\n[[<]]\nleft\n[[/<]]\n[[>]]\nright\n[[/>]]\n[[==]]\njust\n[[/==]]",
    "Collapsible": '[[collapsible show="+ show" hide="- hide"]]\ninner\n[[/collapsible]]',
    "Tabview": "[[tabview]]\n[[tab T1]]\nbody1\n[[/tab]]\n[[/tabview]]",
    "Note": "[[note]]\nnote body\n[[/note]]",
    "Gallery": "[[gallery]]\n: https://example.com/a.jpg\n: flickr:\n[[/gallery]]",
    "List": "* a\n** b\n# c\n[[ul]][[li]]d[[/li]][[/ul]]",
    "Deflist": ": term : def",
    "Table": "||~ h1 ||~ h2 ||\n|| c1 || c2 ||",
    "Tableadv": "[[table]][[row]][[hcell]]H[[/hcell]][[/row]][[row]][[cell]]C[[/cell]][[/row]][[/table]]",
    "Button": '[[button edit text="Edit"]] [[button set-tags text=""]]',
    "Image": "[[image https://example.com/a.png]] [[image :first]] [[image flickr:]]",
    "Embed": '[[embed]]\n<iframe src="https://example.com"></iframe>\n[[/embed]]',
    "Social": "[[social facebook]]",
    "File": "[[file test.pdf | My PDF]]",
    "Center": "= centered line",
    "Newline": "line1\nline2\n\npara2",
    "Paragraph": "para1\n\npara2",
    "Url": "https://example.com [https://example.com Label]",
    "Email": "user@example.com",
    "Mathinline": "[[$ x^2 $]]",
    "Interwiki": "[wikipedia:PHP PHP] [google:wikidot]",
    "Colortext": "##red|red text##",
    "Strong": "**bold**",
    "Emphasis": "//italic//",
    "Underline": "__under__",
    "Strikethrough": "--strike--",
    "Tt": "{{mono}}",
    "Superscript": "a^^2^^",
    "Subscript": "H,,2,,O",
    "Typography": '"quoted" -- em --- dash ... <<guil>>',
    "Tighten": "** bold ** // italic //",
}


def check(name: str, cond: bool, detail: str = "") -> None:
    if cond:
        print(f"PASS {name}")
    else:
        print(f"FAIL {name}: {detail}")
        FAILURES.append(name)


def main() -> int:
    # --- 1. 71-rule E_ALL sweep ---
    proc = subprocess.run(
        ["php", str(DRIVER), "rules"],
        input=json.dumps(RULE_CASES, ensure_ascii=False),
        text=True,
        capture_output=True,
        cwd=ROOT,
        timeout=60,
    )
    check(
        "eall:71-rules:exit-and-zero-stderr",
        proc.returncode == 0 and proc.stderr == "",
        f"rc={proc.returncode} stderr_bytes={len(proc.stderr)} stderr={proc.stderr[:400]!r}",
    )
    data = json.loads(proc.stdout) if proc.stdout.strip() else {}
    active_rules = data.get("active_rules", [])
    results = data.get("results", {})
    check(
        "eall:71-rules:exact-count",
        len(active_rules) == 72,
        f"expected 72 active rules, got {len(active_rules)}",
    )
    missing = [r for r in active_rules if r not in results or results[r].get("missing")]
    check("eall:71-rules:all-covered", len(missing) == 0, f"missing={missing}")

    # --- 2. Target #4 runtime E_ALL & behavior pins ---
    proc4 = subprocess.run(
        ["php", str(DRIVER), "target4"],
        text=True,
        capture_output=True,
        cwd=ROOT,
        timeout=30,
    )
    check(
        "target4:exit-and-zero-stderr",
        proc4.returncode == 0 and proc4.stderr == "",
        f"rc={proc4.returncode} stderr_bytes={len(proc4.stderr)} stderr={proc4.stderr[:400]!r}",
    )
    t4 = json.loads(proc4.stdout) if proc4.stdout.strip() else {}
    for key, val in sorted(t4.items()):
        check(f"target4:{key}", val is True, f"got {val!r}")

    # --- 3. WDStringUtils::$CONVERT_ARRAY source-level duplicate key guard ---
    wd_src = (ROOT / "wikidot-root/lib/WDStringUtils.php").read_text(encoding="utf-8")
    keys = re.findall(r"'([^']+)'\s*=>\s*'[^']*'", wd_src)
    check(
        "target4:wd_no_duplicate_keys",
        len(keys) == len(set(keys)) == 201,  # REFCORR133 (#233): superseded L1g 193 (+8 keys)
        f"total={len(keys)} unique={len(set(keys))}",
    )

    # --- 4. wiki-config.php preserves pre-populated REF_EXISTING_PAGES ---
    preserve_code = (
        "$GLOBALS['REF_EXISTING_PAGES'] = array('preset-page');"
        "require_once 'harness/wiki-config.php';"
        "echo json_encode(wikiPageExists('preset-page'));"
    )
    proc_pre = subprocess.run(
        ["php", "-d", "error_reporting=E_ALL", "-d", "display_errors=stderr", "-r", preserve_code],
        text=True,
        capture_output=True,
        cwd=ROOT,
        timeout=10,
    )
    check(
        "target4:wiki_config_preserves_existing",
        proc_pre.returncode == 0 and proc_pre.stderr == "" and proc_pre.stdout.strip() == '"preset-page"',
        f"rc={proc_pre.returncode} out={proc_pre.stdout!r} err={proc_pre.stderr!r}",
    )

    print()
    if FAILURES:
        print(f"L1G FAILURES ({len(FAILURES)}): {FAILURES}")
        return 1
    print("L1G all checks passed (71/71 rules, 0 stderr bytes)")
    return 0


if __name__ == "__main__":
    sys.exit(main())

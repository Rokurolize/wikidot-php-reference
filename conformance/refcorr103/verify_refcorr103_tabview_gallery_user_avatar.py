#!/usr/bin/env python3
"""Verify live-parity fixes for Tabview.php, Gallery.php, and ozone-stubs.php ([[*user]] avatar).

Grounded in cached offline live Wikidot captures (zero live HTTP requests):
  - [[*user]] avatar query escaping: refcorr45::exact-credit-backmodule,
    gem-m5-user-slug-live, k5_live_out (single-escaped &amp;size=small, never &amp;amp;).
  - [[gallery]]: ftml2066-live-results::gallery-close-exact,
    r2/live-batch::r2-28-gal-items-star-local-ext, gallery/captures::p03..p18
    (gallery-box-<id>, class="with-lb" iff no target="_blank",
    class="gallery-image-size-<size>", and lightbox-jquery.js init script).
  - [[tabview]]: blindspot-h10-live::blk-tabview-empty-tab,
    blindspot-d9-live::tab-class-attr, ad6_27_math_block_p02748
    (no element-beta-min.js; OZONE.dom.onDomReady(..., "dummy-ondomready-block")).
"""
import json
import subprocess
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]

CASES = [
    (
        'user_avatar_single_amp',
        '[[*user alice]]',
        (
            '<p><span class="printuser avatarhover">'
            '<a href="https://www.wikidot.com/user:info/alice" '
            'onclick="WIKIDOT.page.listeners.userInfo(6765735); return false;">'
            '<img class="small" '
            'src="https://www.wikidot.com/avatar.php?userid=6765735&amp;size=small&amp;timestamp=0" '
            'alt="alice" '
            'style="background-image:url(https://www.wikidot.com/userkarma.php?u=6765735)" />'
            '</a>'
            '<a href="https://www.wikidot.com/user:info/alice" '
            'onclick="WIKIDOT.page.listeners.userInfo(6765735); return false;">alice</a>'
            '</span></p>'
        ),
    ),
    (
        'user_plain_control',
        '[[user alice]]',
        (
            '<p><span class="printuser">'
            '<a href="https://www.wikidot.com/user:info/alice" '
            'onclick="WIKIDOT.page.listeners.userInfo(6765735); return false;">alice</a>'
            '</span></p>'
        ),
    ),
    (
        'gallery_local_basic',
        '[[gallery]]\n: a.jpg c\n[[/gallery]]',
        (
            '<div class="gallery-box" id="gallery-box-0">'
            '<div class="gallery-item thumbnail"><table><tr><td>'
            '<a href="/local--files//a.jpg" class="with-lb">'
            '<img src="/local--resized-images//a.jpg/thumbnail.jpg" alt="" class="gallery-image-size-thumbnail"/>'
            '</a></td></tr></table></div></div>'
            '<script type="text/javascript" src="/common--javascript/lightbox-jquery.js"></script>\n'
            '<script type="text/javascript">\n\n'
            'jQuery(function(){\n'
            "jQuery('#gallery-box-0 a.with-lb').lightBox();    \n"
            '});         \n'
            '</script>'
        ),
    ),
    (
        'gallery_star_vs_with_lb_and_size',
        (
            '[[gallery size="medium"]]\n'
            ': *https://example.com/1.png alt="one"\n'
            ': https://example.com/2.png alt="two"\n'
            ': a.png link="some-page"\n'
            ': b.png link="*https://example.com"\n'
            '[[/gallery]]'
        ),
        (
            '<div class="gallery-box" id="gallery-box-0">'
            '<div class="gallery-item medium"><table><tr><td>'
            '<a href="https://example.com/1.png" target="_blank">'
            '<img src="https://example.com/1.png" alt="one" class="gallery-image-size-medium"/>'
            '</a></td></tr></table></div>'
            '<div class="gallery-item medium"><table><tr><td>'
            '<a href="https://example.com/2.png" class="with-lb">'
            '<img src="https://example.com/2.png" alt="two" class="gallery-image-size-medium"/>'
            '</a></td></tr></table></div>'
            '<div class="gallery-item medium"><table><tr><td>'
            '<a href="some-page" class="with-lb">'
            '<img src="/local--resized-images//a.png/medium.jpg" alt="" class="gallery-image-size-medium"/>'
            '</a></td></tr></table></div>'
            '<div class="gallery-item medium"><table><tr><td>'
            '<a href="https://example.com" target="_blank">'
            '<img src="/local--resized-images//b.png/medium.jpg" alt="" class="gallery-image-size-medium"/>'
            '</a></td></tr></table></div>'
            '</div>'
            '<script type="text/javascript" src="/common--javascript/lightbox-jquery.js"></script>\n'
            '<script type="text/javascript">\n\n'
            'jQuery(function(){\n'
            "jQuery('#gallery-box-0 a.with-lb').lightBox();    \n"
            '});         \n'
            '</script>'
        ),
    ),
    (
        'gallery_two_boxes_deterministic_ids',
        '[[gallery]]\n: a.png\n[[/gallery]]\n\n[[gallery size="small"]]\n: b.png\n[[/gallery]]',
        (
            '<div class="gallery-box" id="gallery-box-0">'
            '<div class="gallery-item thumbnail"><table><tr><td>'
            '<a href="/local--files//a.png" class="with-lb">'
            '<img src="/local--resized-images//a.png/thumbnail.jpg" alt="" class="gallery-image-size-thumbnail"/>'
            '</a></td></tr></table></div></div>'
            '<script type="text/javascript" src="/common--javascript/lightbox-jquery.js"></script>\n'
            '<script type="text/javascript">\n\n'
            'jQuery(function(){\n'
            "jQuery('#gallery-box-0 a.with-lb').lightBox();    \n"
            '});         \n'
            '</script>'
            '<div class="gallery-box" id="gallery-box-1">'
            '<div class="gallery-item small"><table><tr><td>'
            '<a href="/local--files//b.png" class="with-lb">'
            '<img src="/local--resized-images//b.png/small.jpg" alt="" class="gallery-image-size-small"/>'
            '</a></td></tr></table></div></div>'
            '<script type="text/javascript" src="/common--javascript/lightbox-jquery.js"></script>\n'
            '<script type="text/javascript">\n\n'
            'jQuery(function(){\n'
            "jQuery('#gallery-box-1 a.with-lb').lightBox();    \n"
            '});         \n'
            '</script>'
        ),
    ),
    (
        'tabview_basic_ondomready',
        '[[tabview]]\n[[tab A]]\n[[/tab]]\n[[/tabview]]',
        (
            '<script type="text/javascript" src="/common--javascript/yahooui/tabview-min.js"></script>'
            '<div id="wiki-tabview-0" class="yui-navset">'
            '<ul class="yui-nav"><li class="selected"><a href="javascript:;"><em>A</em></a></li></ul>'
            '<div class="yui-content"><div id="wiki-tab-0-0"></div></div></div>'
            '<script type="text/javascript">\n'
            'OZONE.dom.onDomReady(function(){\n'
            "\tvar tabView0 = new YAHOO.widget.TabView('wiki-tabview-0');\n"
            '\t\t}, "dummy-ondomready-block");\n'
            '\t\n'
            '</script>'
        ),
    ),
    (
        'tabview_two_instances',
        '[[tabview]]\n[[tab A]]\none\n[[/tab]]\n[[/tabview]]\n\n[[tabview]]\n[[tab B]]\ntwo\n[[/tab]]\n[[/tabview]]',
        (
            '<script type="text/javascript" src="/common--javascript/yahooui/tabview-min.js"></script>'
            '<div id="wiki-tabview-0" class="yui-navset">'
            '<ul class="yui-nav"><li class="selected"><a href="javascript:;"><em>A</em></a></li></ul>'
            '<div class="yui-content"><div id="wiki-tab-0-0"><p>one</p>\n\n</div></div></div>'
            '<script type="text/javascript">\n'
            'OZONE.dom.onDomReady(function(){\n'
            "\tvar tabView0 = new YAHOO.widget.TabView('wiki-tabview-0');\n"
            '\t\t}, "dummy-ondomready-block");\n'
            '\t\n'
            '</script>'
            '<script type="text/javascript" src="/common--javascript/yahooui/tabview-min.js"></script>'
            '<div id="wiki-tabview-1" class="yui-navset">'
            '<ul class="yui-nav"><li class="selected"><a href="javascript:;"><em>B</em></a></li></ul>'
            '<div class="yui-content"><div id="wiki-tab-0-0"><p>two</p>\n\n</div></div></div>'
            '<script type="text/javascript">\n'
            'OZONE.dom.onDomReady(function(){\n'
            "\tvar tabView1 = new YAHOO.widget.TabView('wiki-tabview-1');\n"
            '\t\t}, "dummy-ondomready-block");\n'
            '\t\n'
            '</script>'
        ),
    ),
]


def main() -> int:
    payload = ''.join(
        json.dumps({'id': cid, 'source': src}, ensure_ascii=False) + '\n'
        for cid, src, _ in CASES
    )
    proc = subprocess.run(
        ['php', str(ROOT / 'harness' / 'batch.php'), 'render'],
        input=payload,
        text=True,
        capture_output=True,
        cwd=ROOT,
        timeout=120,
    )
    if proc.returncode != 0:
        sys.stderr.write(proc.stderr)
        return proc.returncode

    got = {}
    for line in proc.stdout.splitlines():
        if line.strip():
            row = json.loads(line)
            got[row['id']] = row.get('output', '').rstrip('\n')

    failures = []
    for cid, _, want in CASES:
        actual = got.get(cid, '')
        if actual != want:
            failures.append((cid, want, actual))

    print(f'REFCORR103 tabview/gallery/user-avatar parity pins: {len(CASES) - len(failures)}/{len(CASES)} passed')
    for cid, want, actual in failures:
        print(f'  FAIL {cid}:')
        print(f'    want: {want!r}')
        print(f'    got:  {actual!r}')
    return 1 if failures else 0


if __name__ == '__main__':
    sys.exit(main())

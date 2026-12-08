#!/usr/bin/env python3
"""Verify REFCORR101 scored [[div_]] empty-inner vanishing pins (Rokurolize/wikidot-php-reference#95).

Pinned against saved live Wikidot page (never deleted):
  - URL: https://sandbox-for-codex.wikidot.com/ftml-mw03-t5-scored-div-20261208-183238-70b90be7
  - page_id=1470239566, revision_no=0, revision_id=1548884738, double-fetch stable

Covers all 8 live-verified cases from #95 (4 bug cases + 4 controls), plus an
attributed scored-div boundary control:
  1. [[div_]] wrapping empty [[div]] -> ""
  2. [[div_]] wrapping empty [[div]] + trailing text "after" -> "<br />\\nafter"
  3. [[div_]] wrapping empty scored [[div_]] -> ""
  4. [[div_]] wrapping empty scored [[div_]] + trailing text "after" -> "<br />\\nafter"
  5. Control: unscored [[div]] wrapping empty [[div]] -> ""
  6. Control: scored [[div_]] with text "hello" -> "<div>hello</div>"
  7. Control: directly empty scored [[div_]] -> ""
  8. Control: directly empty unscored [[div]] -> ""
  9. Boundary control: attributed scored [[div_ class="x"]] wrapping empty [[div]] -> '<div class="x"></div>'
"""
import json
import subprocess
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]

CASES = [
    (
        'bug1_scored_wrap_plain_empty',
        '[[div_]]\n[[div]]\n[[/div]]\n[[/div]]',
        '',
    ),
    (
        'bug2_scored_wrap_plain_empty_after',
        '[[div_]]\n[[div]]\n[[/div]]\n[[/div]]\nafter',
        '<br />\nafter',
    ),
    (
        'bug3_scored_wrap_scored_empty',
        '[[div_]]\n[[div_]]\n[[/div]]\n[[/div]]',
        '',
    ),
    (
        'bug4_scored_wrap_scored_empty_after',
        '[[div_]]\n[[div_]]\n[[/div]]\n[[/div]]\nafter',
        '<br />\nafter',
    ),
    (
        'ctrl1_unscored_wrap_plain_empty',
        '[[div]]\n[[div]]\n[[/div]]\n[[/div]]',
        '',
    ),
    (
        'ctrl2_scored_with_text',
        '[[div_]]\nhello\n[[/div]]',
        '<div>hello</div>',
    ),
    (
        'ctrl3_scored_direct_empty',
        '[[div_]]\n[[/div]]',
        '',
    ),
    (
        'ctrl4_unscored_direct_empty',
        '[[div]]\n[[/div]]',
        '',
    ),
    (
        'ctrl5_attributed_scored_wrap_plain_empty',
        '[[div_ class="x"]]\n[[div]]\n[[/div]]\n[[/div]]',
        '<div class="x"></div>',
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
        timeout=60,
    )
    if proc.returncode:
        sys.stderr.write(proc.stderr)
        return proc.returncode

    got = {}
    for line in proc.stdout.splitlines():
        if line.strip():
            row = json.loads(line)
            got[row['id']] = row.get('output', '').rstrip('\n')

    failures = []
    for cid, _, want in CASES:
        actual = got.get(cid)
        if actual != want:
            failures.append((cid, want, actual))

    print(f'REFCORR101 scored-div #95 pins: {len(CASES) - len(failures)}/{len(CASES)} passed')
    for cid, want, actual in failures:
        print(f'  FAIL {cid}:\n    want: {want!r}\n    got:  {actual!r}')
    return 1 if failures else 0


if __name__ == '__main__':
    sys.exit(main())

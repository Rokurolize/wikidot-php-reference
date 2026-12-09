"""Shared Stage 2 libtidy.so.58 purification helper for historical REFCORR verifiers.

Historical expected.json, before-render.jsonl, and after-render.jsonl files are
frozen provenance records captured when Stage 2 libtidy purification was
conditional. Under unconditional Stage 2 (uncond_prewrap_only), purifying a
historical pin through Text_Wiki_Internal_Stage2Purifier::purifyStage2() maps
Stage-1-only records to their exact post-Tidy HTML (and is idempotent on
records that were already Stage-2 purified) without modifying frozen evidence.
"""
import json
import subprocess
import sys
from pathlib import Path

_PHP_CODE = (
    "require_once $argv[1]; "
    "while (($line = fgets(STDIN)) !== false) { "
    "$line = trim($line); "
    "if ($line === '') continue; "
    "$row = json_decode($line, true); "
    "echo json_encode(array('id' => $row['id'], "
    "'output' => Text_Wiki_Internal_Stage2Purifier::purifyStage2($row['html']))), \"\\n\"; "
    "}"
)


def purify_stage2_map(root, mapping):
    """Purify a dict of {id: html} or {id: {'html': html, ...}} through Stage2Purifier::purifyStage2()."""
    if not mapping:
        return {}
    root_path = Path(root)
    purifier = root_path / 'text-wiki' / 'Text' / 'Wiki' / 'Internal' / 'Stage2Purifier.php'
    flat = {}
    for k, v in mapping.items():
        if isinstance(v, str):
            flat[k] = v
        elif isinstance(v, dict) and isinstance(v.get('html'), str):
            flat[k] = v['html']
    if not flat:
        return dict(mapping)
    payload = ''.join(
        json.dumps({'id': k, 'html': v}, ensure_ascii=False) + '\n'
        for k, v in flat.items()
    )
    proc = subprocess.run(
        ['php', '-r', _PHP_CODE, str(purifier)],
        input=payload,
        text=True,
        capture_output=True,
        cwd=root_path,
        timeout=120,
    )
    if proc.returncode:
        sys.stderr.write(proc.stderr)
        sys.exit(proc.returncode)
    purified = {}
    for line in proc.stdout.splitlines():
        if line.strip():
            row = json.loads(line)
            purified[row['id']] = row['output']
    out = {}
    for k, v in mapping.items():
        if k in purified:
            if isinstance(v, str):
                out[k] = purified[k]
            else:
                copy_v = dict(v)
                copy_v['html'] = purified[k]
                out[k] = copy_v
        else:
            out[k] = v
    return out


def purify_stage2_str(root, html):
    """Purify a single HTML fragment through Stage2Purifier::purifyStage2()."""
    return purify_stage2_map(root, {'_': html})['_']

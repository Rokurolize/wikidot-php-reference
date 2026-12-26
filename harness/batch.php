<?php
// Batch driver for the reference implementation, same JSONL protocol
// as the ftml-side conformance drivers:
//   stdin:  {"id": ..., "source": ...} per line
//   stdout: {"id": ..., "output": ...} or {"id": ..., "error": ...}
// Modes:
//   expand: run ONLY the Include rule's parse over the source and
//           print the expanded source (the counterpart of ftml's
//           include() output, comparable to the G1.4 driver).
//   render: full transform to Xhtml (Stage 1 + Stage 2 Tidy purification).
//   render-raw: Stage 1 raw Text_Wiki Xhtml before Stage 2 Tidy purification.
//   tokens: full parse, print the token array as JSON in "output".
error_reporting(E_ALL & ~E_DEPRECATED & ~E_WARNING);
ini_set('display_errors', 'stderr');
define('WIKIDOT_ROOT', dirname(__DIR__) . '/wikidot-root');
$root = dirname(__DIR__) . '/text-wiki';
ini_set('include_path', $root . PATH_SEPARATOR
    . dirname(__DIR__) . '/wikidot-root/lib' . PATH_SEPARATOR
    . ini_get('include_path'));
require_once dirname(__DIR__) . '/wikidot-root/lib/WDStringUtils.php';
require_once __DIR__ . '/ozone-stubs.php';
require_once $root . '/Text/Wiki.php';
require_once __DIR__ . '/wiki-config.php';
require_once __DIR__ . '/pages.php';
require_once __DIR__ . '/module-runtime.php';

$mode = $argv[1] ?? 'expand';
$GLOBALS['REF_PAGES'] = ref_page_map();
$GLOBALS['REF_EXISTING_PAGES'] = array_keys(ref_page_map());

// Reuse a single configured Text_Wiki instance per batch process when running
// against a reuse-safe tree (snapshot-123+ where Text_Wiki::parse() and rule
// classes reset all per-transform state). Historical verify_refcorr*.py
// before-replays overlay pre-snapshot-123 rule files onto this harness, so
// fall back to fresh instances whenever the overlaid tree lacks the markers.
$reuseWiki = ($mode === 'expand') || (
    is_file($root . '/Text/Wiki/Parse/Default/Paragraph.php')
    && strpos((string) file_get_contents($root . '/Text/Wiki.php'), 'reused Text_Wiki instances') !== false
    && strpos((string) file_get_contents($root . '/Text/Wiki/Parse/Default/Paragraph.php'), 'initSkipMaps') !== false
);
$makeWiki = function () use ($mode) {
    if ($mode === 'expand') {
        return new Text_Wiki(array('Include'));
    }
    return ref_configure_wiki(new Text_Wiki());
};
$wiki = $reuseWiki ? $makeWiki() : null;

// Attachments belong to a captured revision, not permanently to a slug.
$baseFiles = $GLOBALS['REF_FILES'] ?? array();
while (($line = fgets(STDIN)) !== false) {
    $line = trim($line);
    if ($line === '') continue;
    $case = json_decode($line, true);
    $id = $case['id'];
    $src = $case['source'];
    $GLOBALS["REF_USERS"] = is_array($case["users"] ?? null) ? $case["users"] : array();
    if (function_exists('ref_reset_stubs')) {
        ref_reset_stubs();
    }
    // R2-next: optional per-case page tags for the Iftags rule, R2-notes:
    // always inject a page object, with an empty tag set when the case has no
    // "tags" array. The Iftags parse rule drops its whole body when vars['page']
    // is unset, so an absent page is NOT an untagged page; the earlier
    // if ($caseTags) guard mis-modelled live's untagged pages and was corrected
    // on the Bibliography owner's evidence (bib51/bib52, probes p11/p12),
    // disclosed in conformance-refphp/R2-NOTES.md. Root-owned stub.
    $caseTags = (isset($case['tags']) && is_array($case['tags'])) ? $case['tags'] : array();
    // REFCORR85: optional per-case page unix name. Capture records call the
    // same thing "slug".
    $casePageName = (string) ($case['page'] ?? $case['slug'] ?? '');
    $GLOBALS['REF_FILES'] = $baseFiles;
    if (isset($case['files']) && is_array($case['files'])) {
        $GLOBALS['REF_FILES'][ref_page_id($casePageName)] = $case['files'];
    }
    // Input stage: line-ending normalization (R2-INCLUDE.md C1).
    $src = str_replace("\r\n", "\n", $src);
    // Lone \r is NOT normalized here: it is still present at the
    // Include stage in original Wikidot's order (Prefilter, rule 2,
    // converts it afterwards), and the scanner/grammar split
    // treats it asymmetrically (see R2-INCLUDE.md C1).
    // A named page is saved, so page lookups find it; see DB_PagePeer.
    $casePage = new RefPage($src, ref_page_id($casePageName), $caseTags, null, $casePageName);
    $GLOBALS['REF_CURRENT_PAGE'] = $casePageName === '' ? null : $casePage;
    if (!$reuseWiki || $wiki === null) {
        $wiki = $makeWiki();
    }
    try {
        if ($mode === 'expand') {
            $wiki->vars['pageName'] = $casePageName;
            $wiki->vars['page'] = $casePage;
            $wiki->parse($src);
            $out = $wiki->source;
            $resp = array('id' => $id, 'output' => $out);
            $stubsHit = function_exists('ref_stubs_hit') ? ref_stubs_hit() : array();
            if (!empty($stubsHit)) {
                $resp['stub_mediated'] = true;
                $resp['stubs'] = $stubsHit;
            }
            echo json_encode($resp), "\n";
        } elseif ($mode === 'tokens') {
            $wiki->vars['footnotes'] = array();
            $wiki->vars['bibitems'] = array();
            $wiki->vars['bibitemIds'] = array();
            $wiki->vars['pageName'] = $casePageName;
            $wiki->vars['page'] = $casePage;
            $wiki->parse($src);
            $resp = array('id' => $id, 'output' => json_encode($wiki->tokens, JSON_INVALID_UTF8_SUBSTITUTE));
            $stubsHit = function_exists('ref_stubs_hit') ? ref_stubs_hit() : array();
            if (!empty($stubsHit)) {
                $resp['stub_mediated'] = true;
                $resp['stubs'] = $stubsHit;
            }
            echo json_encode($resp), "\n";
        } elseif ($mode === 'render-raw') {
            $wiki->vars['footnotes'] = array();
            $wiki->vars['bibitems'] = array();
            $wiki->vars['bibitemIds'] = array();
            $wiki->vars['pageName'] = $casePageName;
            $wiki->vars['page'] = $casePage;
            $wiki->currentFormat = 'Xhtml';
            $wiki->parse($src);
            $out = $wiki->renderRaw('Xhtml');
            $wiki->currentFormat = null;
            $resp = array('id' => $id, 'output' => $out);
            $stubsHit = function_exists('ref_stubs_hit') ? ref_stubs_hit() : array();
            if (!empty($stubsHit)) {
                $resp['stub_mediated'] = true;
                $resp['stubs'] = $stubsHit;
            }
            echo json_encode($resp), "\n";
        } else {
            $wiki->vars['footnotes'] = array();
            $wiki->vars['bibitems'] = array();
            $wiki->vars['bibitemIds'] = array();
            $wiki->vars['pageName'] = $casePageName;
            $wiki->vars['page'] = $casePage;
            $out = ref_serve_modules($wiki->transform($src, 'Xhtml'), $casePageName);
            $resp = array('id' => $id, 'output' => $out);
            $stubsHit = function_exists('ref_stubs_hit') ? ref_stubs_hit() : array();
            if (!empty($stubsHit)) {
                $resp['stub_mediated'] = true;
                $resp['stubs'] = $stubsHit;
            }
            echo json_encode($resp), "\n";
        }
    } catch (Throwable $e) {
        $wiki = null;
        $resp = array('id' => $id,
            'error' => get_class($e) . ': ' . $e->getMessage());
        $stubsHit = function_exists('ref_stubs_hit') ? ref_stubs_hit() : array();
        if (!empty($stubsHit)) {
            $resp['stub_mediated'] = true;
            $resp['stubs'] = $stubsHit;
        }
        echo json_encode($resp), "\n";
    }
}

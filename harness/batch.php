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

// Attachments belong to a captured revision, not permanently to a slug.
$baseFiles = $GLOBALS['REF_FILES'] ?? array();
// One instance serves the whole batch: Text_Wiki::parse() resets all state of a document.
$wiki = null;
while (($line = fgets(STDIN)) !== false) {
    $line = trim($line);
    if ($line === '') continue;
    $case = json_decode($line, true);
    ref_reset_stubs();
    $GLOBALS['REF_USERS'] = is_array($case['users'] ?? null) ? $case['users'] : array();
    $GLOBALS['REF_PRIVATE_SITES'] = $case['private_sites'] ?? array();
    // Capture records call the page name "slug".
    $pageName = (string) ($case['page'] ?? $case['slug'] ?? '');
    $GLOBALS['REF_FILES'] = $baseFiles;
    if (is_array($case['files'] ?? null)) {
        $GLOBALS['REF_FILES'][ref_page_id($pageName)] = $case['files'];
    }
    // Lone \r is NOT normalized here: it is still present at the
    // Include stage in original Wikidot's order (Prefilter, rule 2,
    // converts it afterwards), and the scanner/grammar split
    // treats it asymmetrically (see R2-INCLUDE.md C1).
    $src = str_replace("\r\n", "\n", $case['source']);
    // There is always a page object, with an empty tag set if the case has no "tags": Iftags drops its whole body without a page, so an absent page is not an untagged page.
    // A named page is saved, so page lookups find it; see DB_PagePeer.
    $page = new RefPage($src, ref_page_id($pageName), is_array($case['tags'] ?? null) ? $case['tags'] : array(), null, $pageName);
    $GLOBALS['REF_CURRENT_PAGE'] = $pageName === '' ? null : $page;
    $response = array('id' => $case['id']);
    try {
        $wiki ??= $mode === 'expand' ? new Text_Wiki(array('Include')) : ref_configure_wiki(new Text_Wiki());
        $wiki->vars['pageName'] = $pageName;
        $wiki->vars['page'] = $page;
        if ($mode === 'expand') {
            $wiki->parse($src);
            $response['output'] = $wiki->source;
        } elseif ($mode === 'tokens') {
            $wiki->parse($src);
            $response['output'] = json_encode($wiki->tokens, JSON_INVALID_UTF8_SUBSTITUTE);
        } elseif ($mode === 'render-raw') {
            $wiki->currentFormat = 'Xhtml';
            $wiki->parse($src);
            $response['output'] = $wiki->renderRaw('Xhtml');
            $wiki->currentFormat = null;
        } else {
            $response['output'] = ref_serve_modules($wiki->transform($src, 'Xhtml'), $pageName);
        }
    } catch (Throwable $e) {
        $wiki = null;
        $response['error'] = get_class($e) . ': ' . $e->getMessage();
    }
    if (ref_stubs_hit()) {
        $response['stub_mediated'] = true;
        $response['stubs'] = ref_stubs_hit();
    }
    echo json_encode($response), "\n";
}

<?php
// L1e regression driver: batch.php "tokens" semantics (no currentFormat is
// set before parse) but with full E_ALL reporting, which batch.php
// suppresses. Drives the Toc parse rule's strtolower($currentFormat) path.
error_reporting(E_ALL);
ini_set('display_errors', 'stderr');
define('WIKIDOT_ROOT', dirname(__DIR__, 2) . '/wikidot-root');
$root = dirname(__DIR__, 2) . '/text-wiki';
ini_set('include_path', $root . PATH_SEPARATOR
    . dirname(__DIR__, 2) . '/wikidot-root/lib' . PATH_SEPARATOR
    . ini_get('include_path'));
require_once dirname(__DIR__, 2) . '/wikidot-root/lib/WDStringUtils.php';
require_once dirname(__DIR__, 2) . '/harness/ozone-stubs.php';
require_once $root . '/Text/Wiki.php';
require_once dirname(__DIR__, 2) . '/harness/wiki-config.php';
require_once dirname(__DIR__, 2) . '/harness/pages.php';

$GLOBALS['REF_PAGES'] = ref_page_map();
$GLOBALS['REF_EXISTING_PAGES'] = array_keys(ref_page_map());
$src = file_get_contents('php://stdin');
$src = str_replace("\r\n", "\n", $src);
$wiki = ref_configure_wiki(new Text_Wiki());
$wiki->vars['pageName'] = '';
$wiki->vars['page'] = new RefPage('', 0, array(), null, '');
$wiki->parse($src);
echo json_encode($wiki->tokens), "\n";

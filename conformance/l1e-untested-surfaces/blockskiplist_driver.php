<?php
// L1e regression driver: two Text_Wiki instances in ONE process with
// different Paragraph 'skip' confs. Newline::_blockSkipList() must return
// each instance's own list. Pre-fix it returned the first instance's list
// for both (function-static cache shared process-wide).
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

function skip_list_for($skipConf) {
    $wiki = ref_configure_wiki(new Text_Wiki());
    $wiki->vars['pageName'] = '';
    $wiki->vars['page'] = new RefPage('', 0, array(), null, '');
    $wiki->setParseConf('Paragraph', 'skip', $skipConf);
    $wiki->loadParseObj('Newline');
    $newline = $wiki->parseObj['Newline'];
    $m = new ReflectionMethod($newline, '_blockSkipList');
    return $m->invoke($newline);
}

$a = skip_list_for(array('alpha'));
$b = skip_list_for(array('beta'));
echo json_encode(array('a' => $a, 'b' => $b)), "\n";

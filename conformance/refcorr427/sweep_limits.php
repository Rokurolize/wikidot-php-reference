<?php
// Finds the smallest pcre.backtrack_limit at which the original tabview pattern, the one from before REFCORR419, gets through a page. The page is first parsed up to the Tabview rule, as in a normal render. JIT is off.
//
// Usage: php conformance/refcorr427/sweep_limits.php [captures.json [case id ...]]
//
// The default is the capture of this round. Prints one JSON object per page. "limit" is null if the pattern fails even at 100 million.

const PATTERN = '/^\[\[(?:tabview|tabs)(\s.*?)?\]\]\s*((?:\[\[tab(\s.*?)?\]\].*?\[\[\/tab\]\]\s*)+)\[\[\/(?:tabview|tabs)\]\] */msi';
const MAXIMUM = 100000000;
const PRECISION = 1000;

$root = dirname(__DIR__, 2);
error_reporting(E_ALL & ~E_DEPRECATED & ~E_WARNING);
define('WIKIDOT_ROOT', "$root/wikidot-root");
set_include_path("$root/text-wiki" . PATH_SEPARATOR . "$root/wikidot-root/lib" . PATH_SEPARATOR . get_include_path());
require_once "$root/wikidot-root/lib/WDStringUtils.php";
require_once "$root/harness/ozone-stubs.php";
require_once "$root/text-wiki/Text/Wiki.php";
require_once "$root/harness/wiki-config.php";
require_once "$root/harness/pages.php";
$GLOBALS['REF_PAGES'] = ref_page_map();
$GLOBALS['REF_EXISTING_PAGES'] = array_keys(ref_page_map());
$rules = (new Text_Wiki())->rules;
$rules = array_slice($rules, 0, array_search('Tabview', $rules));

function fails($text, $limit) {
    ini_set('pcre.backtrack_limit', (string) $limit);
    return preg_replace_callback(PATTERN, fn($matches) => '', $text) === null;
}

$cases = json_decode(file_get_contents($argv[1] ?? __DIR__ . '/captures.json'), true)['cases'];
foreach (array_slice($argv, 2) ?: array_keys($cases) as $id) {
    $case = $cases[$id];
    $source = $case['saved_source'] ?? $case['source'];
    ini_set('pcre.jit', '1');
    ini_set('pcre.backtrack_limit', '1000000');
    $GLOBALS['REF_CURRENT_PAGE'] = $page = new RefPage($source, 1, array(), null, $case['slug']);
    $wiki = ref_configure_wiki(new Text_Wiki($rules));
    $wiki->vars['pageName'] = $case['slug'];
    $wiki->vars['page'] = $page;
    $wiki->parse($source);

    ini_set('pcre.jit', '0');
    ini_set('pcre.recursion_limit', (string) MAXIMUM);
    $low = 0;
    $high = PRECISION;
    while ($low < MAXIMUM && fails($wiki->source, $high)) {
        $low = $high;
        $high = min(2 * $high, MAXIMUM);
    }
    while ($low < MAXIMUM && $high - $low > PRECISION) {
        $middle = intdiv($low + $high, 2);
        if (fails($wiki->source, $middle)) {
            $low = $middle;
        } else {
            $high = $middle;
        }
    }
    echo json_encode(array('id' => $id, 'slug' => $case['slug'], 'page_id' => (string) $case['page_id'], 'revision_id' => (string) $case['revision_id'], 'timestamp' => $case['timestamp'], 'source_sha256' => $case['source_sha256'], 'bytes' => strlen($wiki->source), 'limit' => $low < MAXIMUM ? $high : null, 'live_empty' => $case['live_html'] === '')), "\n";
}

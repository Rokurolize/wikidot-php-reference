<?php
// L1g E_ALL 71-rule sweep + Target #4 surface regression driver (offline).
// Runs under strict error_reporting(E_ALL) with display_errors=stderr so any
// PHP 8.x warning, notice, or deprecation surfaces immediately on stderr.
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

$mode = $argv[1] ?? 'all';

if ($mode === 'rules') {
    $payload = json_decode((string) file_get_contents('php://stdin'), true);
    if (!is_array($payload)) {
        fwrite(STDERR, "Invalid JSON payload\n");
        exit(2);
    }
    $wiki = ref_configure_wiki(new Text_Wiki());
    $active = $wiki->rules;
    $results = array();
    foreach ($active as $rule) {
        if (!array_key_exists($rule, $payload)) {
            $results[$rule] = array('missing' => true);
            continue;
        }
        $src = str_replace("\r\n", "\n", (string) $payload[$rule]);
        // 1. Full render (Stage 1 + Stage 2 Tidy)
        $wiki->vars['footnotes'] = array();
        $wiki->vars['bibitems'] = array();
        $wiki->vars['bibitemIds'] = array();
        $wiki->vars['pageName'] = 'test-page';
        $wiki->vars['page'] = new RefPage('', 0, array('a'), null, 'test-page');
        $rendered = $wiki->transform($src, 'Xhtml');

        // 2. Stage 1 raw render
        $wiki->vars['footnotes'] = array();
        $wiki->vars['bibitems'] = array();
        $wiki->vars['bibitemIds'] = array();
        $wiki->vars['pageName'] = 'test-page';
        $wiki->vars['page'] = new RefPage('', 0, array('a'), null, 'test-page');
        $wiki->currentFormat = 'Xhtml';
        $wiki->parse($src);
        $raw = $wiki->renderRaw('Xhtml');
        $wiki->currentFormat = null;

        // 3. Tokens mode (currentFormat unset, matching batch.php tokens)
        $wTok = ref_configure_wiki(new Text_Wiki());
        $wTok->vars['footnotes'] = array();
        $wTok->vars['bibitems'] = array();
        $wTok->vars['bibitemIds'] = array();
        $wTok->vars['pageName'] = 'test-page';
        $wTok->vars['page'] = new RefPage('', 0, array('a'), null, 'test-page');
        $wTok->parse($src);

        $results[$rule] = array(
            'render_len' => strlen((string) $rendered),
            'raw_len' => strlen((string) $raw),
            'token_count' => count($wTok->tokens),
        );
    }
    echo json_encode(array(
        'active_count' => count($active),
        'active_rules' => $active,
        'results' => $results,
    )), "\n";
    exit(0);
}

if ($mode === 'target4') {
    $checks = array();

    // 1. WDStringUtils::toUnixName null safety & transliteration invariants
    $checks['wd_null'] = (WDStringUtils::toUnixName(null) === '');
    $checks['wd_empty'] = (WDStringUtils::toUnixName('') === '');
    $checks['wd_basic'] = (WDStringUtils::toUnixName("O5\xe2\x80\x99s \xc3\x84pfel \xc5\x81ukasz \xc5\x9blimak") === 'o5s-aepfel-lukasz-slimak');
    // REFCORR133 (#233): superseded L1g 193-key count (+8 missing live keys -> 201).
    $checks['wd_convert_count'] = (count(WDStringUtils::$CONVERT_ARRAY) === 201);

    // 2. mkdirfull null/empty guard
    mkdirfull(null);
    mkdirfull('');
    $checks['mkdirfull_guarded'] = true;

    // 3. ref_page_id null safety
    $checks['ref_page_id_null'] = (ref_page_id(null) === 1000);
    $checks['ref_page_id_str'] = (ref_page_id('start') === (1000 + crc32('start') % 1000));

    // 4. RefPage null-safe getters
    $rp = new RefPage(null, 1, null, null, null);
    $checks['refpage_null_safe'] = (
        $rp->getSource() === ''
        && $rp->getTagsAsArray() === array()
        && $rp->getUnixName() === ''
        && $rp->getName() === ''
        && $rp->getTitleOrUnixName() === ''
    );

    // 5. RefSite / RefWikiSite interface parity
    $rs = new RefSite();
    $rws = new RefWikiSite();
    $checks['site_parity'] = (
        $rs->getSiteId() === 1
        && $rs->getUnixName() === 'sandbox'
        && $rs->getLocalFilesPath() === WIKIDOT_ROOT . '/tmp'
        && $rws->getSiteId() === 1
        && $rws->getUnixName() === 'sandbox'
        && $rws->getLocalFilesPath() === WIKIDOT_ROOT . '/tmp'
    );

    // 6. DB_PagePeer null/false guards
    $peer = DB_PagePeer::instance();
    $checks['page_peer_null_name'] = ($peer->selectByName(1, null) === null);
    $checks['page_peer_null_pk'] = (
        $peer->selectByPrimaryKey(null) === null
        && $peer->selectByPrimaryKey(false) === null
        && $peer->selectByPrimaryKey('') === null
    );
    $checks['page_peer_null_site_name'] = ($peer->selectBySiteAndName(null, null) === null);

    // 7. ModuleManager null guard
    $mm = ModuleManager::instance();
    $checks['module_null'] = ($mm->canWikiUseModule('sandbox', null) === false);
    $checks['module_rate'] = ($mm->canWikiUseModule('sandbox', 'Rate') === true);

    // 8. Criteria null column & getOrders + DB_FilePeer filename sorting
    $c = new Criteria();
    $c->add(null, 'v');
    $checks['criteria_null_col'] = ($c->getCondition(null) === 'v');
    $GLOBALS['REF_FILES'] = array(77 => array('zebra.png', 'alpha.png', 'mid.png'));
    $cAsc = new Criteria();
    $cAsc->add('page_id', 77);
    $cAsc->addOrderAscending('filename');
    $firstAsc = DB_FilePeer::instance()->selectOne($cAsc);
    $allAsc = array_map(function ($f) { return $f->getFilename(); }, DB_FilePeer::instance()->select($cAsc));
    $cDesc = new Criteria();
    $cDesc->add('page_id', 77);
    $cDesc->addOrderDescending('filename');
    $allDesc = array_map(function ($f) { return $f->getFilename(); }, DB_FilePeer::instance()->select($cDesc));
    unset($GLOBALS['REF_FILES']);
    $checks['file_peer_order_asc'] = ($firstAsc !== null && $firstAsc->getFilename() === 'alpha.png' && $allAsc === array('alpha.png', 'mid.png', 'zebra.png'));
    $checks['file_peer_order_desc'] = ($allDesc === array('zebra.png', 'mid.png', 'alpha.png'));

    // 9. FlickrHandler null photoId & URL encoding in buildPhotoURL
    $GLOBALS['REF_FLICKR'] = array('123' => array('_attributes' => array('server' => '1', 'id' => '123', 'secret' => 'abc')));
    $fh = FlickrHandler::instance();
    $checks['flickr_null_id'] = ($fh->photos_getInfo(null) === null);
    $checks['flickr_normal_url'] = ($fh->buildPhotoURL($GLOBALS['REF_FLICKR']['123']) === 'http://static.flickr.com/1/123_abc.jpg');
    $evil = array('_attributes' => array('server' => '1" onclick="x', 'id' => '2', 'secret' => '3'));
    $checks['flickr_encoded_url'] = (strpos($fh->buildPhotoURL($evil), '"') === false);
    unset($GLOBALS['REF_FLICKR']);

    // 10. WDRenderUtils::renderUser non-array options & HTML escaping
    $u = new RefOzoneUser(42, 'A & "B" <C>', 'a-b');
    $plain = WDRenderUtils::renderUser($u, null);
    $checks['render_user_null_opts'] = (strpos($plain, 'A &amp; &quot;B&quot; &lt;C&gt;') !== false && strpos($plain, 'avatarhover') === false);

    // 11. wikiPageExists when REF_EXISTING_PAGES is unset or non-array
    $savedExisting = $GLOBALS['REF_EXISTING_PAGES'];
    unset($GLOBALS['REF_EXISTING_PAGES']);
    $unsetRes = wikiPageExists('start');
    $GLOBALS['REF_EXISTING_PAGES'] = 'not-an-array';
    $nonArrayRes = wikiPageExists('start');
    $GLOBALS['REF_EXISTING_PAGES'] = $savedExisting;
    $checks['wiki_page_exists_unset'] = ($unsetRes === false && $nonArrayRes === false);

    echo json_encode($checks), "\n";
    exit(0);
}

fwrite(STDERR, "Unknown mode: {$mode}\n");
exit(2);

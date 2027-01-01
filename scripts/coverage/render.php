<?php
// These are dispatch and settings contracts. HTML expectations for saved
// syntax come from the hashed archive records, never from local renders.
// Legacy token producers can still inject a site and a deployment domain.
class GlobalProperties {
    public static $URL_DOMAIN = 'example.invalid';
}

function checkRenderOptions() {
    $w = new Text_Wiki();
    $w->vars['footnotes'] = array();
    $w->loadFormatObj('Xhtml');
    $dispatch = function ($name, $options, $conf = array()) use ($w) {
        $w->loadRenderObj('Xhtml', $name);
        $r = $w->renderObj[$name];
        $saved = $r->conf;
        try {
            $r->conf = array_replace($saved, $conf);
            $value = $r->token($options);
            checkContract(is_string($value), "non-string response from $name");
            return $value;
        } finally {
            $r->conf = $saved;
        }
    };
    foreach (array('Tableadv', 'Deflist', 'Form', 'Footnoteblock') as $rule) {
        checkContract($dispatch($rule, array('type' => 'unsupported')) === '', 'unsupported subtype ' . $rule);
    }
    checkContract($dispatch('Module', array('moduleName' => 'Comments')) === "\xC3\xBEmodule \"Comments\"\xC3\xBE", 'caller-managed module');
    $dispatch('Anchor', array('type' => 'start'));
    $dispatch('Bibcite', array('label' => 'unknown'));
    $dispatch('Html', array('text' => 'x'));
    $dispatch('List', array('type' => 'number_list_start', 'format' => 'i'));
    $mark = 'fixture-marker';
    foreach (array(
        array('Toc', array('type'=>'item_start', 'id'=>'abc', 'level'=>1), 'css_item'),
        array('Url', array('type'=>'inline', 'href'=>'https://example.org/a.png'),
            'css_img', array('images'=>true, 'img_ext'=>array('png'))),
    ) as $item) {
        list($rule, $opts, $key) = $item;
        $output = $dispatch($rule, $opts, array($key => $mark) + ($item[3] ?? array()));
        checkContract(str_contains($output, $mark), $rule . ' style option');
    }
    $dispatch('Url', array('type'=>'footnote', 'href'=>'https://example.org', 'text'=>'x'), array('css_footnote'=>null));
    $dispatch('Interwiki', array('site'=>'s', 'page'=>'p', 'text'=>'x'), array('sites'=>array('s'=>'/')));
    foreach (array(
        array('Image', array('src'=>'a.png', 'attr'=>array())),
        array('File', array('file'=>'a.png', 'anchor'=>'')),
        array('Gallery', array()),
        array('Gallery', array('sources'=>': a.png')),
    ) as [$rule, $opts]) {
        ref_reset_stubs();
        $dispatch($rule, $opts, array('no_local'=>true));
        checkContract(!ref_stubs_hit(), 'no_local should avoid page lookup');
    }
    $dispatch('Gallery', array());
    $dispatch('Image', array('src'=>':first', 'attr'=>array()));
    $link = array('page'=>'p', 'text'=>'x y', 'anchor'=>'', 'extra'=>'', 'textFromTitle'=>false);
    $dispatch('Freelink', $link, array('pages'=>array('p'), 'view_url'=>'/'));
    foreach (array('before','after') as $pos) {
        $opts = array('pages'=>array(), 'new_url'=>'/', 'css_new'=>null, 'new_text'=>$mark, 'new_text_pos'=>$pos);
        $out = $dispatch('Freelink', $link, $opts);
        checkContract(str_contains($out, $mark), 'configured missing-page marker');
    }
    $dispatch('Freelink', $link, array('pages'=>array(), 'new_url'=>''));
    $w->loadRenderObj('Xhtml','File');
    $resolver = new ReflectionMethod($w->renderObj['File'], 'resolvePageSegment');
    foreach (array(
        new class { function getName() { return 'fixture'; } },
        new class { function getTitleOrUnixName() { return 'fixture'; } },
        (object) array('name'=>'fixture'),
    ) as $page) {
        $w->vars['page'] = $page;
        checkContract($resolver->invoke($w->renderObj['File']) === 'fixture', 'page-name fallback');
    }
}

function checkStage2CrossCallState() {
    // Cross-call state safety: an error, a NUL byte, or invalid UTF-8 in one
    // document must never suppress or alter repair of the next document.
    $poison = array('<bogus>x</bogus>', "<p>a\0b</p>", "<p>bad \xFF\xFE utf8</p>");
    foreach ($poison as $first) {
        Text_Wiki_Internal_Stage2Purifier::purifyStage2($first);
        checkContract(Text_Wiki_Internal_Stage2Purifier::purifyStage2('<p>ok') === '<p>ok</p>',
            'Stage 2 state after ' . bin2hex($first));
        checkContract(Text_Wiki_Internal_Stage2Purifier::purifyStage2('<p>still ok') === '<p>still ok</p>',
            'Stage 2 repeated state after ' . bin2hex($first));
    }
    checkContract(Text_Wiki_Internal_Stage2Purifier::purifyStage2("<p>a\0b</p>") === '<p>ab</p>',
        'Stage 2 NUL parse buffer');
}

function checkArchivedRenderers() {
    $archive = function ($group, $key) {
        $path = dirname(__DIR__, 2) . "/conformance/$group/captures.json";
        $row = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR)[$key];
        checkContract($row['saved_source_matches'] && hash('sha256', $row['html']) === $row['html_sha256']
            && hash('sha256', $row['source']) === $row['source_sha256'], 'archive integrity');
        return $row;
    };
    $w = ref_configure_wiki(new Text_Wiki());
    $row = $archive('refval/user', 'p05');
    $GLOBALS['REF_USERS']['nonexistent-refval-xyz-99999'] = null;
    checkContract($w->transform($row['source']) === $row['html'], 'missing user');
    unset($GLOBALS['REF_USERS']['nonexistent-refval-xyz-99999']);
    $row = $archive('inline2/color', 'c21');
    checkContract($w->transform($row['source']) === $row['html'], 'literal invalid color');
}

// The live Flickr lookups in REFCORR376/378 failed even for the public photo,
// so Image.php and Gallery.php success branches have no saved-page oracle.
// This contract injects the harness FlickrHandler response fixture and checks
// only the reference's own response handling: buildPhotoURL supplies src and
// urls.url[0]._value becomes the link. The fixture shape is defined here.
function checkFlickrSuccessPaths() {
    $w = new Text_Wiki();
    $w->vars['footnotes'] = array();
    $w->loadFormatObj('Xhtml');
    $GLOBALS['REF_FLICKR'] = array(
        '55706818220' => array(
            '_attributes' => array('server' => '65535', 'id' => '55706818220', 'secret' => 'abc123'),
            'urls' => array('url' => array(array('_value' => 'https://www.flickr.com/photos/nasahqphoto/55706818220/'))),
        ),
    );
    try {
        $w->loadRenderObj('Xhtml', 'Image');
        $image = $w->renderObj['Image']->token(array(
            'src' => 'flickr:55706818220_abc123',
            'attr' => array(),
        ));
        checkContract(str_contains($image, 'src="http://static.flickr.com/65535/55706818220_abc123.jpg"'), 'flickr image URL');
        checkContract(str_contains($image, 'href="https://www.flickr.com/photos/nasahqphoto/55706818220/"'), 'flickr image link');
        $w->loadRenderObj('Xhtml', 'Gallery');
        $gallery = $w->renderObj['Gallery']->token(array(
            'sources' => ": flickr:55706818220 alt=\"flickr-photo\"",
            'size' => 'medium',
        ));
        checkContract(str_contains($gallery, 'src="http://static.flickr.com/65535/55706818220_abc123.jpg"'), 'flickr gallery URL');
        checkContract(str_contains($gallery, 'href="https://www.flickr.com/photos/nasahqphoto/55706818220/"'), 'flickr gallery link');
    } finally {
        unset($GLOBALS['REF_FLICKR']);
    }
}

function checkEmbedPatternMerge() {
    $tmp = sys_get_temp_dir() . '/tw-embed-' . bin2hex(random_bytes(8));
    $dir = $tmp . '/conf/wikiparser/embed';
    mkdir($dir, 0777, true);
    try {
        file_put_contents($dir . '/a.php', "<?php \$patterns = array('/first/');\n");
        file_put_contents($dir . '/b.php', "<?php \$patterns = array('/second/');\n");
        $root = dirname(__DIR__, 2);
        $code = sprintf(
            'define("WIKIDOT_ROOT", %s); set_include_path(%s . PATH_SEPARATOR . get_include_path()); require_once "Text/Wiki.php"; require_once "Text/Wiki/Render/Xhtml/Embed.php"; $e = new Text_Wiki_Render_Xhtml_Embed(new Text_Wiki()); echo json_encode($e->_patterns);',
            var_export($tmp, true),
            var_export($root . '/text-wiki', true)
        );
        $lines = array();
        $exit = 0;
        exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code), $lines, $exit);
        checkContract($exit === 0, 'embed pattern merge subprocess failed');
        $patterns = json_decode(implode("\n", $lines), true);
        checkContract($patterns === array('/first/', '/second/'), 'embed pattern merge');
    } finally {
        @unlink($dir . '/a.php');
        @unlink($dir . '/b.php');
        @rmdir($dir);
        @rmdir($tmp . '/conf/wikiparser');
        @rmdir($tmp . '/conf');
        @rmdir($tmp);
    }
}

function checkLegacyRendererContracts() {
    // These renderers intentionally return null for token types they do not
    // own. Exercise that compatibility surface directly without introducing
    // parser syntax whose saved-page behavior would become an oracle claim.
    $w = new Text_Wiki();
    $w->vars['footnotes'] = array(1 => 'fixture');
    $w->loadFormatObj('Xhtml');
    $dispatch = function ($name, $options) use ($w) {
        $w->loadRenderObj('Xhtml', $name);
        $value = $w->renderObj[$name]->token($options);
        checkContract($value === null, 'unsupported legacy token ' . $name);
    };
    foreach (array(
        'Bibitem', 'Bibliography', 'Center', 'Collapsible', 'Div', 'Divalign',
        'Emphasis', 'Footnoteblock', 'Footnoteitem', 'Heading', 'Note',
        'Paragraph', 'Size', 'Span', 'Strikethrough', 'Strong', 'Subscript',
        'Superscript', 'Table', 'Toc', 'Tt', 'Underline',
    ) as $name) {
        $dispatch($name, array('type' => 'unsupported', 'args' => array()));
    }
}

function checkTextHighlighterContracts() {
    $root = dirname(__DIR__, 2);
    set_include_path($root . '/wikidot-root/lib/Text_Highlighter' . PATH_SEPARATOR . get_include_path());
    require_once 'Text/Highlighter/Renderer.php';
    require_once 'Text/Highlighter/Renderer/Html.php';
    require_once 'Text/Highlighter.php';

    $factory = new Text_Highlighter();
    $missing = $factory->factory('definitely_missing_language');
    checkContract($missing instanceof PEAR_Error, 'unknown highlighter error');
    checkContract($missing->getMessage() !== '', 'PEAR error message');
    $factoryRenderer = new Text_Highlighter_Renderer();
    $factory->setRenderer($factoryRenderer);
    $renderer = new Text_Highlighter_Renderer();
    checkContract($renderer->preprocess('x') === 'x', 'base renderer preprocess');
    $renderer->reset();
    $renderer->acceptToken('x', 'y');
    $renderer->finalize();
    checkContract($renderer->getOutput() === null, 'base renderer output');

    $html = new Text_Highlighter_Renderer_Html(array(
        'numbers' => HL_NUMBERS_LI, 'tabsize' => 2, 'use_language' => true,
    ));
    $html->reset();
    $html->setCurrentLanguage('php');
    $html->preprocess("a\r\n\t\n");
    $html->acceptToken('code', "a  b\n");
    $html->acceptToken('code', 'c');
    $html->finalize();
    checkContract(str_contains($html->getOutput(), '<ol class="hl-main">'), 'HTML list renderer');
    $table = new Text_Highlighter_Renderer_Html(array('numbers' => HL_NUMBERS_TABLE));
    $table->reset();
    $table->acceptToken('code', "a\nb");
    $table->finalize();
    checkContract(str_contains($table->getOutput(), 'hl-gutter'), 'HTML table renderer');
    $invalid = new Text_Highlighter_Renderer_Html(array('numbers' => 99));
    $invalid->reset();

    $conditional = new class extends Text_Highlighter {
        public function runConditions($defines) {
            $this->_options = array('defines' => $defines);
            $this->_conditions = array('feature' => array(
                array('enabled', true), array('disabled', false),
            ));
            $this->_disabled = array();
            $this->_checkDefines();
            return $this->_disabled;
        }
        public function runTokenBranches($kind) {
            $this->_state = 0;
            $this->_pos = 0;
            $this->_str = $kind === 'parts' ? 'yz' : 'x';
            $this->_len = strlen($this->_str);
            $this->_endpattern = '';
            $this->_lastinner = 'inner';
            $this->_lastdelim = 'delim';
            $this->_stack = array();
            $this->_tokenStack = array();
            $this->_regs = array(0 => $kind === 'parts' ? '/((x)?(y)z)/' : '/((x))/');
            $this->_counts = array(0 => array($kind === 'parts' ? 2 : 0));
            $this->_states = array(0 => array(-1));
            $this->_delim = array(0 => array('open'));
            $this->_inner = array(0 => array('inner'));
            $this->_parts = $kind === 'parts' ? array(0 => array(0 => array(1 => 'part'))) : array();
            $this->_keywords = array(0 => array(0 => array('blocked' => '/x/')));
            $this->_disabled = $kind === 'disabled' ? array('blocked' => true) : array();
            $this->_kwmap = array('blocked' => 'blocked');
            $this->_end = array(0 => '', 1 => '');
            $this->_subst = array(0 => array(true));
            if ($kind === 'substitute') {
                $this->_states = array(0 => array(1));
                $this->_counts = array(0 => array(3));
            }
            return $this->_getToken();
        }
    };
    checkContract($conditional->runConditions(array('feature')) === array('disabled' => true), 'enabled conditions');
    checkContract($conditional->runConditions(array()) === array('enabled' => true), 'disabled conditions');
    $conditional->runTokenBranches('parts');
    $conditional->runTokenBranches('disabled');
    $conditional->runTokenBranches('substitute');

    // Generated lexers exercise conditional defines, split regex parts,
    // disabled keyword groups, and substituted end patterns.
    foreach (array('PHP', 'PYTHON', 'XML', 'SQL', 'JAVASCRIPT') as $language) {
        $highlighter = $factory->factory($language, array('defines' => array('unicode')));
        checkContract(!PEAR::isError($highlighter), 'known highlighter ' . $language);
        $highlighter->highlight("<?php /* x */ {\n  \\$value = [1];\n} ?>");
    }
}

checkRenderOptions();
checkStage2CrossCallState();
checkFlickrSuccessPaths();
checkEmbedPatternMerge();
checkArchivedRenderers();
checkLegacyRendererContracts();
checkTextHighlighterContracts();

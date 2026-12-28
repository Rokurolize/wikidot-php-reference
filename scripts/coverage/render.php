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

checkRenderOptions();
checkFlickrSuccessPaths();
checkEmbedPatternMerge();
checkArchivedRenderers();

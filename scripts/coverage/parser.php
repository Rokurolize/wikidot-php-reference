<?php
// Stage-one tests use the rule's native token representation. No
// intermediate stream here is an oracle for saved HTML.
function ruleFor($w, $rule) {
    $w->loadParseObj($rule);
    return $w->parseObj[$rule];
}

function checkRuleSettings() {
    $w = ref_configure_wiki(new Text_Wiki());
    checkContract((new Text_Wiki_Parse($w))->process(array('bytes')) === 'bytes', 'base callback');
    $w->currentFormat = 'XhtmlEditable';
    $toc = ruleFor($w, 'Toc')->process(array('[[toc]]', '', ''));
    checkContract(str_contains($toc, $w->delim), 'editable toc placeholder');
    checkContract(ruleFor($w, 'Iftags')->process(array('', '', '')) === '', 'no page dependency');
    $w->setParseConf('Url', 'post_vars', true);
    $w->source = '[*%%path%% text]';
    ruleFor($w, 'Url')->parse();
    checkContract(!str_contains($w->source, '%%path%%'), 'post variable claimed');
}

checkRuleSettings();

function checkDispatchNeedles() {
    // Comment.php strips Prefilter's leading newline, so offset-zero needles
    // must still fire for rules whose regexes accept offset zero.
    $cases = array(
        '[!--x--]* item' => "<ul>\n<li>item</li>\n</ul>",
        '[!--x--]+ heading' => '<h1 id="toc0"><span>heading</span></h1>',
        '[!--x--]= centered' => '<p style="text-align: center;">centered</p>',
        '[!--x--]> quoted' => '<p>&gt; quoted</p>',
    );
    foreach ($cases as $src => $expected) {
        $w = ref_configure_wiki(new Text_Wiki());
        checkContract($w->transform($src) === $expected, 'needle at offset zero: ' . $src);
    }

    $w = new Text_Wiki(array('Raw'));
    $w->delim = "\xFE";
    $w->parse("\xFE<hello>\xFE");
    checkContract(($w->tokens[1] ?? null) === array('Form', array('text' => 'hello')),
        'custom delimiter tokenized by Raw rule');

    // An explicitly empty scheme list leaves an empty alternative in Url's
    // regex; its historical scan still matches, so the fast path must not skip it.
    $w = ref_configure_wiki(new Text_Wiki());
    $w->parseConf['Url']['schemes'] = array();
    $out = $w->transform('http://example.com [http://example.org Descr] [[#anchor label]]');
    checkContract($out === '5<a href="http://example.com">http://example.com</a> 7 8]9',
        'empty Url scheme list preserves historical scan');
    $w = ref_configure_wiki(new Text_Wiki());
    $w->parseConf['Url']['schemes'] = array('FOO://');
    checkContract($w->transform('FOO://example.com') === '<p><a href="FOO://example.com">FOO://example.com</a></p>',
        'custom Url scheme without bracket trigger');

    // Direct rule invocation also takes the cheap guard before scanning.
    $w = ref_configure_wiki(new Text_Wiki());
    $w->source = 'no footnote constructs here';
    ruleFor($w, 'Footnoteblock')->parse();
    checkContract($w->source === 'no footnote constructs here' && $w->tokens === array(),
        'footnoteblock direct-call guard');
    $w->source = 'no raw constructs here';
    ruleFor($w, 'Raw')->parse();
    checkContract($w->source === 'no raw constructs here' && $w->tokens === array(),
        'raw direct-call guard');
}

checkDispatchNeedles();

function checkReplacementParseClass() {
    // Defined only after all stock parse contracts have run: an already
    // defined replacement class must not be skipped by stock needles.
    if (!class_exists('Text_Wiki_Parse_Strong', false)) {
        class Text_Wiki_Parse_Strong extends Text_Wiki_Parse {
            function parse() {
                $this->wiki->source = preg_replace_callback('/BOLD/', function ($m) {
                    return $this->wiki->addToken('Strong', array('type' => 'start'))
                        . $m[0]
                        . $this->wiki->addToken('Strong', array('type' => 'end'));
                }, $this->wiki->source);
            }
        }
    }
    $w = new Text_Wiki(array('Strong'));
    $w->parse('BOLD');
    checkContract(count($w->tokens) === 2
        && ($w->tokens[1] ?? null) === array('Strong', array('type' => 'start'))
        && ($w->tokens[2] ?? null) === array('Strong', array('type' => 'end')),
        'replacement parse class runs without stock needles');
}

checkReplacementParseClass();

function checkCustomParsePath() {
    // A caller-added parse path also disables stock dispatch fast paths.
    $dir = sys_get_temp_dir() . '/tw-parse-path-' . bin2hex(random_bytes(6));
    mkdir($dir);
    try {
        file_put_contents($dir . '/Superscript.php',
            '<?php class Text_Wiki_Parse_Superscript extends Text_Wiki_Parse { '
            . 'function parse() { $this->wiki->source = preg_replace_callback("/CUSTOM/", '
            . 'fn($m) => $this->wiki->addToken("Superscript", array("type" => "start"))'
            . ' . "CUSTOM" . $this->wiki->addToken("Superscript", array("type" => "end")), '
            . '$this->wiki->source); } }');
        $w = new Text_Wiki(array('Superscript'));
        $w->addPath('parse', $dir);
        $w->parse('CUSTOM');
        checkContract(count($w->tokens) === 2
            && ($w->tokens[1] ?? null) === array('Superscript', array('type' => 'start'))
            && ($w->tokens[2] ?? null) === array('Superscript', array('type' => 'end')),
            'custom parse path runs without stock needles');
    } finally {
        @unlink($dir . '/Superscript.php');
        @rmdir($dir);
    }
}

checkCustomParsePath();

function checkSequentialParseConfTiming() {
    // Base constructs every enabled rule on the first parse, snapshotting
    // parseConf there. Direct mutation after that first parse must not
    // change either the needle probes or the later lazy construction.
    $w = ref_configure_wiki(new Text_Wiki());
    $w->parse('plain');
    $w->parseConf['Url']['schemes'] = array('x://');
    $w->parse('x://abc');
    $urlTokens = array_filter($w->tokens, fn($t) => $t[0] === 'Url');
    checkContract(count($w->tokens) === 15 && $urlTokens === array(),
        'deferred rule keeps first-parse Url scheme snapshot');

    // setParseConf() invalidates the snapshot, matching base's unset($parseObj).
    $w->setParseConf('Url', 'schemes', array('x://'));
    $w->parse('x://abc');
    $urlTokens = array_filter($w->tokens, fn($t) => $t[0] === 'Url');
    checkContract(count($w->tokens) === 16 && count($urlTokens) === 1,
        'setParseConf invalidates deferred Url scheme snapshot');

    // A rule constructed on the first parse keeps that snapshot until
    // setParseConf() invalidates it: the live parseConf must not make the
    // already-constructed object skip its default-scheme scan.
    $w = ref_configure_wiki(new Text_Wiki());
    $w->parse('http://abc');
    $w->parseConf['Url']['schemes'] = array('x://');
    $w->parse('http://def');
    $urlTokens = array_filter($w->tokens, fn($t) => $t[0] === 'Url');
    checkContract(count($w->tokens) === 16 && count($urlTokens) === 1,
        'constructed rule keeps constructor-time Url schemes');
    $w->parse('x://abc');
    checkContract(count($w->tokens) === 15, 'constructed rule ignores live scheme mutation');
    $w->setParseConf('Url', 'schemes', array('x://'));
    $w->parse('x://abc');
    checkContract(count($w->tokens) === 16, 'setParseConf reconstructs stock rule');

    // Deferred construction must preserve exact key presence for null values.
    $w = ref_configure_wiki(new Text_Wiki());
    $w->parseConf['Url'] = null;
    $w->parse('plain');
    $w->parse('http://abc');
    $urlTokens = array_filter($w->tokens, fn($t) => $t[0] === 'Url');
    checkContract(array_key_exists('Url', $w->parseConf) && $w->parseConf['Url'] === null
        && count($urlTokens) === 1, 'deferred construction preserves null parseConf key');
}

checkSequentialParseConfTiming();

function checkVirtualParseOverrides() {
    // Subclasses may override the virtual loaders; stock needles must not
    // skip the resulting custom rule implementations.
    if (!class_exists('CustomStrongRule', false)) {
        class CustomStrongRule extends Text_Wiki_Parse {
            function parse() {
                $this->wiki->source = preg_replace_callback('/BOLD/', function ($m) {
                    return $this->wiki->addToken('Strong', array('type' => 'start'))
                        . $m[0]
                        . $this->wiki->addToken('Strong', array('type' => 'end'));
                }, $this->wiki->source);
            }
        }
        class VirtualLoadWiki extends Text_Wiki {
            function loadParseObj($rule) {
                $rule = ucwords(strtolower($rule));
                if ($rule === 'Strong') {
                    $this->parseObj[$rule] = new CustomStrongRule($this);
                    return;
                }
                parent::loadParseObj($rule);
            }
        }
    }
    $w = new VirtualLoadWiki(array('Strong'));
    $w->parse('BOLD');
    checkContract(count($w->tokens) === 2
        && ($w->tokens[1] ?? null) === array('Strong', array('type' => 'start'))
        && ($w->tokens[2] ?? null) === array('Strong', array('type' => 'end')),
        'virtual loadParseObj override runs without stock needles');

    $dir = sys_get_temp_dir() . '/tw-findfile-' . bin2hex(random_bytes(6));
    mkdir($dir);
    try {
        file_put_contents($dir . '/Button.php',
            '<?php class Text_Wiki_Parse_Button extends Text_Wiki_Parse { '
            . 'function parse() { $this->wiki->source = preg_replace_callback("/CUSTOM/", '
            . 'fn($m) => $this->wiki->addToken("Button", array("type" => "start"))'
            . ' . "CUSTOM" . $this->wiki->addToken("Button", array("type" => "end")), '
            . '$this->wiki->source); } }');
        if (!class_exists('VirtualFindWiki', false)) {
            class VirtualFindWiki extends Text_Wiki {
                public $customDir;
                function findFile($type, $file) {
                    if ($type === 'parse' && is_file($this->customDir . '/' . $file)) {
                        return $this->customDir . '/' . $file;
                    }
                    return parent::findFile($type, $file);
                }
            }
        }
        $w = new VirtualFindWiki(array('Button'));
        $w->customDir = $dir;
        $w->parse('CUSTOM');
        checkContract(count($w->tokens) === 2
            && ($w->tokens[1] ?? null) === array('Button', array('type' => 'start'))
            && ($w->tokens[2] ?? null) === array('Button', array('type' => 'end')),
            'virtual findFile override runs without stock needles');
    } finally {
        @unlink($dir . '/Button.php');
        @rmdir($dir);
    }
}

checkVirtualParseOverrides();

function checkMetacharacterDelimiter() {
    // Stock rules interpolate $delim into regexes unquoted, so a regex
    // metacharacter delimiter must never be short-circuited by literal probes.
    checkContract(Text_Wiki::isLiteralParseDelimiter("\xFF")
        && Text_Wiki::isLiteralParseDelimiter('a_1')
        && !Text_Wiki::isLiteralParseDelimiter('')
        && !Text_Wiki::isLiteralParseDelimiter('.')
        && !Text_Wiki::isLiteralParseDelimiter('\\')
        && !Text_Wiki::isLiteralParseDelimiter('/')
        && !Text_Wiki::isLiteralParseDelimiter('+')
        && !Text_Wiki::isLiteralParseDelimiter('#')
        && !Text_Wiki::isLiteralParseDelimiter('-')
        && !Text_Wiki::isLiteralParseDelimiter('@'),
        'literal delimiter classification');

    $w = new Text_Wiki(array('Delimiter'));
    $w->delim = '.';
    $w->parse('abc');
    checkContract(count($w->tokens) === 3
        && $w->tokens[1] === array('Delimiter', array('text' => '.'))
        && $w->tokens[2] === array('Delimiter', array('text' => '.'))
        && $w->tokens[3] === array('Delimiter', array('text' => '.')),
        'regex-metacharacter delim in Delimiter rule');

    $w = new Text_Wiki(array('Raw'));
    $w->delim = '.';
    $w->parse('a<hello>b');
    checkContract(count($w->tokens) === 1 && $w->tokens[1] === array('Form', array('text' => 'hello')),
        'regex-metacharacter delim in Raw rule');

    $w = new Text_Wiki(array('Paragraph'));
    $w->delim = '.';
    $w->loadParseObj('Heading');
    $w->loadParseObj('Paragraph');
    $w->addToken('Heading', array('type' => 'start'));
    checkContract($w->parseObj['Paragraph']->process(array("a1b\n\n")) === "a1b\n\n",
        'regex-metacharacter delim in Paragraph rule');
}

checkMetacharacterDelimiter();

function checkDelimiterCapture() {
    $w = new Text_Wiki(array('Delimiter'));
    $w->parse('plain');
    $w->delim = "\xFE";
    $w->parse("a\xFEb");
    checkContract($w->tokens === array(), 'first parse captures constructor delimiter');

    $w = new Text_Wiki(array('Delimiter'));
    $w->parse("a\xFFb");
    $w->delim = "\xFE";
    $w->parse("a\xFFb");
    checkContract($w->tokens === array(1 => array('Delimiter', array('text' => "\xFE"))),
        'constructed Delimiter keeps captured delimiter');

    $w = new Text_Wiki(array('Delimiter'));
    $w->parse('plain');
    $w->delim = "\xFE";
    $w->setParseConf('Delimiter', 'probe', 1);
    $w->parse("a\xFEb");
    checkContract($w->tokens === array(1 => array('Delimiter', array('text' => "\xFE"))),
        'setParseConf reconstructs Delimiter with live delimiter');

    $w = new Text_Wiki(array('Delimiter'));
    $w->parse('plain');
    $w->delim = "\xFE";
    $w->addPath('parse', $w->getPath('parse')[0]);
    $w->parse("a\xFEb");
    checkContract($w->tokens === array(1 => array('Delimiter', array('text' => "\xFE"))),
        'addPath reconstructs Delimiter with live delimiter');

    foreach (array('.' => 5, '\\' => 0, '/' => 0, '#' => 1, '@' => 1, '' => 5) as $d => $count) {
        $expected = array();
        for ($i = 1; $i <= $count; $i++) {
            $expected[$i] = array('Delimiter', array('text' => $d));
        }
        $w = new Text_Wiki(array('Delimiter'));
        $w->delim = $d;
        $w->parse('a.b' . $d . 'c');
        checkContract($w->tokens === $expected,
            'metacharacter delimiter: ' . bin2hex($d));

        $w = new Text_Wiki(array('Delimiter'));
        $w->parse('plain');
        $w->delim = $d;
        $w->parse('a.b' . $d . 'c');
        checkContract($w->tokens === array(),
            'metacharacter delimiter capture: ' . bin2hex($d));
    }

    // Rules that interpolate $delim into constructor-time regexes must keep
    // their first-parse delimiter when the live delimiter becomes '.', which
    // would otherwise truncate URLs and break [[iframe ...]] entirely.
    $w = ref_configure_wiki(new Text_Wiki());
    $w->parse('plain');
    $w->delim = '.';
    $w->parse('http://example.com [http://example.org Label]');
    $urlTokens = array_values(array_filter($w->tokens, fn($t) => $t[0] === 'Url'));
    checkContract($w->delim === '.' && $urlTokens === array(
        array('Url', array('type' => 'descr', 'href' => 'http://example.org', 'text' => 'Label')),
        array('Url', array('type' => 'inline', 'href' => 'http://example.com', 'text' => 'http://example.com')),
    ), 'deferred Url keeps first-parse delimiter under metacharacter mutation');

    $iframeToken = array('Iframe', array('src' => 'http://example.com/embed',
        'align' => '', 'frameborder' => '', 'height' => '', 'scrolling' => '',
        'width' => '', 'class' => '', 'style' => ''));
    $w = ref_configure_wiki(new Text_Wiki());
    $w->parse('plain');
    $w->delim = '.';
    $w->parse('[[iframe http://example.com/embed]]');
    checkContract($w->delim === '.' && ($w->tokens[1] ?? null) === $iframeToken,
        'deferred Iframe keeps first-parse delimiter under metacharacter mutation');

    foreach (array('setParseConf', 'addPath') as $reset) {
        $w = ref_configure_wiki(new Text_Wiki(array('Url')));
        $w->parse('plain');
        $w->delim = '.';
        if ($reset === 'setParseConf') {
            $w->setParseConf('Url', 'probe', 1);
        } else {
            $w->addPath('parse', $w->getPath('parse')[0]);
        }
        $w->parse('http://example.com');
        checkContract($w->delim === '.' && $w->tokens === array(
            1 => array('Url', array('type' => 'inline', 'href' => 'http://example', 'text' => 'http://example')),
        ), $reset . ' reconstructs Url with live metacharacter delimiter');

        $w = ref_configure_wiki(new Text_Wiki(array('Iframe')));
        $w->parse('plain');
        $w->delim = '.';
        if ($reset === 'setParseConf') {
            $w->setParseConf('Iframe', 'probe', 1);
        } else {
            $w->addPath('parse', $w->getPath('parse')[0]);
        }
        $w->parse('[[iframe http://example.com/embed]]');
        checkContract($w->delim === '.' && $w->tokens === array(),
            $reset . ' reconstructs Iframe with live metacharacter delimiter');
    }

    foreach (array('/', '\\') as $badDelim) {
        $w = new Text_Wiki(array('Url'));
        $w->parse('plain');
        $w->delim = $badDelim;
        $w->parse('http://example.com');
        checkContract($w->tokens === array() && ($w->source === '' || $w->source === null),
            'deferred Url preserves oracle invalid-regex clearing for ' . bin2hex($badDelim));
    }

    if (!class_exists('Text_Wiki_Parse_Setdelim', false)) {
        eval('class Text_Wiki_Parse_Setdelim extends Text_Wiki_Parse { function __construct(&$w) { parent::__construct($w); $w->delim = "~"; } }');
    }
    $w = new Text_Wiki(array('Setdelim', 'Delimiter'));
    $w->parse('a~b');
    checkContract($w->delim === '~' && $w->source === 'a~1~b' && count($w->tokens) === 1,
        'extension constructor delim mutation is preserved when no snapshot is bound');

    $w = new Text_Wiki(array('Iframe'));
    $w->delim = '\\';
    $w->parse('plain');
    $w->delim = "\xFF";
    $w->parse('plain');
    checkContract($w->source === '' || $w->source === null,
        'Iframe keeps oracle behavior after non-literal constructor delimiter');

    $w = new Text_Wiki(array('Interwiki'));
    $w->parse('plain');
    $w->delim = '/';
    $w->parse('plain');
    checkContract($w->source === null,
        'Interwiki keeps oracle invalid-regex clearing under live slash delimiter');

    $w = new Text_Wiki(array('Url'));
    $w->delim = hex2bin('5d5c34');
    $w->parse('plain');
    $w->delim = "\xFF";
    $w->parse('plain');
    checkContract($w->source === '' && $w->renderRaw() === '' && $w->render() === '',
        'Url keeps oracle described-pass clearing for unsafe captured delimiter');

    $w = ref_configure_wiki(new Text_Wiki());
    $w->delim = ';';
    $w->parse('plain');
    $w->delim = "\xFF";
    $w->parse('plain');
    checkContract($w->source === '' && count($w->tokens) === 13,
        'full pipeline keeps oracle Iframe clearing after semicolon constructor delimiter');

    $w = new Text_Wiki(array('Iframe'));
    $w->delim = ';';
    $w->parse('plain');
    $w->delim = "\xFF";
    $w->parse('plain');
    checkContract($w->source === null && $w->tokens === array(),
        'Iframe keeps oracle clearing after semicolon constructor delimiter');
}

checkDelimiterCapture();

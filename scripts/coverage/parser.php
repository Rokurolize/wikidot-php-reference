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

    // Dynamic delimiter probes must follow $this->delim, not a fixed \xFF.
    $w = new Text_Wiki(array('Delimiter'));
    $w->delim = "\xFE";
    $w->parse("a\xFEb");
    checkContract(($w->tokens[1] ?? null) === array('Delimiter', array('text' => "\xFE")),
        'custom delimiter tokenized by Delimiter rule');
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

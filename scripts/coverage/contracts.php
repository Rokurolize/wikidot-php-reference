<?php
foreach (array("OpaqueBodyInspector", "WikidotEntityCodec") as $helper) {
    require_once "Text/Wiki/Internal/$helper.php";
}
// Test internal state independently of saved-page rendering. All checks run
// even when PHP was compiled with zend.assertions=-1.
function checkContract($condition, $message) {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function checkConfiguration() {
    $w = new Text_Wiki(array('Raw'));
    checkContract($w->getParseConf('probe') === null, 'absent parser');
    checkContract($w->getFormatConf('probe') === null, 'absent format');
    $w->setParseConf('probe', array('x' => 1));
    $w->setRenderConf('probe', 'probe', array('x' => 1));
    $w->setFormatConf('probe', array('old' => 2));
    $w->setFormatConf('probe', array('x' => 1));
    $w->setFormatConf('probe', 'y', 3);
    foreach (array('Parse', 'Render', 'Format') as $type) {
        $getter = 'get' . $type . 'Conf';
        $args = $type === 'Render' ? array('probe', 'probe') : array('probe');
        $all = $w->$getter(...$args);
        checkContract($all['x'] === 1 && !isset($all['old']), $type . ' replacement');
        foreach (array('x' => 1, 'missing' => null) as $key => $value) {
            checkContract($w->$getter(...array_merge($args, array($key))) === $value, $type . ' lookup');
        }
    }
    checkContract($w->getFormatConf('probe', 'y') === 3, 'scalar overlay');
    checkContract($w->insertRule('raw') === null, 'duplicate');
    checkContract(!$w->insertRule('Code', 'Missing'), 'unknown target');
    checkContract($w->insertRule('Span') && $w->insertRule('Code', '') && $w->insertRule('Div', 'Raw'), 'insert');
    checkContract($w->rules === array('Code', 'Raw', 'Div', 'Span'), 'order');
    $w->deleteRule('Div');
    $w->changeRule('Span', 'Size');
    checkContract(!in_array('Div', $w->rules, true) && in_array('Size', $w->rules, true), 'rule changes');
    $w->disableRule('Raw');
    $w->enableRule('Raw');
    checkContract(!in_array('Raw', $w->disable, true), 'enable');
    checkContract($w->getPath('fixture') === array(), 'unknown path');
    $w->addPath('fixture', __DIR__);
    checkContract($w->getPath()['fixture'] === array(__DIR__ . '/'), 'path delimiter');
    $w->setToken(7, 'Raw', array('text' => 'a'));
    checkContract($w->getTokens() === $w->tokens && $w->getSource() === $w->source, 'accessors');
    foreach (array('loadParseObj' => array('Missing'), 'loadRenderObj' => array('Xhtml','Missing'),
                   'loadFormatObj' => array('Missing')) as $loader => $args) {
        try {
            $w->$loader(...$args);
            throw new RuntimeException('unreported missing class');
        } catch (ProcessException $e) {
            checkContract(str_contains($e->getMessage(), 'Missing'), $loader);
        }
    }
}

function checkTokenHelpers() {
    $w = new Text_Wiki();
    $opaque = Text_Wiki_Internal_OpaqueBodyInspector::class;
    $one = $w->delim . '1' . $w->delim;
    $two = $w->delim . '2' . $w->delim;
    $w->tokens = array(1 => array('Raw', array('text' => 'x')), 2 => array('Url', array('href' => 'y')));
    $w->tokenSource = array(1 => $two, 2 => 'tail');
    foreach (array(1 => 'x', 2 => 'y') as $id => $bytes) {
        checkContract($opaque::optionReplacement($w->tokens[$id]) === $bytes, 'option fallback');
    }
    foreach (array($w->delim, $one) as $bytes) {
        checkContract(!$opaque::containsAnyRule($w, $bytes, array('Absent')), 'no match');
    }
    checkContract($opaque::expandOrSuppress($w, $one.'!', array()) === array(false, 'tail!'), 'nested expansion');
    checkContract($opaque::expandOrSuppress($w, $one, array('Url')) === array(true, ''), 'propagate suppression');
    foreach (array($w->delim, $w->delim . '99' . $w->delim) as $bytes) {
        checkContract($opaque::expandOrSuppress($w, $bytes, array()) === array(false, $bytes), 'preserve unknown');
    }
    checkContract(Text_Wiki_Internal_WikidotEntityCodec::decodeRawEntityBody('a&b') === null, 'embedded ampersand');
}

checkConfiguration();
checkTokenHelpers();

function checkStreamEdges() {
    $w = new Text_Wiki(array());
    $w->setFormatConf('Xhtml', 'translate', HTML_ENTITIES);
    $w->loadFormatObj('Xhtml');
    $w->loadParseObj('Paragraph');
    $w->loadParseObj('Paragraph');
    $d = $w->delim;
    $w->tokens = array(1 => array('Missing', array()), 2 => array('Raw', array('text' => '')));
    $w->tokens[1] = array('Delimiter', array('text' => 'x'));
    $w->source = "__TW_DELIM_SENTINEL__\u{E002}" . $d.'1'.$d.'X'.$d.'bad'.$d.'Y'.$d;
    $s = $w->render();
    checkContract(str_contains($s, '__TW_DELIM_SENTINEL__') && str_contains($s, "\u{E002}"), 'sentinel collision');
    foreach (array("a��b" => 'ab', "a�{$d}2{$d}b" => 'a2b', "a�1{$d}2{$d}b" => 'ax2b', "a�99�b" => 'a99b') as $src => $out) {
        $w->source = $src;
        checkContract($w->renderRaw() === $out, 'authored delimiters pair from left to right');
    }
    // The loader is overridable. A caller may still return a PEAR error
    // rather than throwing as the default loader does.
    require_once 'PEAR.php';
    $failing = new class extends Text_Wiki {
        public function loadFormatObj($format) { return new PEAR_Error($format); }
    };
    checkContract($failing->render() instanceof PEAR_Error, 'format error propagation');
}

function checkScannerContracts() {
    foreach (array('TableadvHelper', 'WikidotPageName', 'WikidotAttrNormalizer', 'ExprEvaluator',
                   'WikidotRecursiveScanner') as $helper) {
        require_once "Text/Wiki/Internal/$helper.php";
    }
    checkContract(Text_Wiki_Internal_TableadvHelper::buildAttrs(array('data-?' => 'x'), 'cell') === array(), 'bad key');
    checkContract(Text_Wiki_Internal_WikidotPageName::transliterate("\xff") === "\xff", 'invalid UTF-8');
    $attrs = Text_Wiki_Internal_WikidotAttrNormalizer::parseStandardAttrs(
        array('data-a' => '', 'id' => 'test'), array('leading_ws_after_strip' => true)
    );
    checkContract(!isset($attrs['data-a']), 'discard empty data key');
    $expr = Text_Wiki_Internal_ExprEvaluator::class;
    $bad = (new ReflectionMethod($expr, 'toRpn'))->invoke(null, array(array('op', '?')));
    checkContract(is_string($bad), 'invalid operator rejected');
    $empty = (new ReflectionMethod($expr, 'evalRpn'))->invoke(null, array());
    checkContract($empty === array(false, false), 'empty evaluator stack');
    // The outer opener has no closer of its own: the only one ends the source.
    $out = Text_Wiki_Internal_WikidotRecursiveScanner::scanPaired('[[q]][[q]]x[[/q]]', array(
        'open_prefix' => '[[q', 'open_regex' => '/\G\[\[q\]\]/', 'close_needle' => '[[/q]]', 'close_regex' => '/\G\[\[\/q\]\]/',
    ), fn($matches) => '<' . $matches[2] . '>');
    checkContract($out === '<[[q]]x>', 'closer at the end of the source');
    $w = new Text_Wiki();
    foreach (array('Include', 'Math', 'Expr', 'Ifexpr', 'Raw', 'Delimiter') as $rule) {
        $w->loadParseObj($rule);
    }
    $include = $w->parseObj['Include'];
    checkContract($include->refParseBlock("\fpage]]") === null, 'unsupported separator');
    checkContract($include->refResolveRef("\v") === null, 'empty after trim');
    checkContract($include->refNormalize('/a') === $include->refNormalize('a'), 'normalizer slash handling');
    checkContract($include->refParseBlock(' a') === null, 'missing closer');
    checkContract($include->refFindCandidate('a', 2) === null, 'scan beyond end');
    try {
        $w->parseObj['Math']->process(array('', '', '', 'input{x}'));
        throw new RuntimeException('missing guard');
    } catch (ProcessException $e) {
        checkContract($e->getMessage() !== '', 'math exception');
    }
    checkContract($w->parseObj['Expr']->process(array('', '1 ')) === Text_Wiki_Parse_Expr::evaluate('1'), 'expr wrapper');
    checkContract($w->parseObj['Ifexpr']->process(array('', '1|a|b')) === Text_Wiki_Parse_Ifexpr::evalBody('1|a|b'), 'ifexpr wrapper');
    foreach (array('@@', '@<') as $open) {
        $w->source = $open;
        $w->parseObj['Raw']->parse();
        checkContract($w->source === $open, 'truncated raw');
    }
    $d = $w->delim;
    $ph = $w->parseObj['Delimiter']->process(array($d));
    $w->loadRenderObj('Xhtml','Delimiter');
    checkContract($w->renderObj['Delimiter']->token($w->tokens[(int) trim($ph, $d)][1]) === $d, 'delimiter round trip');
}

checkStreamEdges();
checkScannerContracts();

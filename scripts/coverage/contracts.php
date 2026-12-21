<?php
foreach (array("TokenStream", "OpaqueBodyInspector", "TokenTraits", "WikidotEntityCodec") as $helper) {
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

function checkRenumbering() {
    $w = new Text_Wiki();
    $ph = fn($n) => $w->delim . $n . $w->delim;
    // Deliberately shuffled IDs. Both a nested option and an independent
    // source span keep their references when a module claims raw text.
    $w->tokens = array(
        8 => array('Rawold', array('text' => 'old')),
        7 => array('Raw', array()),
        3 => array('Module', array('module_body' => $ph(7) . $ph(8))),
        9 => array('Paragraph', array('nested' => array(array($ph(7))))),
        12 => array('Text', $ph(3)),
    );
    $w->tokenSource = array(7 => 'bytes', 9 => $ph(8));
    $w->vars['preserveEmptyRawPairParagraphs'] = array(9 => true);
    $w->source = $ph(3) . $ph('bad') . $ph(9);
    $w->tokens[9][1]['fragment'] = $w->delim;
    $w->tokens[9][1]['text'] = 'x';
    $w->renumberModuleFamilyBeforeRaw();
    checkContract(array_keys($w->tokens) === range(1, 5), 'compact IDs');
    checkContract($w->tokens[4][1]['nested'][0][0] === $ph(2) && $w->tokens[5][1] === $ph(1), 'option remap');
    checkContract($w->tokenSource[4] === $ph(3) && isset($w->vars['preserveEmptyRawPairParagraphs'][4]), 'side maps');
    checkContract(!str_contains($w->tokens[1][1]['module_body'], $w->delim), 'module restoration');
}

function checkTokenHelpers() {
    $w = new Text_Wiki();
    $stream = Text_Wiki_Internal_TokenStream::class;
    $opaque = Text_Wiki_Internal_OpaqueBodyInspector::class;
    $one = $stream::placeholder(1);
    $two = $stream::placeholder(2);
    $w->tokens = array(1 => array('Raw', array('text' => 'x')), 2 => array('Url', array('href' => 'y')));
    $w->tokenSource = array(1 => $two, 2 => 'tail');
    checkContract($stream::singlePlaceholderId($one . $two) === null, 'two placeholders');
    checkContract($stream::findAllIds('plain') === array(), 'no IDs');
    foreach (array(array(), array(array('token'=>99)), $stream::splitSegments($one.$two)) as $segments) {
        checkContract($stream::findOwnedPairEnd($segments, 0, 1, $w->tokens) === null, 'unowned pair');
    }
    foreach (array(1 => 'x', 2 => 'y') as $id => $bytes) {
        checkContract($opaque::optionReplacement($w->tokens[$id]) === $bytes, 'option fallback');
    }
    foreach (array($w->delim, $one) as $bytes) {
        checkContract(!$opaque::containsAnyRule($w, $bytes, array('Absent')), 'no match');
    }
    checkContract($opaque::expandOrSuppress($w, $one.'!', array()) === array(false, 'tail!'), 'nested expansion');
    checkContract($opaque::expandOrSuppress($w, $one, array('Url')) === array(true, ''), 'propagate suppression');
    foreach (array($w->delim, $stream::placeholder(99)) as $bytes) {
        checkContract($opaque::expandOrSuppress($w, $bytes, array()) === array(false, $bytes), 'preserve unknown');
    }
    $traits = Text_Wiki_Internal_TokenTraits::class;
    checkContract(!$traits::isDirectInvisibleToken(null), 'malformed token');
    checkContract($traits::isDirectInvisibleToken(array('Comment', array())), 'comment');
    checkContract(!$traits::shouldHoistLeadingEdgeSpace(null) && !$traits::shouldEjectTrailingEdgeSpace(null), 'edge guards');
    checkContract(Text_Wiki_Internal_WikidotEntityCodec::decodeRawEntityBody('a&b') === null, 'embedded ampersand');
}

checkConfiguration();
checkRenumbering();
checkTokenHelpers();

function checkStreamEdges() {
    $w = new Text_Wiki(array());
    $w->setFormatConf('Xhtml', 'translate', HTML_ENTITIES);
    $w->loadFormatObj('Xhtml');
    $w->loadParseObj('Paragraph');
    $w->loadParseObj('Paragraph');
    $d = $w->delim;
    $w->tokens = array(1 => array('Missing', array()), 2 => array('Raw', array('text' => '')));
    checkContract($w->matchOriginalToken('', '', 0, array()) === null, 'empty token');
    checkContract($w->matchOriginalToken($d.'5'.$d, 'OOO', 0, array()) === null, 'unknown token');
    checkContract($w->renderTokenId(1) === '', 'absent renderer');
    $w->tokens[1] = array('Delimiter', array('text' => 'x'));
    $w->source = "__TW_DELIM_SENTINEL__\u{E002}" . $d.'1'.$d.'X'.$d.'bad'.$d.'Y'.$d;
    $w->vars['preserveEmptyRawPairParagraphs'] = array(3 => true);
    $s = $w->render();
    checkContract(str_contains($s, '__TW_DELIM_SENTINEL__') && str_contains($s, "\u{E002}"), 'sentinel collision');
    $w->source = "prefix��middle�" . $d.'999'.$d.'tail';
    checkContract(str_contains($w->renderRaw(), 'prefix'), 'literal recovery preserves prefix');
    $w->tokens[3] = $w->tokens[2];
    $w->source = $d.'bad'.$d.'text'.$d;
    (new ReflectionMethod($w, 'recordPreserveEmptyRawPairParagraphs'))->invoke($w);
    checkContract($w->tokens[2][1]['text'] === '', 'fragment inspection preserves tokens');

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
    checkContract(Text_Wiki_Internal_TokenStream::findAllIds("\xff") === array(), 'partial placeholder');
    checkContract(Text_Wiki_Internal_TableadvHelper::buildAttrs(array('data-?' => 'x'), 'cell') === array(), 'bad key');
    checkContract(Text_Wiki_Internal_TableadvHelper::applyOuterBoundary('x', 'x', 'x', 0) === 'x', 'identity');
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
    $scan = new ReflectionMethod(Text_Wiki_Internal_WikidotRecursiveScanner::class, 'scanBody');
    $memo = array();
    checkContract($scan->invokeArgs(null, array('', 0, array(), &$memo)) === false, 'EOF before body');
    $w = new Text_Wiki();
    foreach (array('Include', 'Math', 'Newline', 'Expr', 'Ifexpr', 'Raw', 'Tt', 'Delimiter') as $rule) {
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
    $w->parseObj['Tt']->regex = null;
    foreach (array('@@', '@<') as $open) {
        $w->source = $open;
        $w->parseObj['Raw']->parse();
        $w->parseObj['Tt']->parse();
        checkContract($w->source === $open, 'truncated raw');
    }
    $d = $w->delim;
    $n = $w->parseObj['Newline'];
    $skip = (new ReflectionMethod($n, '_blockSkipList'))->invoke($n);
    checkContract($skip === $w->parseObj['Paragraph']->getConf('skip', array()), 'skip lookup');
    foreach (array($d, $d.'x'.$d, 'x'.$d) as $bytes) {
        foreach (array('_nextBlockToken', '_previousToken', '_tokenRuleAt') as $method) {
            $fn = new ReflectionMethod($n, $method);
            foreach (array(0, strlen($bytes)-1, strlen($bytes)) as $pos) {
                foreach (array(true, false) as $forward) {
                    checkContract($fn->invoke($n, $bytes, $pos, $forward) === null, 'invalid neighbour');
                }
            }
        }
    }
    $ph = $w->parseObj['Delimiter']->process(array($d));
    $w->loadRenderObj('Xhtml','Delimiter');
    checkContract($w->renderTokenId((int) trim($ph, $d)) === $d, 'delimiter round trip');
}

checkStreamEdges();
checkScannerContracts();

// Historical Tabview implementations have no reuse marker.
class Text_Wiki_Parse_Tabview extends Text_Wiki_Parse {}
function checkLegacyLoader() {
    $wiki = new Text_Wiki();
    $wiki->loadParseObj('Tabview');
    $first = $wiki->parseObj['Tabview'];
    $wiki->loadParseObj('Tabview');
    checkContract($first !== $wiki->parseObj['Tabview'], 'legacy parser state must be isolated');
    $wiki->loadParseObj('Divalign');
    $align = $wiki->parseObj['Divalign'];
    checkContract($align->process(array('', '?', 'body')) === null, 'reject unknown alignment');
}
checkLegacyLoader();

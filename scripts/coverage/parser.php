<?php
// Stage-one tests use the rule's native token representation. No
// intermediate stream here is an oracle for saved HTML.
function invokeRule($object, $method, ...$args) {
    return (new ReflectionMethod($object, $method))->invoke($object, ...$args);
}

function ruleFor($w, $rule) {
    $w->loadParseObj($rule);
    return $w->parseObj[$rule];
}

function checkInlineBoundaries() {
    $w = new Text_Wiki();
    $nl = $w->addToken('List', array('type' => 'explicit_raw_nl'));
    $body = 'x' . $nl . 'y';
    // REFCORR108 ak-005/011 and REFCORR125 i194: an inline
    // match cannot claim the newline token belonging to an item.
    foreach (array('Strong'=>'**', 'Emphasis'=>'//', 'Underline'=>'__', 'Superscript'=>'^^',
                   'Subscript'=>',,', 'Strikethrough'=>'--', 'Tt'=>'{{', 'Colortext'=>'##') as $name=>$mark) {
        $rule = ruleFor($w, $name);
        $whole = $mark . ($name === 'Colortext' ? 'red|' : '') . $body . ($name === 'Tt' ? '}}' : $mark);
        $matches = array($whole, $body);
        if ($name === 'Tt') {
            $matches = array(array(array($whole, 0)), array(array($body, 2)));
        } elseif ($name === 'Colortext') {
            $matches = array($whole, 'red', $body);
        }
        checkContract($rule->process($matches) === $whole, 'preserve item boundary in ' . $name);
    }
    $start = $w->addToken('List', array('type'=>'explicit_list_start'));
    $end = $w->addToken('List', array('type'=>'explicit_list_end'));
    $line = ': a : b' . $nl . $start . $end;
    checkContract(ruleFor($w, 'Deflist')->process(array($line, $line)) === $line, 'REFCORR193 glued definition');
    $w->addToken('Table', array('type'=>'cell_start', 'edge_lead'=>true));
    $w->source = $nl . '//';
    ruleFor($w, 'Emphasis')->parse();
    checkContract($w->source === $nl . '//', 'unrelated cell cannot own the boundary');
    $edges = Text_Wiki_Internal_WikidotInlineEdgeHelper::class;
    checkContract($edges::hasBlockMarkerEdge('+ ', true), 'heading marker');
    $split = $edges::hoistHorizontalEdges(' x ', array('trail_anchor'=>'pcre_dollar'));
    checkContract($split['lead'] . $split['body'] . $split['trail'] === ' x ', 'space conservation');
    $flag = new ReflectionProperty($edges, 'tightenSupportsInvisibleTrim');
    $prior = $flag->getValue();
    try {
        $flag->setValue(null, false);
        $atom = $edges::emptyAtom($w, 'Span', ' ', ' ');
        checkContract(str_ends_with($atom, '  '), 'legacy atom spacing');
    } finally {
        $flag->setValue(null, $prior);
    }
}

function checkRuleSettings() {
    $w = ref_configure_wiki(new Text_Wiki());
    checkContract((new Text_Wiki_Parse($w))->process(array('bytes')) === 'bytes', 'base callback');
    $w->source = "x\\\ny";
    ruleFor($w, 'Concatlines')->parse();
    checkContract(str_ends_with($w->source, 'y'), 'unterminated tail');
    $w->vars['prefilter_terminal_empty_center'] = true;
    $center = ruleFor($w, 'Center');
    $center->parse();
    $w->source = "\n= x\n= \n\n";
    $center->parse();
    checkContract(str_contains($w->source, 'x'), 'center payload survives EOF marker');
    $w->currentFormat = 'XhtmlEditable';
    $toc = ruleFor($w, 'Toc')->process(array('[[toc]]', '', ''));
    checkContract(str_contains($toc, $w->delim), 'editable toc placeholder');
    checkContract(ruleFor($w, 'Iftags')->process(array('', '', '')) === null, 'no page dependency');
    $w->source = '[[a href="#x"]]a[[/a]]';
    ruleFor($w, 'Anchorlink')->parseAnchorElements();
    checkContract(isset($w->vars['scored_anchors']), 'lazy anchor state');
    checkContract(trim(ruleFor($w, 'List')->process(array('', ''))) === '', 'empty item sequence');
    $w->setParseConf('Url', 'post_vars', true);
    $w->source = '[*%%path%% text]';
    $url = ruleFor($w, 'Url');
    $url->parse();
    checkContract(!str_contains($w->source, '%%path%%'), 'post variable claimed');
    // REFCORR95/257. Historical rule order can leave a math opener
    // visible to Url. Verify the callback partitions the original bytes.
    $tail = '|[[$x$]]';
    $raw = 'https://example.org/' . $tail;
    $w->source = $raw;
    $out = $url->process(array($raw, '', '', $raw));
    checkContract(str_ends_with($out, $tail), 'math suffix outside URL');
    checkContract($url->processDescr(array('[$x$]')) === '[$x$]', 'yield to math');
}

function checkNewlineNeighbours() {
    $w = new Text_Wiki();
    $rule = ruleFor($w, 'Newline');
    foreach (array(
        array('List','explicit_item_start','Div'),
        array('List','explicit_list_end','Divalign'),
        array('Footnoteblock','end','Anchor'),
        array('Heading','end','Tableadv'),
    ) as [$left, $type, $right]) {
        $a = $w->addToken($left, array('type'=>$type));
        $b = $w->addToken($right, array('type'=>'start', 'scored'=>true));
        $w->source = $a . "\n" . $b;
        $rule->parse();
        checkContract(str_starts_with($w->source, $a) && str_ends_with($w->source, $b), 'preserve both neighbours');
    }
}

checkInlineBoundaries();
checkRuleSettings();
checkNewlineNeighbours();

<?php
// Intermediate token streams exercise parser invariants independently of
// later rules which ordinarily consume or reframe the same input.
function checkParagraphPredicates() {
    $w = new Text_Wiki();
    $p = ruleFor($w, 'Paragraph');
    $d = $w->delim;
    $unknown = $d . '9999' . $d;
    $token = fn($name, $type, $opts = array()) => $w->addToken($name, array('type'=>$type) + $opts);
    $span = $token('Span', 'start', array('scored'=>true));
    $plain = $token('Span', 'start');
    $end = $token('Span', 'end', array('scored'=>true));
    $suppressed = $token('Size', 'suppressed');
    $open = $token('List', 'explicit_list_start');
    $close = $token('List', 'explicit_list_end');
    $lead = $token('List', 'explicit_br_no_nl', array('quote_list_lead'=>true, 'scored_list_lead'=>true));
    $code = $token('Code', 'start');
    $item = $token('List', 'bullet_item_end');
    $break = $token('Break', '');
    $nl = $token('Newline', '');
    $hr = $token('Horiz', '');
    $anchor = $token('Anchor', 'start', array('scored'=>true, 'scored_after_block'=>true));
    $anchorEnd = $token('Anchor', 'end');
    $seg = fn($run) => invokeRule($p, 'splitRunSegments', $run, $d);

    // A cold predicate must agree with its cached form and leave the
    // token table untouched, even for missing IDs and incomplete runs.
    $runs = array('', $unknown, $item.$unknown, $suppressed.$span.$open, $lead.$open.$code.$close,
        $anchor.$open, 'x'.$break.$nl.$hr, $open.$close.$anchor, $plain.$end);
    $tokens = $w->tokens;
    foreach (array('runIsBlockLeadSegments','runIsEmptyLeadBlockLeadSegments',
        'runHasTextBreakHorizLeadSegments','runHasDirectNamedAnchorContainerLeadSegments',
        'runHasExplicitQuoteListLeadSegments','runHasScoredAnchorAfterListEnd',
        'runHasNonCloseAfterNativeListItemEnd') as $method) {
        $fresh = new Text_Wiki_Parse_Paragraph($w);
        foreach ($runs as $run) {
            $parts = $seg($run);
            $result = invokeRule($fresh, $method, $parts);
            checkContract(is_bool($result) && invokeRule($fresh, $method, $parts) === $result, $method);
        }
    }
    foreach (array($plain, $end, $unknown, $token('Span','empty'), 'text', ' '.$span) as $invalid) {
        checkContract(invokeRule($p, 'scoredSpanOuterClose', $seg($invalid), false) === null, 'no outer pair');
    }
    $pair = invokeRule($p, 'scoredSpanOuterClose', $seg($span.$plain.$end.$end), false);
    checkContract($pair[0] === 3, 'match outer, not nested end');
    foreach ($tokens as $id=>$tokenData) {
        checkContract($w->tokens[$id] === $tokenData, 'read-only predicate');
    }
    foreach (array($d, $d.'bad'.$d, $unknown, $span.'x'.$end, $span.'x'.$end.$open.$close,
        $lead.$open.$close, 'x'.$break.$hr) as $run) {
        checkContract(Text_Wiki_Internal_TokenStream::joinSegments($seg($run)) === $run, 'segment round-trip');
        checkContract(is_string($p->process(array($run))), 'bounded paragraph output');
    }
    $w->setParseConf('Paragraph', 'skip', array());
    $custom = new Text_Wiki_Parse_Paragraph($w);
    $run = 'x'.$break.$hr;
    checkContract($custom->process(array($run)) === $run, 'preserve break and rule tokens');
    $w->vars['scored_anchors'] = array($anchorEnd=>$anchor);
    foreach (array('plain', $unknown, $anchor.'x'.$anchorEnd."\n\n".$open.$close) as $src) {
        $w->source = $src;
        invokeRule($p, 'collectScopedScoredAnchors');
        checkContract($w->source === $src, 'scoping preserves source');
    }
    $p = new Text_Wiki_Parse_Paragraph($w);
    foreach (array($anchor.'x'.$anchorEnd.$open.$close, $anchor.'x'.$anchorEnd.'tail') as $run) {
        checkContract(str_contains($p->process(array($run)), $anchor), 'retain scored opener');
    }
    $w->vars['scored_anchor_starts'] = array($anchor=>true);
    checkContract(str_contains($p->process(array($anchor.'x')), $anchor), 'retain deferred opener');
    invokeRule($p, 'isolateAdvancedTableBoundaries');
    $token('Tableadv', 'start');
    foreach (array('plain', $d, $unknown) as $src) {
        $w->source = $src;
        invokeRule($p, 'isolateAdvancedTableBoundaries');
        checkContract($w->source === $src, 'no table boundary present');
    }
}

function checkListSegments() {
    $w = new Text_Wiki();
    $rule = ruleFor($w, 'List');
    $lists = new Text_Wiki_Internal_ExplicitListParser($w, $rule, 'List');
    $bq = $w->addToken('Blockquote', array('type'=>'start'));
    $end = $w->addToken('Blockquote', array('type'=>'end'));
    checkContract(invokeRule($lists, 'trimBeforeListClose', $end."\n", preg_quote($w->delim, '/')) === $end, 'quote closer');
    checkContract(invokeRule($lists, 'hasTrailingBlankLineAfterListClose', "\n\ntail", 0), 'blank after list');
    checkContract(!invokeRule($lists, 'hasScoredTrailingSpaceBlankLineAfterLiClose', '', 0), 'absent closer');
    checkContract(!invokeRule($lists, 'isInsideOpenTableCell', '[[tablex]][[cell]]', '[[/cell]][[/table]]'), 'partial table');
    checkContract(!invokeRule($lists, 'prevLineEndsValidTableadv', '[[/table]]', ''), 'unmatched table');
    checkContract(invokeRule($lists, 'countLiClosersInScope', array(array(4=>array('ul'))), 0, 1, 1) === 0, 'closer budget');
    // REFCORR135/161/196 and 250. Segment rebuilding must retain
    // visible text exactly once, regardless of which separators it owns.
    foreach (array(
        array("first\n\n: term : value\n\nlast", false, false, true, false, true),
        array("first\n\nmid\n||cell||\n\nlast", false, true),
        array("first\n\nmid\n\nlast", true, true, true, true),
        array("first\n\n".$bq.'mid'.$end."\n\nlast", false, false, true, false, true),
    ) as $args) {
        $out = invokeRule($lists, 'formatLiChunk', ...$args);
        foreach (array('first','last') as $word) {
            checkContract(substr_count($out, $word) === 1, 'preserve item text');
        }
    }
}

function checkResiduals() {
    $w = new Text_Wiki();
    $t = ruleFor($w, 'Tighten');
    $w->tokens[42] = null;
    $w->source = 'x';
    $t->parse();
    checkContract(!invokeRule($t, 'isDirectInvisibleResidualToken', 42), 'missing token');
    foreach (array(0,25) as $depth) {
        checkContract(!invokeRule($t, 'isInvisibleResidualRange', array(array()), 0, 0, $depth), 'conservative fallback');
    }
    $head = $w->addToken('Heading', array('type'=>'start'));
    $end = $w->addToken('Heading', array('type'=>'end'));
    $body = $head.' '.$end;
    checkContract(invokeRule($t, 'suppressInvisibleOnlyContainers', '�'.$body) === '�'.$body, 'literal recovery owns delimiter');
    $out = invokeRule($t, 'suppressInvisibleOnlyContainers', $body);
    checkContract(str_contains($out, $head) && str_contains($out, $end), 'empty heading retains both ids');
    $w->source = $w->delim;
    $table = ruleFor($w, 'Tableadv');
    invokeRule($table, 'releaseNestedCellSuppression');
    invokeRule($table, 'releaseGapSuppression', '', 0, 0, '', false);
    checkContract($w->source === $w->delim, 'invalid gap left alone');
}

checkParagraphPredicates();
checkListSegments();
checkResiduals();

// Feed a completed list frame to the boundary pass, isolating it from
// opener recovery. The separators may change. Both list identities and
// the item payload must survive every splice in order.
function checkListSplices() {
    $w = new Text_Wiki();
    $lists = new Text_Wiki_Internal_ExplicitListParser($w, ruleFor($w, 'List'), 'List');
    $add = fn($name,$type='') => $w->addToken($name, array('type'=>$type));
    $list = $add('List','explicit_list_start');
    $end = $add('List','explicit_list_end');
    $endId = (int) trim($end, $w->delim);
    $note = $add('Note','start');
    $span = $add('Span','start');
    $quote = $add('Blockquote','start');
    $div = $add('Div','start');
    $anchor = $add('Anchor','start');
    $close = $add('Anchor','end');
    $nl = $add('Newline');
    $tab = $add('Tabview','start');
    $size = $add('Size','start');
    $state = new ReflectionProperty($lists, 'explicitBlocks');
    $w->vars['scored_anchors'] = array($close=>$anchor);
    $original = $w->tokens[$endId];
    foreach (array(
        array($note."text\n", '', '', true),
        array($span."text\n", '', '', true),
        array("text\n", '', '', true),
        array("||cell||\n", '', '', true),
        array("text\n", $quote, "\n\n".$div, false),
        array(" \n", '', '[[table]][[/table]]', false),
        array($anchor, '', $nl.$close, false),
        array('', '', "\n".$nl.$div, false),
        array('', '', "\n\n".$tab, false),
        array('', '', "\n\n".$size."\n\n", true),
    ) as [$prefix,$inner,$suffix,$scored]) {
        $w->tokens[$endId] = $original;
        $state->setValue($lists, array($list=>array('end_tok'=>$end, 'end_key'=>$endId,
            'scored'=>$scored, 'scored_li_had_blank'=>true, 'paragraph_flow'=>false)));
        $payload = $list.$inner.'payload'.$end;
        $out = invokeRule($lists, 'finalizeExplicitListBoundaries', $prefix.$payload.$suffix);
        checkContract(substr_count($out, $payload) === 1, 'preserve explicit list payload');
    }
}

checkListSplices();

function checkBlockRecovery() {
    $w = new Text_Wiki();
    $make = fn($name,$type,$extra=array()) => $w->addToken($name, array('type'=>$type)+$extra);
    $span = $make('Span','end',array('scored'=>true));
    $head = $make('Heading','start');
    $end = $make('Heading','end');
    $other = $make('Span','end');
    $unknown = $w->delim.'999'.$w->delim;
    // REFCORR316–320. Boundary collapse must not lose the interior
    // text, even with a missing or mismatched heading token.
    $quote = $make('Blockquote','start');
    $finish = $make('Blockquote','end');
    foreach (array('List'=>'* ', 'Deflist'=>': term : ') as $name=>$prefix) {
        $rule = ruleFor($w, $name);
        foreach (array($unknown.'payload'.$end, $quote.'payload'.$other, $quote.'payload'.$finish."\n".$other,
                       $head.'payload'.$unknown, $other.'payload'.$end, $head.'payload'.$other,
                       $head.'payload'.$end."\n".$other) as $body) {
            $w->source = "\n".$prefix.$span."\n".$body."\n";
            $rule->parse();
            checkContract(substr_count($w->source, 'payload') === 1, 'heading boundary');
        }
    }
    $comment = $make('Comment', '');
    $w->source = "\n* a\n".$comment."\n* b\n";
    ruleFor($w, 'List')->parse();
    checkContract(str_contains($w->source, 'a') && str_contains($w->source, 'b'), 'comment between native items');
    $left = $make('Span','start',array('edge_lead'=>' '));
    $right = $make('Span','end',array('edge_trail'=>' '));
    $line = ': term '.$left.':'.$right.' value';
    $out = ruleFor($w,'Deflist')->process(array($line, $line.' '.$line));
    checkContract(is_string($out), 'repeated edge IDs terminate');
    $start = $make('Div','start',array('args'=>array(), 'scored'=>true));
    $stop = $make('Div','end');
    $div = ruleFor($w,'Div');
    $w->source = $start.$stop;
    foreach (array(0,strlen($start)) as $offset) {
        $div->process(array('','','','',$stop,$offset));
    }
    $div->process(array('','','_','','   '));
    $w->source = "[[div]]\nx\n[[/div]]\n".$comment."\n[[div]]\ny\n[[/div]]";
    $div->parse();
    checkContract(str_contains($w->source,'x') && str_contains($w->source,'y'), 'adjacent div bodies');
    foreach (array('[[span-invalid', '[[span_]]payload[[/span]]', $other.'[[span_]]payload[[/span]]') as $src) {
        $w->source = $src;
        ruleFor($w,'Span')->parse();
        checkContract(str_contains($src, 'payload') === str_contains($w->source,'payload'), 'span body');
    }
    $bq = $make('Blockquote','start');
    $empty = $w->addToken('Raw', array('text'=>''));
    $body = "x\n".$empty."\ny\n".$bq.'z';
    $out = ruleFor($w,'Size')->process(array($body,'2em',$body));
    checkContract(str_contains($out,$bq), 'size boundary retains block');
    $a = $make('Anchor','start',array('scored'=>true));
    $b = $make('Anchor','end');
    $w->vars['scored_anchors'] = array($b=>$a);
    $before = $bq."\n\n".$a.'x'.$b;
    invokeRule(ruleFor($w, 'Tableadv'), 'clearPrecedingScoredAnchor', $before, strlen($before));
    checkContract(isset($w->vars['scored_anchors'][$b]), 'REFCORR300 quote-scoped anchor');
}

function checkListStackRecovery() {
    // Feed unpadded buffers directly to exercise EOF and case-sensitive
    // recovery. Each emitted placeholder must resolve in this parse.
    foreach (array('[[UL]]x[[/ul]]', '[[UL_]]x[[/ul]]'."\n\n".'[[ol]]y[[/ol]]',
        '[[ul]][[li]]x[[OL]][[li]]y[[/li]][[/OL]][[/li]][[/ul]]',
        '[[ul]][[li]]x[[UL]][[/UL]][[/li]][[/ul]]',
        '[[ul]][[UL]][[OL]]x[[/ol]][[/ul]]', '[[ul]][[li]]x[[/ul]]',
        '[[ul]][[li]]x[[li]]y[[/ul]]', '[[UL]][[ul]]x[[/ol]]',
        '{note}[[UL_]][[li]]{end}[[/li]][[/UL]]',
        '[[ul_]]{blank}abc{itemEnd}[[ol]]{lead}[[/ol]][[/ul]]',
        "{span}[[ul]][[li]]x{end}[[/li]]\ntail[[/ul]]",
        "||a||\n[[UL]][[UL_]][[/ul]][[/ol]]",
        "[[ul]][[li]][[UL_]][[li]][[ol]]\n[[/li]][[/li]][[ul]][[/li]][[/ul]][[OL]]",
        '[[ul]][[UL_]][[li]]x[[OL]][[OL]][[li]]x[[/li]][[/ol]]',
        "[[ul]]x[[li]]x[[li]]x\n\ny[[OL]][[OL]][[li]]x[[/li]]x\n\ny[[/ol]]",
    ) as $src) {
        $w = new Text_Wiki();
        $w->source = strtr($src, array(
            '{span}'=>$w->addToken('Span', array('type'=>'start', 'scored'=>true)),
            '{end}'=>$w->addToken('Paragraph', array('type'=>'end')),
            '{note}'=>$w->addToken('Note', array('type'=>'start')),
            '{blank}'=>$w->addToken('List', array('type'=>'explicit_empty', 'blank_sep'=>true)),
            '{itemEnd}'=>$w->addToken('List', array('type'=>'explicit_item_end')),
            '{lead}'=>$w->addToken('List', array('type'=>'explicit_item_start', 'split_lead'=>true)),
        ));
        (new Text_Wiki_Internal_ExplicitListParser($w, ruleFor($w, 'List'), 'List'))->parse();
        checkContract(substr_count($w->source,'x') === substr_count($src,'x'), 'retain item body');
        foreach (Text_Wiki_Internal_TokenStream::findAllIds($w->source) as $id) {
            checkContract(isset($w->tokens[$id]), 'dangling list placeholder');
        }
    }
}

checkBlockRecovery();
checkListStackRecovery();

function checkAnchorBoundaries() {
    $w = new Text_Wiki();
    $rule = ruleFor($w, 'Anchorlink');
    $start = $w->addToken('Blockquote', array('type'=>'start'));
    $end = $w->addToken('Blockquote', array('type'=>'end'));
    $heading = $w->addToken('Heading', array('type'=>'end'));
    // REFCORR154, 184, 326 and 368. Check the payload on both
    // sides of the deferred closing token without assuming Tidy output.
    foreach (array(
        '[[a]][[a]]payload',
        $start.$end."lead\n\n\n[[a_]]payload[[/a]]",
        '[[a]]'.$start.'[[a_]]payload[[/a]][[/a]]',
        '[[/ul]][[a_]]lead'.$heading."\n\n[[a_]]payload[[/a]][[/a]]",
        '[[a_]]lead[[a_]]payload[[/a]][[/span]][[/a]]',
    ) as $src) {
        $w->source = $src;
        $rule->parseAnchorElements();
        checkContract(substr_count($w->source, 'payload') === 1, 'lossless anchor recovery');
    }
}

function checkAlternateDispatch() {
    $w = new Text_Wiki();
    $rule = ruleFor($w, 'Iftags');
    $src = '[[iftags]]x[[/iftags]]';
    $memo = array('s10'=>false);
    $fn = new ReflectionMethod($rule, '_iftagsBlock');
    checkContract($fn->invokeArgs($rule, array($src,0,&$memo)) === false, 'propagate memoized failure');
    // Simulate a plugin declining to provide its renderer.
    $missing = new class extends Text_Wiki {
        public function loadRenderObj($format, $rule) {}
    };
    $missing->source = $missing->addToken('Missing');
    checkContract($missing->renderRaw() === '', 'absent optional renderer');
    $w->delim = "\x0b";
    $p = ruleFor($w,'Paragraph');
    checkContract($p->process(array($w->delim)) === '', 'whitespace delimiter');
}

checkAnchorBoundaries();
checkAlternateDispatch();

// Simulate stale lookahead that promised an item closer before the buffer
// ended. Recover nested item text exactly once at the container close.
function checkStaleCloserBudget() {
    $w = new Text_Wiki();
    $parser = new class($w, ruleFor($w, 'List'), 'List') extends Text_Wiki_Internal_ExplicitListParser {
        protected function countLiClosersInScope(array $matches, $startIdx, $outerDepth = 1, $initialListDepth = 0) {
            return 1;
        }
    };
    $w->source = '[[ul]][[li]]first[[li]]second[[/ul]]';
    $parser->parse();
    checkContract(substr_count($w->source, 'first[[li]]second') === 1, 'recover nested item body');
}
checkStaleCloserBudget();

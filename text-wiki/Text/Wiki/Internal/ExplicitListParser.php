<?php

require_once __DIR__ . '/TokenTraits.php';
require_once __DIR__ . '/TokenStream.php';
require_once __DIR__ . '/WikidotAttrNormalizer.php';

/**
 * Slim Stage-1 parser for explicit Wikidot [[ul]] / [[ol]] / [[li]] list blocks.
 *
 * Emits raw Stage-1 list/item tokens and delegates HTML list repair (loose-text
 * wrapping, nested-list inline wrappers, empty-list pruning, and implicit </li>
 * closure) to unconditional Stage 2 libtidy.so.58.
 */
class Text_Wiki_Internal_ExplicitListParser
{
    private $wiki; private $parseRule; private $rule;
    protected $explicitBlocks = array();
    public function __construct($wiki, $parseRule, $rule) { $this->wiki = $wiki; $this->parseRule = $parseRule; $this->rule = $rule; }
    public function parse()
    {
        $this->explicitBlocks = array();
        $source = $this->wiki->source;
        $pattern = '/\[\[(ul|ol|li)(_)?(?:\s([^\]]+)|\t)?\]\]|\[\[\/(ul|ol|li)\]\](\])?/i';
        if (!preg_match_all($pattern, $source, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) { return; }
        $delim = $this->wiki->delim; $d = preg_quote($delim, '/'); $srcLen = strlen($source); $stack = array(); $out = ''; $pos = 0;
        $remainingListClosers = 0;
        foreach ($matches as $_m) {
            if (isset($_m[4][0]) && $_m[4][0] !== '') {
                $_ct = strtolower($_m[4][0]);
                if ($_ct === 'ul' || $_ct === 'ol') {
                    $remainingListClosers++;
                }
            }
        }

        foreach ($matches as $mIdx => $m) {
            $mStart = $m[0][1];
            if ($mStart < $pos) { continue; }
            $chunk = substr($source, $pos, $mStart - $pos);
            $pos = $mStart + strlen($m[0][0]);
            $isClose = (isset($m[4][0]) && $m[4][0] !== '');
            $residual = (isset($m[5][0]) && $m[5][0] === ']') ? ']' : '';
            if (!$isClose) {
                $rawTag = $m[1][0];
                $tag = strtolower($rawTag);
                $scored = (isset($m[2][0]) && $m[2][0] === '_');
                $attrStr = isset($m[3][0]) ? $m[3][0] : '';
                if ($tag === 'ul' || $tag === 'ol') {
                    $isUpper = ($rawTag !== $tag);
                    $unabsorbedOnStack = 0;
                    foreach ($stack as $_sf) {
                        if (empty($_sf['absorbed_close'])) {
                            $unabsorbedOnStack++;
                        }
                    }
                    if ((stripos($source, '[[/ul]]', $pos) === false && stripos($source, '[[/ol]]', $pos) === false)
                        || (!$isUpper && $unabsorbedOnStack > 0 && $remainingListClosers <= $unabsorbedOnStack)) {
                        if (count($stack) > 0 && !empty($stack[count($stack) - 1]['scored']) && empty($stack[count($stack) - 1]['in_li'])) {
                            $chunk = $this->neutralizeScoredLoosePipes($chunk);
                        }
                        $out .= $chunk . $m[0][0];
                        continue;
                    }
                    $depth = count($stack);
                    if ($depth > 0) {
                        if (!empty($stack[$depth - 1]['in_li']) && !empty($stack[$depth - 1]['li_has_nested_li'])) {
                            $liBodyStart = $stack[$depth - 1]['li_body_start'];
                            $chunk = substr($out, $liBodyStart) . $chunk;
                            $out = substr($out, 0, $liBodyStart);
                            $stack[$depth - 1]['li_has_nested_li'] = false;
                        }
                        $chunk = $this->processBeforeNestedList(
                            $chunk,
                            !empty($stack[$depth - 1]['in_li']),
                            $out,
                            !empty($stack[$depth - 1]['scored']) && empty($stack[$depth - 1]['in_container']),
                            $scored
                        );
                    }
                    $emitType = $isUpper ? 'ul' : $tag;
                    if ($isUpper && $scored) {
                        $ulSepLen = 0;
                        if (preg_match('/(' . $d . '(\d+)' . $d . ')([ \t]*\n(?:[ \t]*\n)*[ \t]*)$/', $out . $chunk, $ulLead)
                            && $this->isTokIn($ulLead[2], array($this->rule => array('bullet_list_end', 'number_list_end'), 'Bibliography' => 'end'))) {
                            $ulSepLen = strlen($ulLead[3]);
                        } elseif (preg_match('/(?:^|\n)[^\n]*\|\|[^\n]*?([ \t]*\n(?:[ \t]*\n)*[ \t]*)$/', $out . $chunk, $ulPipeLead)) {
                            $ulSepLen = strlen($ulPipeLead[1]);
                        }
                        if ($ulSepLen > 0) {
                            if ($ulSepLen <= strlen($chunk)) {
                                $chunk = substr($chunk, 0, strlen($chunk) - $ulSepLen);
                            } else {
                                $out = substr($out, 0, strlen($out) - ($ulSepLen - strlen($chunk)));
                                $chunk = '';
                            }
                        }
                    }
                    $out .= $chunk;
                    $ctx = $this->scanOpenContext($out);
                    $inTableCell = $this->isInsideOpenTableCell($out, substr($source, $pos));
                    $stack[] = array(
                        'tag' => $tag, 'emit_type' => $emitType, 'is_upper' => $isUpper,
                        'raw' => $m[0][0], 'src' => $mStart,
                        'scored' => $scored, 'attrs' => $isUpper ? array() : $this->buildListAttrs($attrStr), // REFCORR234 (#607): live drops attrs on non-lowercase [[Ul]]/[[UL]]/[[Ol]]/[[OL]]
                        'start_tok' => null, 'start_out' => strlen($out),
                        'in_li' => false, 'has_li' => false, 'li_depth' => 0,
                        'li_body_start' => 0, 'li_has_nested_li' => false, 'li_leading_nl' => false,
                        'had_nl_after_open' => ($pos < $srcLen && $source[$pos] === "\n"),
                        'in_span' => $ctx['in_span'],
                        'in_div' => $ctx['in_div'],
                        'in_divalign' => $ctx['in_divalign'],
                        'in_scored_div' => $ctx['in_scored_div'],
                        'in_table_cell' => $inTableCell,
                        'in_container' => ($ctx['in_container'] || $inTableCell),
                        'in_footnote' => $ctx['in_footnote'],
                        'pipe_lead' => ($scored && preg_match('/(?:^|\n)[^\n]*\|\|[^\n]*?[ \t]*\n(?:[ \t]*\n)*[ \t]*$/', $out) === 1),
                    );
                    if ($scored && $pos < $srcLen && preg_match('/^[ \t]*\n(?:[ \t]*\n)*/', substr($source, $pos), $slm)) {
                        $pos += strlen($slm[0]);
                    } else {
                        while ($pos < $srcLen && $source[$pos] === "\n") { $pos++; }
                    }
                } else {
                    $depth = count($stack);
                    if ($depth <= 0 || $scored) {
                        if ($depth > 0 && !empty($stack[$depth - 1]['scored']) && empty($stack[$depth - 1]['in_li'])) {
                            $chunk = $this->neutralizeScoredLoosePipes($chunk);
                        }
                        $out .= $chunk . $m[0][0];
                        continue;
                    }
                    $top = $stack[$depth - 1];
                    if ($top['in_li'] || !empty($top['flatten_tail'])) {
                        $out .= $chunk . $m[0][0];
                        if ($top['in_li']) {
                            $stack[$depth - 1]['li_has_nested_li'] = true;
                            if ($this->countLiClosersInScope($matches, $mIdx + 1, $depth) >= $top['li_depth'] + 1) {
                                $stack[$depth - 1]['li_depth']++;
                            }
                        } elseif ($this->countLiClosersInScope($matches, $mIdx + 1, $depth) >= (isset($top['flatten_li_depth']) ? $top['flatten_li_depth'] : 0) + 2) {
                            $stack[$depth - 1]['flatten_li_depth'] = (isset($top['flatten_li_depth']) ? $top['flatten_li_depth'] : 0) + 1;
                        }
                        continue;
                    }
                    $openLiCount = 0;
                    $firstOpenLiDepth = 0;
                    foreach ($stack as $_sIdx => $_sf) {
                        if (!empty($_sf['in_li'])) {
                            if ($firstOpenLiDepth === 0) {
                                $firstOpenLiDepth = $_sIdx + 1;
                            }
                            $openLiCount += max(1, (int)$_sf['li_depth']);
                        }
                    }
                    if ($this->countLiClosersInScope($matches, $mIdx + 1, $depth) < 1
                        || (!$top['is_upper'] && $openLiCount > 0 && $this->countLiClosersInScope($matches, $mIdx + 1, $firstOpenLiDepth, $depth - $firstOpenLiDepth) <= $openLiCount)) {
                        if ($depth >= 2 && !empty($stack[$depth - 2]['in_li'])
                            && $this->countLiClosersInScope($matches, $mIdx + 1, $depth - 1, 1) >= $stack[$depth - 2]['li_depth'] + 1) {
                            $stack[$depth - 2]['li_depth']++;
                            $stack[$depth - 2]['li_has_nested_li'] = true;
                        }
                        if (!empty($top['scored']) && empty($top['in_li'])) {
                            $chunk = $this->neutralizeScoredLoosePipes($chunk);
                        }
                        $out .= $chunk . $m[0][0];
                        continue;
                    }
                    if (!empty($top['scored']) && !$top['in_li']) {
                        $chunk = rtrim($chunk, "\n");
                        $chunk = $this->neutralizeScoredLoosePipes($chunk);
                    } elseif (substr($chunk, -1) === "\n") {
                        $chunk = substr($chunk, 0, -1);
                    }
                    if ($top['is_upper'] && !$top['has_li'] && trim($chunk) === '' && $depth >= 2 && $stack[$depth - 2]['in_li']) { $out .= $this->addListTok('explicit_item_end', array('omit_close' => empty($stack[$depth - 2]['loose_wrapped']))); $sw = 'swallow_' . $top['tag']; $stack[$depth - 2][$sw] = (isset($stack[$depth - 2][$sw]) ? $stack[$depth - 2][$sw] + 1 : 1); $stack[$depth - 2][$sw . '_scored'][] = !empty($top['scored']); array_pop($stack); $depth--; $stack[$depth - 1]['in_li'] = false; $stack[$depth - 1]['li_depth'] = 0; $top = $stack[$depth - 1]; $chunk = ''; } // REFCORR12: nested raw-case opener is an item boundary (flatten)
                    if (!$top['has_li'] && !$top['in_li'] && $top['start_out'] < strlen($out)) {
                        $preOut = substr($out, $top['start_out']);
                        $hasNestedList = Text_Wiki_Internal_TokenStream::anyToken(
                            $preOut, $this->wiki->tokens,
                            function ($tk) { return $tk[0] === $this->rule && Text_Wiki_Internal_TokenTraits::tokenType($tk) !== 'explicit_empty'; },
                            $delim
                        );
                        if (!$hasNestedList) {
                            $chunk = $preOut . $chunk;
                            $out = substr($out, 0, $top['start_out']);
                        }
                    }
                    if (!$top['has_li'] && !$top['in_li'] && trim($chunk) !== '') {
                        $hasBqEnd = $this->hasUnmatchedCloseToken($chunk, 'Blockquote');
                        $hasLiteral = (trim(preg_replace('/' . $d . '\d+' . $d . '/', '', $chunk)) !== '');
                        $startsWithBlock = (preg_match('/^\s*' . $d . '(\d+)' . $d . '/', $chunk, $slm) === 1
                            && $this->isTokIn($slm[1], array($this->rule => array('bullet_list_start', 'number_list_start'), 'Blockquote' => 'start')));
                        if ($hasBqEnd) {
                            $stack[$depth - 1]['loose_wrapped'] = true;
                        }
                        $out .= ($hasBqEnd || ($hasLiteral && !$startsWithBlock && empty($top['is_upper'])))
                            ? $this->addListTok('explicit_none_item_start') . rtrim($chunk, "\n") . $this->addListTok('explicit_none_item_end')
                            : rtrim($chunk, "\n");
                    } else {
                        if (preg_match('/' . $d . '(\d+)' . $d . '\n+$/', $chunk, $bqm) && $this->isTok($bqm[1], 'Blockquote', 'end')) {
                            $stack[$depth - 1]['loose_wrapped'] = true;
                        }
                        $out .= rtrim($chunk, "\n");
                    }
                    $itemStartTok = $this->addListTok('explicit_item_start', array(
                        'attrs' => $this->buildListAttrs($attrStr), 'lead' => '',
                    ));
                    $out .= $itemStartTok;
                    $stack[$depth - 1]['li_start_key'] = Text_Wiki_Internal_TokenStream::singlePlaceholderId($itemStartTok, $delim);
                    if (!empty($stack[$depth - 1]['crossed_div_close'])
                        || !empty($stack[$depth - 1]['crossed_note_close'])
                        || !empty($stack[$depth - 1]['crossed_collapsible_close'])) {
                        $stack[$depth - 1]['li_after_crossed_container'] = true;
                    }
                    $stack[$depth - 1]['in_li'] = true;
                    $stack[$depth - 1]['has_li'] = true;
                    $stack[$depth - 1]['li_depth'] = 1;
                    $stack[$depth - 1]['li_body_start'] = strlen($out);
                    $stack[$depth - 1]['li_has_nested_li'] = false;
                    $stack[$depth - 1]['li_leading_nl'] = false;
                    if ($pos < $srcLen && preg_match('/^\n(?:[ \t]*\n)*/', substr($source, $pos), $lm)) {
                        $pos += strlen($lm[0]);
                        $stack[$depth - 1]['li_leading_nl'] = true;
                    }
                }
            } else {
                $closeTag = strtolower($m[4][0]);
                if ($closeTag === 'ul' || $closeTag === 'ol') {
                    $remainingListClosers--;
                    if (count($stack) > 0 && !empty($stack[count($stack) - 1]['swallow_' . $closeTag])) {
                        $stack[count($stack) - 1]['swallow_' . $closeTag]--;
                        $swScoredKey = 'swallow_' . $closeTag . '_scored';
                        $swWasScored = !empty($stack[count($stack) - 1][$swScoredKey]) ? array_pop($stack[count($stack) - 1][$swScoredKey]) : false;
                        $stack[count($stack) - 1]['flatten_tail'] = true;
                        $stack[count($stack) - 1]['flatten_li_depth'] = 0;
                        $out .= $chunk;
                        $swNlPat = $swWasScored ? '/^\n{1,2}/' : '/^\n/';
                        if ($pos < $srcLen && preg_match($swNlPat, substr($source, $pos), $fnm)) {
                            $pos += strlen($fnm[0]);
                        }
                        continue;
                    }
                    if (count($stack) === 0) {
                        $out .= $chunk . $m[0][0];
                        continue;
                    }
                    $pendingSwallows = 0;
                    foreach ($stack as $_sf) {
                        $pendingSwallows += (isset($_sf['swallow_ul']) ? $_sf['swallow_ul'] : 0)
                            + (isset($_sf['swallow_ol']) ? $_sf['swallow_ol'] : 0);
                    }
                    $availClosers = max(0, $remainingListClosers - $pendingSwallows);
                    $foundIdx = count($stack) - 1;
                    $override = false;
                    $unabsorbedBelow = 0;
                    for ($k = 0; $k < $foundIdx; $k++) {
                        if (empty($stack[$k]['absorbed_close'])) {
                            $unabsorbedBelow++;
                        }
                    }
                    if ($unabsorbedBelow > $availClosers) {
                        $targetIdx = $foundIdx;
                        $seenUnabsorbed = 0;
                        for ($k = 0; $k < count($stack); $k++) {
                            if (empty($stack[$k]['absorbed_close'])) {
                                if ($seenUnabsorbed === $availClosers) {
                                    $targetIdx = $k;
                                    break;
                                }
                                $seenUnabsorbed++;
                            }
                        }
                        $foundIdx = $targetIdx;
                        $override = true;
                        for ($i = count($stack) - 1; $i > $foundIdx; $i--) {
                            if (empty($stack[$i]['absorbed_close'])) {
                                $rp = $stack[$i]['start_out'];
                                $out = substr($out, 0, $rp) . $stack[$i]['raw'] . substr($out, $rp);
                            }
                            if ($stack[$i]['has_li']) { $stack[$foundIdx]['has_li'] = true; }
                            if ($stack[$i]['in_li']) { $stack[$foundIdx]['in_li'] = true; }
                            if (!empty($stack[$i]['loose_wrapped'])) { $stack[$foundIdx]['loose_wrapped'] = true; }
                        }
                        array_splice($stack, $foundIdx + 1);
                    }
                    if ($stack[$foundIdx]['is_upper']) {
                        $closeUpperAsSibling = ($foundIdx === 0
                            && !empty($stack[$foundIdx]['scored'])
                            && empty($stack[$foundIdx]['in_footnote'])
                            && empty($stack[$foundIdx]['in_div'])
                            && empty($stack[$foundIdx]['in_divalign'])
                            && empty($stack[$foundIdx]['in_container'])
                            && $pos < $srcLen
                            && preg_match('/^\n[ \t]*\n\[\[(?:ul|ol)_?(?:\s[^\]]*)?\]\]/i', substr($source, $pos)) === 1);
                        $closeUpperInCellBlank = ($foundIdx === 0
                            && !empty($stack[$foundIdx]['scored'])
                            && !empty($stack[$foundIdx]['in_container'])
                            && $stack[$foundIdx]['has_li']
                            && $this->hasTok(substr($out, $stack[$foundIdx]['start_out']) . $chunk, 'Paragraph'));
                        if ($closeUpperAsSibling || $closeUpperInCellBlank) {
                            $opener = $stack[$foundIdx];
                            array_splice($stack, $foundIdx);
                            $out .= $chunk;
                            $startTok = $this->addListTok('explicit_list_start', array(
                                'list_type' => $opener['emit_type'], 'attrs' => $opener['attrs'],
                            ));
                            $endTok = $this->addListTok('explicit_list_end', array(
                                'list_type' => $opener['emit_type'], 'trail' => "\n",
                            ));
                            $out = substr($out, 0, $opener['start_out']) . $startTok . substr($out, $opener['start_out']);
                            if ($closeUpperInCellBlank) {
                                $listBody = substr($out, $opener['start_out'] + strlen($startTok));
                                $paraPos = false;
                                if (preg_match_all('/' . $d . '(\d+)' . $d . '/', $listBody, $allToks, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
                                    foreach ($allToks as $at) {
                                        if ($this->isTok($at[1][0], 'Paragraph', 'start')) {
                                            $paraPos = $at[0][1];
                                            break;
                                        }
                                    }
                                }
                                if ($paraPos !== false) {
                                    $insAt = $opener['start_out'] + strlen($startTok) + $paraPos;
                                    $out = substr($out, 0, $insAt) . $endTok . substr($out, $insAt);
                                } else {
                                    $out .= $endTok;
                                }
                            } else {
                                $out .= $endTok;
                            }
                            $this->explicitBlocks[$startTok] = array(
                                'end_tok' => $endTok,
                                'end_key' => Text_Wiki_Internal_TokenStream::singlePlaceholderId($endTok, $delim),
                                'scored' => true,
                                'list_type' => $opener['emit_type'],
                                'pipe_row_literal_tail' => false,
                                'scored_li_had_blank' => !empty($opener['scored_li_had_blank']) || $closeUpperInCellBlank,
                            );
                            if ($closeUpperAsSibling) {
                                while ($pos < $srcLen && $source[$pos] === "\n") { $pos++; }
                            } elseif ($pos < $srcLen && $source[$pos] === "\n") {
                                $pos++;
                            }
                            continue;
                        }
                        $stack[$foundIdx]['absorbed_close'] = true;
                        if (!empty($stack[$foundIdx]['scored'])) {
                            $chunk = $this->trimBeforeListClose($chunk, $d);
                        }
                        $out .= $chunk;
                        if ($pos < $srcLen && $source[$pos] === "\n") {
                            $afterCloseNl = ltrim(substr($source, $pos), "\n");
                            $nextIsContainerClose = (preg_match('/^' . $d . '(\d+)' . $d . '/', $afterCloseNl, $ncm) === 1 && $this->isTokIn($ncm[1], array('Div' => 'end', 'Collapsible' => 'end')));
                            $prevEndedExplicitList = (preg_match('/' . $d . '(\d+)' . $d . $d . '(\d+)' . $d . '$/', $out, $pelm) === 1
                                && $this->isTok($pelm[1], $this->rule, 'explicit_list_end')
                                && $this->isTok($pelm[2], $this->rule, 'explicit_item_end'));
                            $sameLineAfterLiClose = ($chunk === ''
                                && $mStart >= 7
                                && strtolower(substr($source, $mStart - 7, 7)) === '[[/li]]'
                                && substr($source, $pos, 2) !== "\n\n");
                            $nestedInUpper = ($foundIdx > 0 && !empty($stack[$foundIdx - 1]['is_upper']));
                            if (empty($stack[$foundIdx]['scored']) && substr($chunk, -1) !== "\n"
                                && !$nextIsContainerClose && !$prevEndedExplicitList && !$sameLineAfterLiClose
                                && !$nestedInUpper) {
                                $out .= $this->wiki->addToken('Newline', array());
                            }
                            while ($pos < $srcLen && $source[$pos] === "\n") { $pos++; }
                        } elseif ($pos >= $srcLen) {
                            if (empty($stack[$foundIdx]['scored']) && substr($chunk, -1) !== "\n") {
                                $out .= $this->wiki->addToken('Newline', array());
                            }
                        }
                        continue;
                    }
                    $opener = $stack[$foundIdx];
                    if ($opener['in_li']) {
                        if (!empty($opener['li_has_nested_li']) && !$override) {
                            $liBodyStart = $opener['li_body_start'];
                            $chunk = substr($out, $liBodyStart) . $chunk;
                            $out = substr($out, 0, $liBodyStart);
                        }
                        if (!empty($opener['li_start_key']) && $this->liChunkHasSplitLiteralLead($chunk, $d)) {
                            $this->wiki->tokens[$opener['li_start_key']][1]['split_lead'] = true;
                        }
                        $chunk = $this->formatLiChunk($chunk, $opener['in_span'], (!empty($opener['scored']) && empty($opener['in_container'])) || !empty($opener['in_scored_div']), !empty($opener['li_leading_nl']) || !empty($opener['in_div']) || !empty($opener['in_container']) || !empty($opener['in_span']) || $this->hasTrailingBlankLineAfterListClose($source, $pos));
                    }
                    $chunk = $this->trimBeforeListClose($chunk, $d);
                    if (!$opener['in_li'] && strpos($chunk, "
") !== false) {
                        $chunk = preg_replace('/[ \t]+(\n[ \t]*\n)/', '$1', $chunk);
                    }
                    if (!empty($opener['scored']) && !$opener['in_li']) {
                        $chunk = $this->neutralizeScoredLoosePipes($chunk);
                    }
                    if (!$opener['in_li']) {
                        $chunk = $this->neutralizeBlockquoteDeflistSeparator($chunk);
                    }
                    $out .= $chunk;
                    array_splice($stack, $foundIdx);
                    $isRoot = (count($stack) === 0);
                    $looseTailBeforeContainerClose = ($isRoot && !empty($opener['loose_tail_blank_line'])
                        && (!empty($opener['scored']) || (!empty($opener['in_span']) && $this->inScoredSpan(substr($out, 0, $opener['start_out']))))
                        && empty($opener['in_table_cell'])
                        && (!empty($opener['in_div']) || !empty($opener['in_container']) || !empty($opener['in_span']))
                        && preg_match('/^[ \t]*\n*' . $d . '(\d+)' . $d . '/', substr($source, $pos), $ltCloseM) === 1
                        && $this->isTokIn($ltCloseM[1], array('Div' => 'end', 'Note' => 'end', 'Collapsible' => 'end', 'Tabview' => 'tabEnd', 'Span' => 'end')));
                    $endOpts = array('list_type' => $opener['emit_type'], 'trail' => '');
                    if ($isRoot && !$opener['has_li'] && !$opener['in_div']
                        && $this->openTokenDepth(substr($out, $opener['start_out']), 'Collapsible') === 0
                        && preg_match('/\n[ \t]*\n/', substr($out, $opener['start_out'])) === 1) {
                        $restAfterClose = substr($source, $pos);
                        $isEofOrBreakBlock = (preg_match('/^[ \t]*\n*[ \t]*\S/', $restAfterClose) !== 1)
                            || (preg_match('/^\n{1,2}(' . $d . '(\d+)' . $d . ')/', $restAfterClose, $hmNoLi) && $this->isTokIn($hmNoLi[2], array('Heading' => null, 'Horiz' => null)));
                        $hasNestedSplitLead = $this->hasTok(substr($out, $opener['start_out']) . $chunk, $this->rule, 'explicit_item_start', 'split_lead');
                        if ($isEofOrBreakBlock && !$hasNestedSplitLead) {
                            $endOpts['no_li_root'] = true;
                        }
                        if (!$opener['scored']) {
                            $endOpts['trail'] = "\n";
                        }
                    } elseif ($isRoot && !$opener['in_li'] && !empty($opener['li_closed_in_nested'])
                        && $this->openTokenDepth(substr($out, $opener['start_out']), 'Blockquote') > 0) {
                        $endOpts['no_li_root'] = true;
                    } elseif (!empty($opener['loose_tail_blank_line'])
                        && (($isRoot && (preg_match('/^[ \t]*\n*[ \t]*\S/', substr($source, $pos)) !== 1 || $looseTailBeforeContainerClose))
                            || (!$isRoot && !empty($opener['scored'])))) {
                        $endOpts['no_li_root'] = true;
                    } elseif ($isRoot
                        && stripos(substr($out, $opener['start_out']), '[[/table]]') !== false
                        && preg_match('/^[ \t]*\n*[ \t]*\S/', substr($source, $pos)) !== 1
                        && (!empty($opener['in_container'])
                            || (!$opener['in_div'] && preg_match('/\[\[table(?:\s[^\]]*)?\]\]/i', substr($out, $opener['start_out'])) === 1))) {
                        $endOpts['no_li_root'] = true;
                    } elseif ($isRoot && $opener['in_div'] && !$opener['in_scored_div'] && !empty($opener['scored'])
                        && preg_match('/\[\[table(?:\s[^\]]*)?\]\]/i', substr($out, $opener['start_out'])) === 1
                        && stripos(substr($out, $opener['start_out']), '[[/table]]') !== false
                        && preg_match('/\[\[\/table\]\][ \t]*\n[ \t]*\n/i', substr($out, $opener['start_out'])) !== 1
                        && preg_match('/^[ \t]*\n*' . $d . '(\d+)' . $d . '/', substr($source, $pos), $divEndM) === 1
                        && $this->isTokIn($divEndM[1], array('Div' => 'end', 'Note' => 'end', 'Collapsible' => 'end', 'Divalign' => 'end', 'Tabview' => 'tabEnd'))) {
                        $endOpts['no_li_root'] = true;
                    }
                    $listBody = substr($out, $opener['start_out']);
                    $strayDivEndBeforeLiClose = false;
                    if (preg_match_all('/' . $d . '(\d+)' . $d . '(\s*)\[\[\/li\]\]/i', $listBody, $dlm, PREG_SET_ORDER) > 0) {
                        foreach ($dlm as $dm) {
                            if ($this->isTok($dm[1], 'Div', 'end')) {
                                $strayDivEndBeforeLiClose = true;
                                break;
                            }
                        }
                    }
                    $akNone = !$opener['has_li'] && ($override
                        || $this->hasStrayBlockCloser($chunk, $delim)
                        || ($this->hasStrayBlockCloser($listBody, $delim) && $strayDivEndBeforeLiClose));
                    $noneStart = $akNone ? $this->addListTok('explicit_none_item_start') : null;
                    $noneEnd = $akNone ? $this->addListTok('explicit_none_item_end') : null;
                    $startTok = $this->addListTok('explicit_list_start', array(
                        'list_type' => $opener['emit_type'], 'attrs' => $opener['attrs'],
                    ));
                    $out = substr($out, 0, $opener['start_out']) . $startTok . substr($out, $opener['start_out']);
                    if ($akNone) {
                        $np = $opener['start_out'] + strlen($startTok);
                        $out = substr($out, 0, $np) . $noneStart . substr($out, $np);
                    }
                    $bqCrossedAfterLiClose = !empty($opener['bq_closed_in_li']) && $this->hasUnmatchedCloseToken($chunk, 'Blockquote');
                    if ($isRoot && $bqCrossedAfterLiClose && $chunk !== '') {
                        $chunkStartOut = strlen($out) - strlen($chunk);
                        if (preg_match('/^([ \t]*\n*)([^' . $d . '\n][^' . $d . ']*?)(\n[ \t]*\n|' . $d . '(\d+)' . $d . ')/s', $chunk, $bmMid) === 1) {
                            $leadText = rtrim($bmMid[2], "\n");
                            if (trim($leadText) !== '') {
                                $wrappedLead = $bmMid[1]
                                    . $this->wiki->addToken('Paragraph', array('type' => 'start'))
                                    . $leadText
                                    . $this->wiki->addToken('Paragraph', array('type' => 'end'))
                                    . substr($chunk, strlen($bmMid[1]) + strlen($bmMid[2]));
                                $out = substr($out, 0, $chunkStartOut) . $wrappedLead;
                            }
                        }
                    }
                    $bqLiCloseTok = ($isRoot && $bqCrossedAfterLiClose && $noneEnd === null)
                        ? $this->addListTok('explicit_item_end', array('omit_close' => false))
                        : '';
                    if ($isRoot && !empty($opener['scored_noli_preserve_blank']) && $chunk !== ''
                        && preg_match('/^([ \t]*\n[ \t]*\n(?:[ \t]*\n)*)(.+)\z/s', $chunk, $snbm) === 1) {
                        $snbTail = trim($snbm[2]);
                        if ($snbTail !== '') {
                            $chunkStartOut2 = strlen($out) - strlen($chunk);
                            $snbSegs = preg_split('/(?:\n[ \t]*){2,}/', $snbTail);
                            $snbEnd = (count($snbSegs) > 1) ? count($snbSegs) - 1 : 1;
                            $out = substr($out, 0, $chunkStartOut2) . $this->wrapSegmentsInParagraphs($snbSegs, 0, $snbEnd);
                        }
                    }
                    $endTok = $this->addListTok('explicit_list_end', $endOpts);
                    $out .= ($noneEnd !== null ? $noneEnd : '') . $bqLiCloseTok . $endTok . $residual;

                    if ($isRoot) {
                        if ($looseTailBeforeContainerClose) {
                            $rootSegs = preg_split('/(?:\n[ \t]*){2,}/', substr($out, $opener['start_out']));
                            if (is_array($rootSegs) && count($rootSegs) >= 3) {
                                $out = substr($out, 0, $opener['start_out']) . $this->wrapSegmentsInParagraphs($rootSegs, 1, count($rootSegs) - 1);
                            }
                        }
                        if (!empty($opener['span_blank_loose_tail']) && trim($chunk) !== '') {
                            $tailLen = strlen($chunk) + strlen($endTok) + strlen($residual);
                            $beforeTail = substr($out, 0, strlen($out) - $tailLen);
                            if (preg_match('/(' . $d . '(\d+)' . $d . ')((?:' . $d . '\d+' . $d . ')*)\z/', $beforeTail, $sblM) === 1
                                && $this->isTok($sblM[2], 'Paragraph', 'end')
                                && !$this->hasTok($sblM[3], $this->rule, 'explicit_list_end')) {
                                $out = substr($beforeTail, 0, strlen($beforeTail) - strlen($sblM[0]))
                                    . $sblM[3] . $chunk . $sblM[1] . $endTok . $residual;
                            }
                        }
                        if (!empty($opener['in_span']) && !$this->inScoredSpan(substr($out, 0, $opener['start_out']))) {
                            $this->trimEnclosingInlineBoundary($out, $opener['start_out'], $source, $pos, 'Span', empty($opener['in_table_cell']), !empty($opener['scored']));
                        }
                        if ($this->openTokenDepth(substr($out, 0, $opener['start_out']), 'Blockquote') === 0) {
                            $this->trimEnclosingInlineBoundary($out, $opener['start_out'], $source, $pos, 'Anchor', !empty($opener['scored']), true);
                        }
                        if (!empty($opener['in_table_cell'])
                            && trim($chunk) !== ''
                            && !empty($opener['crossed_div_close'])
                            && preg_match('/^\n(\[\[\/div\]\])/i', substr($source, $pos), $ccLitCellM) === 1) {
                            $pos++;
                            $out .= ' ';
                        } elseif (empty($opener['in_table_cell'])
                            && ($ccLitM = $this->matchCrossedCloser($opener, $source, $pos)) !== null) {
                            if (trim($chunk) !== '' || !empty($opener['li_after_crossed_container'])) {
                                $tailLenCc = strlen($chunk) + strlen($endTok) + strlen($residual);
                                $beforeTailCc = substr($out, 0, strlen($out) - $tailLenCc);
                                if (empty($opener['li_after_crossed_container'])
                                    && trim($chunk) !== ''
                                    && preg_match('/(' . $d . '(\d+)' . $d . ')((?:' . $d . '\d+' . $d . ')*)\z/', $beforeTailCc, $ccTailPm) === 1
                                    && $this->isTok($ccTailPm[2], 'Paragraph', 'end')) {
                                    $pos += strlen($ccLitM[0]);
                                    $out = substr($beforeTailCc, 0, strlen($beforeTailCc) - strlen($ccTailPm[0]))
                                        . ltrim($chunk, "\n") . ' ' . $ccLitM[1] . $ccTailPm[1] . $ccTailPm[3]
                                        . $endTok . $residual
                                        . $this->addListTok('explicit_empty', array('blank_sep' => true));
                                } elseif ($opener['emit_type'] === 'ol') {
                                    $pos += strlen($ccLitM[0]);
                                    $noneItem = $this->addListTok('explicit_none_item_start')
                                        . $ccLitM[1]
                                        . $this->addListTok('explicit_none_item_end')
                                        . $this->addListTok('explicit_list_end', array('list_type' => 'ul', 'trail' => ''));
                                    if (!empty($opener['li_after_crossed_container'])) {
                                        $endLen = strlen($endTok) + strlen($residual);
                                        $out = substr($out, 0, strlen($out) - $endLen) . $noneItem . $residual;
                                    } else {
                                        $out .= "\n\n"
                                            . $this->addListTok('explicit_list_start', array('list_type' => 'ul', 'attrs' => array()))
                                            . $noneItem;
                                    }
                                } else {
                                    $pos++;
                                }
                            } elseif (empty($opener['li_after_crossed_container'])
                                && preg_match('/(' . $d . '(\d+)' . $d . ')((?:' . $d . '\d+' . $d . ')*)\z/', $out, $ccPm) === 1
                                && $this->isTok($ccPm[2], 'Paragraph', 'end')) {
                                $pos += strlen($ccLitM[0]);
                                $beforePEnd = substr($out, 0, strlen($out) - strlen($ccPm[0]));
                                $ccLeadNl = (preg_match('/' . $d . '(\d+)' . $d . $d . '(\d+)' . $d . '\n[^' . $d . ']*\z/', $beforePEnd, $ccPsM) === 1
                                    && $this->isTok($ccPsM[1], 'Paragraph', 'start')
                                    && $this->isTok($ccPsM[2], 'Collapsible', 'end'));
                                $out = $beforePEnd
                                    . ($ccLeadNl ? '' : ' ') . $ccLitM[1] . $ccPm[1] . $ccPm[3]
                                    . $this->addListTok('explicit_empty', array('blank_sep' => true));
                            }
                        }
                        $this->explicitBlocks[$startTok] = array(
                            'end_tok' => $endTok,
                            'end_key' => Text_Wiki_Internal_TokenStream::singlePlaceholderId($endTok, $delim),
                            'scored' => $opener['scored'],
                            'list_type' => $opener['emit_type'],
                            'pipe_row_literal_tail' => !empty($opener['pipe_row_literal_tail']),
                            'scored_li_had_blank' => !empty($opener['scored_li_had_blank']),
                            'ak_none' => $akNone,
                            'bq_closed_in_li' => !empty($opener['bq_closed_in_li']) && !$this->hasUnmatchedCloseToken($chunk, 'Blockquote'),
                        );
                    } else {
                        $parentIdx = count($stack) - 1;
                        if (empty($stack[$parentIdx]['in_li']) && !empty($stack[$parentIdx]['scored'])) {
                            $nestedSpan = substr($out, $opener['start_out']);
                            $nestedHasSplitLead = $this->hasTok($nestedSpan, $this->rule, 'explicit_item_start', 'split_lead');
                            if ($nestedHasSplitLead) {
                                $pStart = $stack[$parentIdx]['start_out'];
                                $preLoose = substr($out, $pStart, $opener['start_out'] - $pStart);
                                $changedPre = false;
                                $promotedPre = preg_replace_callback(
                                    '/' . $d . '(\d+)' . $d . '([^' . $d . ']+)(?=' . $d . '(\d+)' . $d . ')/s',
                                    function ($bm) use (&$changedPre) {
                                        $tokA = isset($this->wiki->tokens[(int)$bm[1]]) ? $this->wiki->tokens[(int)$bm[1]] : null;
                                        $tokB = isset($this->wiki->tokens[(int)$bm[3]]) ? $this->wiki->tokens[(int)$bm[3]] : null;
                                        if ($tokA !== null && $tokA[0] === $this->rule
                                            && Text_Wiki_Internal_TokenTraits::tokenType($tokA) === 'explicit_empty'
                                            && !empty($tokA[1]['blank_sep'])
                                            && $tokB !== null && $tokB[0] === $this->rule
                                            && Text_Wiki_Internal_TokenTraits::tokenType($tokB) === 'explicit_item_end'
                                        ) {
                                            $changedPre = true;
                                            return $this->wiki->addToken('Paragraph', array('type' => 'start'))
                                                . $bm[2]
                                                . $this->wiki->addToken('Paragraph', array('type' => 'end'));
                                        }
                                        return $bm[0];
                                    },
                                    $preLoose
                                );
                                if ($changedPre) {
                                    $preLoose = $promotedPre;
                                }
                                $preSegs = preg_split('/(?:\n[ \t]*){2,}/', $preLoose);
                                if (is_array($preSegs) && count($preSegs) >= 2) {
                                    $preLoose = $this->wrapSegmentsInParagraphs($preSegs, 1, count($preSegs));
                                    $changedPre = true;
                                }
                                if ($changedPre) {
                                    $out = substr($out, 0, $pStart) . $preLoose . substr($out, $opener['start_out']);
                                }
                            }
                        }
                        if (!empty($opener['loose_tail_blank_line']) && !empty($opener['scored'])
                            && !empty($stack[$parentIdx]['in_li'])) {
                            $ltSegs = preg_split('/(?:\n[ \t]*){2,}/', substr($out, $opener['start_out']));
                            if (is_array($ltSegs) && count($ltSegs) >= 3) {
                                $out = substr($out, 0, $opener['start_out']) . $this->wrapSegmentsInParagraphs($ltSegs, 1, count($ltSegs) - 1);
                            }
                        }
                        if (!empty($stack[$parentIdx]['in_li'])) {
                            $stack[$parentIdx]['li_body_start'] = strlen($out);
                            $stack[$parentIdx]['li_has_nested_li'] = false;
                        }
                        if ($pos < $srcLen && $source[$pos] === "\n") {
                            if ($opener['scored']) {
                                while ($pos < $srcLen && $source[$pos] === "\n") { $pos++; }
                            } else {
                                $pos++;
                            }
                        }
                    }
                } else {
                    $depth = count($stack);
                    if ($depth > 0 && !$stack[$depth - 1]['in_li'] && !empty($stack[$depth - 1]['flatten_tail'])) {
                        if (!empty($stack[$depth - 1]['flatten_li_depth'])) {
                            $stack[$depth - 1]['flatten_li_depth']--;
                            $out .= $chunk . $m[0][0];
                            continue;
                        }
                        $stack[$depth - 1]['flatten_tail'] = false;
                        if (!empty($stack[$depth - 1]['scored']) && trim($chunk) === '') {
                            if ($pos < $srcLen && $source[$pos] === "\n") { $pos++; }
                        } else {
                            $out .= $chunk;
                        }
                        continue;
                    } // REFCORR12: outer [[/li]] after flattened closer is consumed
                    $liFrameIdx = $depth - 1;
                    if ($liFrameIdx >= 1 && !$stack[$liFrameIdx]['in_li']) {
                        for ($fi = $liFrameIdx - 1; $fi >= 0; $fi--) {
                            if ($stack[$fi]['in_li']) {
                                $liFrameIdx = $fi;
                                break;
                            }
                        }
                    }
                    if ($liFrameIdx < 0 || !$stack[$liFrameIdx]['in_li']) {
                        if ($depth > 0 && strpos($chunk, "
") !== false) {
                            $chunk = preg_replace('/[ \t]+(\n[ \t]*\n)/', '$1', $chunk);
                        }
                        if ($depth > 0 && !empty($stack[$depth - 1]['scored']) && empty($stack[$depth - 1]['in_li'])) {
                            $chunk = $this->neutralizeScoredLoosePipes($chunk);
                        }
                        $out .= $chunk . $m[0][0];
                        $preserveScoredNoLiBlank = false;
                        if ($depth > 0 && !empty($stack[$depth - 1]['scored']) && empty($stack[$depth - 1]['has_li'])) {
                            if (preg_match('/\[\[table(?:\s[^\]]*)?\]\].*\[\[\/table\]\]/si', $chunk) === 1) {
                                $preserveScoredNoLiBlank = true;
                            } elseif ($this->hasTok($chunk, 'Break')) {
                                if (!empty($stack[$depth - 1]['in_table_cell'])) {
                                    $preserveScoredNoLiBlank = true;
                                    $stack[$depth - 1]['scored_noli_preserve_blank'] = true;
                                } elseif (preg_match('/\[\[\/(?:ul|ol)\]\]/i', substr($source, $pos), $closeM, PREG_OFFSET_CAPTURE) === 1) {
                                    $beforeClose = substr($source, $pos, $closeM[0][1]);
                                    $afterClose = substr($source, $pos + $closeM[0][1] + strlen($closeM[0][0]));
                                    if ((!empty($stack[$depth - 1]['in_div']) || !empty($stack[$depth - 1]['in_container']))
                                        && preg_match('/^[ \t]*\n[ \t]*\n(?:[ \t]*\n)*\S.*?\n[ \t]*\n(?:[ \t]*\n)*\S/s', $beforeClose) === 1) {
                                        $preserveScoredNoLiBlank = true;
                                        $stack[$depth - 1]['scored_noli_preserve_blank'] = true;
                                    } elseif (preg_match('/^[ \t]*\n(?:[ \t]*\n)+[ \t]*(\S+)/', $afterClose, $snm) === 1) {
                                        $isBreakBlock = false;
                                        if (preg_match('/^' . $d . '(\d+)' . $d . '/', $snm[1], $sbm) === 1) {
                                            $isBreakBlock = $this->isTokIn($sbm[1], array('Heading' => null, 'Horiz' => null, 'Blockquote' => null, 'Div' => 'end', 'Note' => 'end', 'Collapsible' => 'end', 'Divalign' => 'end', 'Footnoteitem' => 'end', 'Tabview' => 'tabEnd'));
                                        } elseif (preg_match('/^\[\[(?:ul|ol)(?:_)?(?:\s|\t|\]\])\[\[li(?:\s|\t|\]\])/i', $snm[1]) === 1) {
                                            $isBreakBlock = true;
                                        }
                                        if (!$isBreakBlock) {
                                            $preserveScoredNoLiBlank = true;
                                            $stack[$depth - 1]['scored_noli_preserve_blank'] = true;
                                        }
                                    }
                                }
                            }
                        }
                        if (!$preserveScoredNoLiBlank && $depth > 0 && $pos < $srcLen && preg_match('/^[ \t]*\n[ \t]*\n(?:[ \t]*\n)*/', substr($source, $pos), $nlm)) {
                            $pos += strlen($nlm[0]);
                            $out .= $this->addListTok('explicit_empty', array('blank_sep' => true));
                        }
                        continue;
                    }
                    if ($stack[$liFrameIdx]['li_depth'] > 1) {
                        $stack[$liFrameIdx]['li_depth']--;
                        $out .= $chunk . $m[0][0];
                        $stack[$liFrameIdx]['li_has_nested_li'] = true;
                        continue;
                    }
                    if ($liFrameIdx === $depth - 1 && !empty($stack[$liFrameIdx]['li_has_nested_li'])) {
                        $liBodyStart = $stack[$liFrameIdx]['li_body_start'];
                        $chunk = substr($out, $liBodyStart) . $chunk;
                        $out = substr($out, 0, $liBodyStart);
                        $stack[$liFrameIdx]['li_has_nested_li'] = false;
                    }
                    $endsWithPipeRow = (preg_match('/(?:^|\n)\|\|[^\n]*\|\|[ \t]*\n$/', $chunk) === 1);
                    $endsWithNativeList = (preg_match('/' . $d . '(\d+)' . $d . '\s*$/', $chunk, $nlEndM) === 1
                        && ($this->isTok($nlEndM[1], $this->rule, 'bullet_list_end')
                            || $this->isTok($nlEndM[1], $this->rule, 'number_list_end')));
                    $endsWithMathBlock = (preg_match('/' . $d . '(\d+)' . $d . '(?:\n[ \t]*){2,}$/', $chunk, $mbEndM) === 1
                        && isset($this->wiki->tokens[(int)$mbEndM[1]])
                        && $this->wiki->tokens[(int)$mbEndM[1]][0] === 'Math');
                    $endsWithStandaloneBlock = (preg_match('/' . $d . '(\d+)' . $d . '(?:\n[ \t]*){2,}$/', $chunk, $sbEndM) === 1
                        && isset($this->wiki->tokens[(int)$sbEndM[1]])
                        && in_array($this->wiki->tokens[(int)$sbEndM[1]][0], Text_Wiki_Internal_TokenTraits::EXPLICIT_LIST_STANDALONE_BLOCK_RULES, true));
                    $hadBlankAfterLiClose = ($pos < $srcLen && preg_match('/^\n[ \t]*\n/', substr($source, $pos)) === 1);
                    if ($hadBlankAfterLiClose) {
                        $stack[$liFrameIdx]['had_blank_after_li_close'] = true;
                    }
                    $liHasLooseTailBlankPre = !empty($stack[$liFrameIdx]['scored']) && !empty($stack[$liFrameIdx]['in_container'])
                        && $this->hasLooseTailBlankLineAfterLiClose($source, $pos);
                    $liScoredInContainer = (!empty($stack[$liFrameIdx]['in_container'])
                        && empty($stack[$liFrameIdx]['in_table_cell'])
                        && empty($stack[$liFrameIdx]['li_leading_nl']));
                    $liScored = (!empty($stack[$liFrameIdx]['scored']) && (empty($stack[$liFrameIdx]['in_container']) || $liScoredInContainer || $liHasLooseTailBlankPre)) || !empty($stack[$liFrameIdx]['in_scored_div']);
                    $liOpenSpan = (!empty($stack[$liFrameIdx]['in_span']) && ($this->openTokenDepth($out, 'Span') > 0))
                        || ($this->openTokenDepth($out . $chunk, 'Span') > 0);
                    $liOpenScoredSpan = $liOpenSpan && $this->inScoredSpan($out . $chunk);
                    $liOpenSize = !empty($stack[$liFrameIdx]['in_span']) && ($this->openTokenDepth($out, 'Size') > 0);
                    $liInSpan = ($liOpenSpan || $liOpenSize);
                    $nextIsFollowLiPre = (isset($matches[$mIdx + 1])
                        && empty($matches[$mIdx + 1][4][0])
                        && strtolower($matches[$mIdx + 1][1][0]) === 'li');
                    $upperFollowLiTrailing = (!empty($stack[$liFrameIdx]['is_upper'])
                        && !$liInSpan && empty($stack[$liFrameIdx]['in_div']) && empty($stack[$liFrameIdx]['in_container'])
                        && $nextIsFollowLiPre && $this->hasTrailingBlankLineAfterLiClose($source, $pos, false));
                    $wrapLastStrict = !empty($stack[$liFrameIdx]['in_div']) || !empty($stack[$liFrameIdx]['in_container']) || $liInSpan || $upperFollowLiTrailing || (empty($stack[$liFrameIdx]['is_upper']) && $this->hasTrailingBlankLineAfterLiClose($source, $pos, $liScored));
                    $wrapLast = $wrapLastStrict || !empty($stack[$liFrameIdx]['li_leading_nl']);
                    $hasLooseTailBlank = $this->hasLooseTailBlankLineAfterLiClose($source, $pos);
                    $unscoredDivLooseTail = (!$liScored && (!empty($stack[$liFrameIdx]['in_div']) || !empty($stack[$liFrameIdx]['in_divalign']) || !empty($stack[$liFrameIdx]['in_container']) || !$wrapLastStrict) && !$liInSpan && empty($stack[$liFrameIdx]['loose_wrapped']) && $hasLooseTailBlank);
                    if ($unscoredDivLooseTail) {
                        $wrapLast = false;
                    }
                    $unscoredSpanLooseTail = (!$liScored && $liOpenSpan && !$liOpenSize && empty($stack[$liFrameIdx]['loose_wrapped']) && $hasLooseTailBlank);
                    if ($unscoredSpanLooseTail && !$liOpenScoredSpan) {
                        $stack[$liFrameIdx]['unscored_span_loose_tail'] = true;
                    }
                    $scoredSpanLooseTail = (($liScored || $unscoredSpanLooseTail) && $liOpenScoredSpan && !$liOpenSize && empty($stack[$liFrameIdx]['loose_wrapped']) && $hasLooseTailBlank);
                    $preserveLastBlank = ((!$wrapLast && !$liScored && !$liInSpan && empty($stack[$liFrameIdx]['loose_wrapped']) && $hasLooseTailBlank)
                        || $scoredSpanLooseTail
                        || $unscoredSpanLooseTail);
                    if (((!$wrapLastStrict || $liScored) && !$liInSpan || $scoredSpanLooseTail) && empty($stack[$liFrameIdx]['loose_wrapped']) && $hasLooseTailBlank) {
                        $stack[$liFrameIdx]['loose_tail_blank_line'] = true;
                    }
                    $scoredTrailingPipeBlank = ($liScored && !$liInSpan && empty($stack[$liFrameIdx]['loose_wrapped'])
                        && preg_match('/^[ \t]*\n\[\[\/(?:ul|ol)\]\][ \t]*\n(?:[ \t]*\n)+[ \t]*\|\|/i', substr($source, $pos)) === 1);
                    $scoredTrailingFootnoteBlank = ($liScored && empty($stack[$liFrameIdx]['is_upper']) && !$liInSpan && empty($stack[$liFrameIdx]['loose_wrapped'])
                        && !empty($stack[$liFrameIdx]['in_footnote'])
                        && $this->hasTrailingBlankLineAfterLiClose($source, $pos, true));
                    $scoredPipeLeadBlank = ($liScored && empty($stack[$liFrameIdx]['is_upper']) && !$liInSpan && empty($stack[$liFrameIdx]['loose_wrapped'])
                        && !empty($stack[$liFrameIdx]['pipe_lead']));
                    $scoredTrailingTableDivalign = ($liScored && !$liInSpan && empty($stack[$liFrameIdx]['is_upper'])
                        && empty($stack[$liFrameIdx]['in_div']) && empty($stack[$liFrameIdx]['in_scored_div'])
                        && empty($stack[$liFrameIdx]['in_container']) && empty($stack[$liFrameIdx]['loose_wrapped'])
                        && preg_match('/\n\|\|[^\n]*\|\|[ \t]*\n[ \t]*\n/', $chunk) === 1
                        && ((preg_match('/^\[\[\/(?:ul|ol)\]\][ \t]*\n' . $d . '(\d+)' . $d . '/i', substr($source, $pos), $dtM) === 1
                                && $this->isTok($dtM[1], 'Divalign', 'start'))
                            || preg_match('/^\[\[\/(?:ul|ol)\]\][ \t]*\n(?:[ \t]*\n)+[ \t]*\[\[(?:ul|ol)(?:_|\b)/i', substr($source, $pos)) === 1));
                    $scoredTrailingTableBlank = ($liScored && !$liInSpan && empty($stack[$liFrameIdx]['is_upper'])
                        && empty($stack[$liFrameIdx]['in_div']) && empty($stack[$liFrameIdx]['in_scored_div'])
                        && empty($stack[$liFrameIdx]['in_container']) && empty($stack[$liFrameIdx]['loose_wrapped'])
                        && $wrapLastStrict
                        && preg_match('/\n\|\|[^\n]*\|\|[ \t]*\n[ \t]*\n/', $chunk) === 1);
                    $scoredTrailingSpaceBlank = ($liScored && !$liInSpan && empty($stack[$liFrameIdx]['loose_wrapped'])
                        && ($this->hasScoredTrailingSpaceBlankLineAfterLiClose($source, $pos)
                            || $this->hasScoredTrailingProseAfterLiClose($source, $pos)
                            || $hasLooseTailBlank
                            || $scoredTrailingPipeBlank
                            || $scoredTrailingFootnoteBlank
                            || $scoredPipeLeadBlank
                            || $scoredTrailingTableBlank));
                    if ($liScored && preg_match('/\n[ \t]*\n/', preg_replace('/(?:\n[ \t]*){2,}$/', '', $chunk)) === 1) {
                        $stack[$liFrameIdx]['scored_li_had_blank'] = true;
                        $stack[0]['scored_li_had_blank'] = true;
                    }
                    if (!empty($stack[$liFrameIdx]['li_start_key']) && $this->liChunkHasSplitLiteralLead($chunk, $d)) {
                        $this->wiki->tokens[$stack[$liFrameIdx]['li_start_key']][1]['split_lead'] = true;
                    }
                    $nextIsFollowLi = (isset($matches[$mIdx + 1])
                        && empty($matches[$mIdx + 1][4][0])
                        && strtolower($matches[$mIdx + 1][1][0]) === 'li');
                    $spanBlankLooseTail = ($liOpenSpan && !$liOpenSize && !$hasLooseTailBlank
                        && preg_match('/^\n(?:[ \t]*\n)*(?!\[\[(?:\/(?:ul|ol)|li(?![_a-z0-9])))\S/i', substr($source, $pos)) === 1);
                    if ($spanBlankLooseTail) {
                        $stack[$liFrameIdx]['span_blank_loose_tail'] = true;
                    }
                    $crossedTableHasPostTail = (!empty($stack[$liFrameIdx]['in_table_cell'])
                        && preg_match('/\[\[\/table\]\][ \t]*\n[ \t]*\n\S/i', $chunk) === 1
                        && preg_match('/^\[\[\/(?:ul|ol)\]\][ \t]*\n[ \t]*\n\S/i', substr($source, $pos)) === 1);
                    if ($crossedTableHasPostTail) {
                        $stack[$liFrameIdx]['crossed_table_post_tail'] = true;
                    }
                    $nextIsRealFollowLi = ($nextIsFollowLi && !$hasLooseTailBlank
                        && preg_match('/^[ \t]*\n?\[\[li(?![_a-z0-9])/i', substr($source, $pos)) === 1);
                    $scoredNonFinalWrap = ($liScored && !$liInSpan && empty($stack[$liFrameIdx]['is_upper'])
                        && empty($stack[$liFrameIdx]['in_div']) && empty($stack[$liFrameIdx]['in_scored_div'])
                        && empty($stack[$liFrameIdx]['in_container'])
                        && empty($stack[$liFrameIdx]['loose_wrapped']) && $nextIsRealFollowLi && $wrapLastStrict);
                    $upperSplitBare = (!empty($stack[$liFrameIdx]['is_upper'])
                        && !$liInSpan && empty($stack[$liFrameIdx]['in_div']) && empty($stack[$liFrameIdx]['in_container'])
                        && $nextIsFollowLi && !$wrapLastStrict && preg_match('/\n[ \t]*\n(?:[ \t]*\n)*[ \t]*\S/', $chunk) === 1);
                    if ($upperFollowLiTrailing && (preg_match('/\n[ \t]*\n/', $chunk) === 1
                        || $this->hasTok(substr($out, $stack[$liFrameIdx]['start_out']), 'Paragraph'))) {
                        $stack[$liFrameIdx]['upper_li_had_p_split'] = true;
                    }
                    $upperSplitBareSegs = null;
                    if ($upperSplitBare) {
                        $uSegsCand = $this->splitExplicitItemSegments($chunk);
                        if (count($uSegsCand) >= 2 && !$this->explicitSegmentStartsWithBlock($uSegsCand[1])) {
                            $upperSplitBareSegs = $uSegsCand;
                        }
                    }
                    if ($crossedTableHasPostTail) {
                    } elseif ($upperSplitBareSegs !== null) {
                        $chunk = array_shift($upperSplitBareSegs)
                            . $this->addListTok('explicit_list_end', array('list_type' => $stack[$liFrameIdx]['emit_type'], 'trail' => ''))
                            . implode("
", $upperSplitBareSegs);
                    } else {
                        $chunk = $this->formatLiChunk($chunk, $liInSpan, $liScored && !$scoredNonFinalWrap && !$upperFollowLiTrailing && !$scoredTrailingTableDivalign, $wrapLast || $scoredTrailingTableDivalign, $preserveLastBlank || $scoredTrailingSpaceBlank, !$wrapLastStrict, !$nextIsFollowLi, ($liOpenScoredSpan && !$liOpenSize) && !$spanBlankLooseTail, $scoredPipeLeadBlank);
                    }
                    $unmatchedCloses = $this->scanUnmatchedCloses($chunk);
                    // General crossed-close framing: an unmatched block end inside
                    // [[li]] crossed its container; record it per rule gated on the
                    // matching open-context flag (Blockquote is unconditional).
                    $crossedCloseMap = array(
                        'Blockquote' => array(null, 'bq_closed_in_li'),
                        'Div' => array('in_div', 'crossed_div_close'),
                        'Note' => array('in_container', 'crossed_note_close'),
                        'Collapsible' => array('in_container', 'crossed_collapsible_close'),
                        'Divalign' => array('in_divalign', 'crossed_divalign_close'),
                    );
                    foreach ($crossedCloseMap as $crossedRule => $crossedSpec) {
                        if (empty($unmatchedCloses[$crossedRule])) { continue; }
                        if ($crossedSpec[0] !== null && empty($stack[$liFrameIdx][$crossedSpec[0]])) { continue; }
                        $stack[$liFrameIdx][$crossedSpec[1]] = true;
                    }
                    $hasUnmatchedDivClose = !empty($stack[$liFrameIdx]['in_div']) && !empty($unmatchedCloses['Div']);
                    $crossedDivClose = $hasUnmatchedDivClose
                        && preg_match('/' . $d . '(\d+)' . $d . '\s*$/', $chunk, $cdEndM) === 1
                        && $this->isTok($cdEndM[1], 'Div', 'end');
                    if ($crossedDivClose && preg_match('/(' . $d . '(\d+)' . $d . ')\n$/', $chunk, $cdm)
                        && $this->isTok($cdm[2], 'Div', 'end')) {
                        $chunk = substr($chunk, 0, -1) . $this->wiki->addToken('Newline', array());
                    }
                    $crossedDivEmitClose = $crossedDivClose
                        && !((!empty($stack[$liFrameIdx]['in_scored_div']) || !empty($stack[$liFrameIdx]['scored']))
                            && preg_match('/^[ \t]*\n*(?!\[\[\/(?:ul|ol)\]\])\S/i', substr($source, $pos)) === 1);
                    $crossedTableClose = !empty($stack[$liFrameIdx]['in_table_cell'])
                        && stripos($chunk, '[[/table]]') !== false
                        && !$crossedTableHasPostTail;
                    $omitClose = empty($stack[$liFrameIdx]['loose_wrapped']) && !$crossedDivEmitClose && !$crossedTableClose && !($liFrameIdx < $depth - 1 && !empty($stack[$depth - 1]['in_container']));
                    $liEndOpts = array('omit_close' => $omitClose);
                    $nextPosAfterNl = $pos;
                    if ($nextPosAfterNl < $srcLen && $source[$nextPosAfterNl] === "\n") {
                        while ($nextPosAfterNl < $srcLen && preg_match('/^\n[ \t]*(?=\n|$)/', substr($source, $nextPosAfterNl), $nlm)) {
                            $nextPosAfterNl += strlen($nlm[0]);
                        }
                        if ($nextPosAfterNl < $srcLen && $source[$nextPosAfterNl] === "\n") { $nextPosAfterNl++; }
                    }
                    if ($omitClose && $residual === '' && !$hadBlankAfterLiClose
                        && preg_match('/[ \t]$/', $chunk) === 1
                        && $nextPosAfterNl < $srcLen && $source[$nextPosAfterNl] !== $delim) {
                        $nextIsStructuralTag = (isset($matches[$mIdx + 1]) && $matches[$mIdx + 1][0][1] === $nextPosAfterNl && $this->nextMatchIsCloserOrLi($matches, $mIdx + 1, $depth, true));
                        if (!$nextIsStructuralTag) {
                            $liEndOpts['trail_space'] = true;
                        }
                    }
                    $out .= $chunk . $this->addListTok('explicit_item_end', $liEndOpts) . $residual; // crossed loose-wrap or crossed-div lists need a real </li> for tidy repair
                    $stack[$liFrameIdx]['in_li'] = false;
                    $stack[$liFrameIdx]['li_depth'] = 0;
                    if ($liFrameIdx < $depth - 1) {
                        $stack[$liFrameIdx]['li_closed_in_nested'] = true;
                    }
                    $pos = $nextPosAfterNl;
                    $scoredNativeListPostProse = ($endsWithNativeList && $liScored && preg_match('/\[\[\/(?:ul|ol)\]\][ \t]*\n(?![ \t]*\n)[ \t]*[^\s\[<]/i', substr($source, $pos)) === 1);
                    $endsWithSelfTable = (!$liScored
                        && (!empty($stack[$liFrameIdx]['in_div']) || !empty($stack[$liFrameIdx]['in_container']))
                        && empty($stack[$liFrameIdx]['in_table_cell'])
                        && $hadBlankAfterLiClose
                        && preg_match('/\[\[table(?:\s[^\]]*)?\]\].*\[\[\/table\]\][ \t]*$/si', $chunk) === 1);
                    if (($endsWithPipeRow || (($endsWithNativeList || $endsWithMathBlock) && $hasLooseTailBlank) || $scoredNativeListPostProse || $endsWithStandaloneBlock || $endsWithSelfTable) && $pos < $srcLen) {
                        $nextIsListCloseOrValidLi = (isset($matches[$mIdx + 1]) && $matches[$mIdx + 1][0][1] === $pos && $this->nextMatchIsCloserOrLi($matches, $mIdx + 1, $depth, false));
                        if (!$nextIsListCloseOrValidLi) {
                            $out .= "\n\n";
                            if ($endsWithPipeRow) {
                                $stack[$liFrameIdx]['pipe_row_literal_tail'] = true;
                            }
                            if ($endsWithStandaloneBlock) {
                                $stack[$liFrameIdx]['loose_tail_blank_line'] = true;
                            }
                        }
                    }
                }
            }
        }

        for ($i = count($stack) - 1; $i >= 0; $i--) {
            $st = ($stack[$i]['is_upper'] && !empty($stack[$i]['absorbed_close']))
                ? ''
                : $stack[$i]['raw'];
            $out = substr($out, 0, $stack[$i]['start_out']) . $st . substr($out, $stack[$i]['start_out']);
        }
        $eofUpper = false;
        $lastAbsorbedScoredUpper = null;
        for ($i = count($stack) - 1; $i >= 0; $i--) {
            if ($stack[$i]['is_upper'] && !empty($stack[$i]['absorbed_close'])) {
                $eofUpper = (empty($stack[$i]['scored']) && $stack[$i]['has_li']);
                if (!empty($stack[$i]['scored']) && $stack[$i]['has_li']) {
                    $lastAbsorbedScoredUpper = $stack[$i];
                }
                break;
            }
        }
        if ($eofUpper && trim(substr($source, $pos)) === '' && substr($out, -1) !== "\n" && !(preg_match('/' . $d . '(\d+)' . $d . '$/', $out, $em4) && $this->isTok($em4[1], 'Newline', ''))) { $out .= $this->wiki->addToken('Newline', array()); } // s129 unclosed uppercase EOF trailing break
        $rest = substr($source, $pos);
        $lastAbsorbedUpperClose = null;
        for ($i = count($stack) - 1; $i >= 0; $i--) {
            if ($stack[$i]['is_upper'] && !empty($stack[$i]['absorbed_close'])
                && (!empty($stack[$i]['upper_li_had_p_split'])
                    || (!empty($stack[$i]['has_li']) && empty($stack[$i]['had_nl_after_open'])
                        && empty($stack[$i]['in_div'])
                        && empty($stack[$i]['in_container']) && empty($stack[$i]['in_span'])
                        && empty($stack[$i]['in_table_cell'])))) {
                $lastAbsorbedUpperClose = $stack[$i];
                break;
            }
        }
        $handledScoredBlockClose = false;
        if ($lastAbsorbedScoredUpper !== null && trim($rest) !== ''
            && preg_match('/^([^\n]+)(\n*)$/', $rest, $rm) === 1) {
            $upperSpan = substr($out, $lastAbsorbedScoredUpper['start_out']);
            $hasBlockBeforeLastLi = $this->hasTok($upperSpan, $this->rule, 'bullet_list_end') || $this->hasTok($upperSpan, $this->rule, 'number_list_end');
            if ($hasBlockBeforeLastLi) {
                $rest = $rm[1] . $this->wiki->addToken('Paragraph', array('type' => 'end')) . $rm[2];
                $handledScoredBlockClose = true;
            }
        }
        if (!$handledScoredBlockClose && $lastAbsorbedUpperClose !== null && trim($rest) !== ''
            && preg_match('/^([^\n]+)(\n*)$/', $rest, $rmU) === 1) {
            $rest = $rmU[1]
                . $this->addListTok('explicit_item_end', array('omit_close' => false))
                . $this->addListTok('explicit_list_end', array('list_type' => $lastAbsorbedUpperClose['emit_type'], 'trail' => ''))
                . $rmU[2];
        }
        $out = $this->stripNativeListStartNewline($out . $rest, $d);
        $this->wiki->source = $this->finalizeExplicitListBoundaries($out);
    }
    protected function countLiClosersInScope(array $matches, $startIdx, $outerDepth = 1, $initialListDepth = 0)
    {
        $remClosers = 0;
        $n = count($matches);
        for ($i = $startIdx; $i < $n; $i++) {
            if (isset($matches[$i][4][0]) && $matches[$i][4][0] !== '') {
                $ct = strtolower($matches[$i][4][0]);
                if ($ct === 'ul' || $ct === 'ol') {
                    $remClosers++;
                }
            }
        }
        $count = 0;
        $listDepth = $initialListDepth;
        for ($i = $startIdx; $i < $n; $i++) {
            $m = $matches[$i];
            $isClose = (isset($m[4][0]) && $m[4][0] !== '');
            if (!$isClose) {
                $t = strtolower($m[1][0]);
                if (($t === 'ul' || $t === 'ol') && ($outerDepth + $listDepth < $remClosers)) {
                    $listDepth++;
                }
            } else {
                $ct = strtolower($m[4][0]);
                if ($ct === 'ul' || $ct === 'ol') {
                    $remClosers--;
                    if ($listDepth === 0) {
                        break;
                    }
                    $newTotal = min($outerDepth + $listDepth - 1, $remClosers);
                    if ($newTotal < $outerDepth) {
                        break;
                    }
                    $listDepth = $newTotal - $outerDepth;
                } elseif ($ct === 'li') {
                    $count++;
                }
            }
        }
        return $count;
    }
    protected function trimBeforeListClose($chunk, $d)
    {
        if (preg_match('/(' . $d . '(\d+)' . $d . ')\n+$/', $chunk, $ntm)
            && $this->isTokIn($ntm[2], array($this->rule => array('bullet_list_end', 'number_list_end'), 'Blockquote' => 'end'))) {
            return rtrim($chunk, "\n");
        }
        if (preg_match('/^(?:' . $d . '\d+' . $d . '|\s)*$/', $chunk) === 1) { return rtrim($chunk, "\n"); }
        return (substr($chunk, -1) === "\n") ? substr($chunk, 0, -1) : $chunk;
    }
    protected function stripNativeListStartNewline($out, $d)
    {
        return preg_replace_callback(
            '/(' . $d . '(\d+)' . $d . ')(' . $d . '(\d+)' . $d . ')(' . $d . '(\d+)' . $d . ')\n/',
            function ($nm) {
                $ok = $this->isTok($nm[2], $this->rule, 'explicit_list_start')
                    && ($this->isTok($nm[4], $this->rule, 'bullet_item_end') || $this->isTok($nm[4], $this->rule, 'number_item_end'))
                    && ($this->isTok($nm[6], $this->rule, 'bullet_list_end') || $this->isTok($nm[6], $this->rule, 'number_list_end'));
                return $ok ? ($nm[1] . $nm[3] . $nm[5]) : $nm[0];
            },
            $out
        );
    }
    protected function processBeforeNestedList($chunk, $inLi, $outSoFar, $parentScored = false, $childScored = false)
    {
        if (!$inLi) {
            $d = preg_quote($this->wiki->delim, '/');
            if ($childScored && preg_match('/' . $d . '(\d+)' . $d . '\n{2,}$/', $chunk, $dam)
                && $this->isTok($dam[1], 'Divalign', 'start')) {
                return $chunk;
            }
            if (substr($chunk, -1) === "\n" && ($childScored || trim($chunk) === '')) {
                return substr($chunk, 0, -1);
            }
            return $chunk;
        }
        $inSpan = ($this->openTokenDepth($outSoFar, 'Span') > 0 || $this->openTokenDepth($outSoFar, 'Size') > 0);
        if (preg_match('/^(.*?)(\n[ \t]*\n+)$/s', $chunk, $bm)) {
            $d = preg_quote($this->wiki->delim, '/');
            if ($childScored
                && preg_match('/' . $d . '(\d+)' . $d . '$/', $bm[1], $nlM)
                && ($this->isTok($nlM[1], $this->rule, 'bullet_list_end')
                    || $this->isTok($nlM[1], $this->rule, 'number_list_end'))) {
                return $this->formatLiChunk($bm[1], $inSpan, $parentScored);
            }
            return $this->formatLiChunk($bm[1], $inSpan, $parentScored) . $this->addListTok('explicit_raw_nl');
        }
        $formatted = $this->formatLiChunk($chunk, $inSpan, $parentScored);
        if ($childScored && substr($formatted, -1) === "\n") {
            $formatted = substr($formatted, 0, -1);
        }
        return $formatted;
    }
    protected function hasTrailingBlankLineAfterListClose($source, $pos)
    {
        return preg_match('/^[ \t]*\n(?:[ \t]*\n)+[ \t]*\S/', substr($source, $pos)) === 1;
    }
    protected function isInsideOpenTableCell($before, $after)
    {
        if ((stripos($before, '[[cell') === false && stripos($before, '[[hcell') === false)
            || (stripos($after, '[[/cell]]') === false && stripos($after, '[[/hcell]]') === false)
            || stripos($before, '[[table') === false || stripos($after, '[[/table]]') === false) {
            return false;
        }
        if (!preg_match_all('/\[\[table(?:\s[^\]]*)?\]\]/i', $before, $_tm, PREG_OFFSET_CAPTURE)) {
            return false;
        }
        $lastTableOpen = end($_tm[0]);
        $afterTableOpen = substr($before, $lastTableOpen[1] + strlen($lastTableOpen[0]));
        if (!preg_match('/^(.*?)\[\[row(?:\s[^\]]*)?\]\]/si', $afterTableOpen, $_trm) || trim($_trm[1]) !== '') {
            return false;
        }
        $cellScope = $before;
        if (preg_match_all('/\[\[\/(?:row|table)\]\]/i', $before, $_cm, PREG_OFFSET_CAPTURE)) {
            $lastClose = end($_cm[0]);
            $cellScope = substr($before, $lastClose[1] + strlen($lastClose[0]));
        }
        if (preg_match_all('/\[\[row(?:\s[^\]]*)?\]\]/i', $cellScope, $_rmOpen, PREG_OFFSET_CAPTURE)) {
            $lastRowOpen = end($_rmOpen[0]);
            $afterRowOpen = substr($cellScope, $lastRowOpen[1] + strlen($lastRowOpen[0]));
            if (preg_match('/^(.*?)\[\[(?:h)?cell(?:\s[^\]]*)?\]\]/si', $afterRowOpen, $_rcm) && trim($_rcm[1]) !== '') {
                return false;
            }
        }
        if (preg_match_all('/\[\[(?:h)?cell(?:\s[^\]]*)?\]\]/i', $cellScope, $_m1)
            <= preg_match_all('/\[\[\/(?:h)?cell\]\]/i', $cellScope, $_m2)) {
            return false;
        }
        if (preg_match('/\[\[\/(?:h)?cell\]\](.*?)\[\[\/row\]\]/si', $after, $rm)
            && trim($rm[1]) !== '' && stripos($rm[1], '[[cell') === false && stripos($rm[1], '[[hcell') === false) {
            return false;
        }
        if (!preg_match('/\[\[\/row\]\](.*?)\[\[\/table\]\]/si', $after, $tm)) {
            return false;
        }
        if (trim($tm[1]) !== '' && stripos($tm[1], '[[row') === false
            && preg_match('/\[\[\/row\]\].*?\[\[\/table\]\](?:\s*\[\[\/(?:h)?cell\]\]\s*\[\[\/row\]\]\s*\[\[\/table\]\]){2}/si', $after) !== 1) {
            return false;
        }
        return true;
    }
    protected function hasTrailingBlankLineAfterLiClose($source, $pos, $scored = false)
    {
        $tail = substr($source, $pos);
        $d = preg_quote($this->wiki->delim, '/');
        if (preg_match('/^[ \t]*\n(?:[ \t]*\n)+[ \t]*\S/', $tail) === 1) { return true; }
        if (preg_match('/^[ \t]*\n?\[\[(?:\/(?:ul|ol|li)\]\]|li(?![_a-z0-9])|(?:ul|ol)_?[ \t\]])/i', $tail) === 1
            && preg_match('/\n[ \t]*\n(?:[ \t]*\n)*[ \t]*(\S[^\n]*)/', $tail, $m, PREG_OFFSET_CAPTURE) === 1) {
            $beforeBlank = substr($tail, 0, $m[0][1]);
            $afterBlankLine = $m[1][0];
            if (preg_match('/\[\[\/(?:ul|ol)\]\]/i', $beforeBlank) === 1) {
                if (!$scored && strncmp($afterBlankLine, '||', 2) === 0) {
                    return false;
                }
                if (preg_match('/^' . $d . '(\d+)' . $d . '/', $afterBlankLine, $fnm)
                    && ($this->isTok($fnm[1], 'Footnoteitem', 'end')
                        || $this->isTok($fnm[1], 'Footnoteblock', 'start'))) {
                    return false;
                }
            }
            return true;
        }
        return false;
    }
    protected function hasLooseTailBlankLineAfterLiClose($source, $pos)
    {
        $tail = substr($source, $pos);
        if (substr($tail, 0, 1) === "\n") {
            $tail = substr($tail, 1);
        }
        if ($tail === '' || preg_match('/^\[\[(?:\/(?:ul|ol)|li(?![_a-z0-9]))/i', $tail) === 1) {
            return false;
        }
        if (preg_match('/\[\[(?:\/?(?:ul|ol)|li(?![_a-z0-9]))/i', $tail, $m, PREG_OFFSET_CAPTURE)) {
            $tail = substr($tail, 0, $m[0][1]);
        }
        return preg_match('/\n[ \t]*\n/', $tail) === 1;
    }
    protected function hasScoredTrailingSpaceBlankLineAfterLiClose($source, $pos)
    {
        $tail = substr($source, $pos);
        if (!preg_match('/\[\[\/(?:ul|ol)\]\]/i', $tail, $cm, PREG_OFFSET_CAPTURE)) {
            return false;
        }
        $beforeClose = substr($tail, 0, $cm[0][1]);
        if (preg_match('/\[\[(?:ul|ol|li(?![_a-z0-9]))/i', $beforeClose) === 1) {
            return false;
        }
        $afterClose = substr($tail, $cm[0][1] + strlen($cm[0][0]));
        return preg_match('/^[ \t]+\n(?:[ \t]*\n)+[ \t]*\S/', $afterClose) === 1;
    }
    protected function hasScoredTrailingProseAfterLiClose($source, $pos)
    {
        $tail = substr($source, $pos);
        return preg_match('/^(?:[ \t]*\n?[ \t]*\[\[\/(?:li|ul|ol)\]\])+[ \t]*\n(?![ \t]*\n)[ \t]*[^\s\[<]/i', $tail) === 1;
    }
    protected function liChunkHasSplitLiteralLead($chunk, $d)
    {
        $trimmed = preg_replace('/(?:\n[ \t]*){2,}$/', '', $chunk);
        if (preg_match('/\n[ \t]*\n/', $trimmed) !== 1) {
            return false;
        }
        $segments = $this->splitExplicitItemSegments($trimmed);
        if (count($segments) <= 1) {
            return false;
        }
        return trim(preg_replace('/' . $d . '\d+' . $d . '/', '', $segments[0])) !== '';
    }
    protected function formatLiChunk($chunk, $insideSpan, $scored = false, $wrapLastSeg = true, $preserveLastBlank = false, $skipLastAfterBlockquote = false, $stripTrailingPipeNl = true, $insideSpanOnly = false, $pipeLead = false)
    {
        $chunk = preg_replace('/(?:\n[ \t]*){2,}$/', '', $chunk);
        if ($stripTrailingPipeNl && preg_match('/\n\|\|[^\n]*\|\|[ \t]*\n$/', $chunk) === 1) { $chunk = substr($chunk, 0, -1); }
        if (preg_match('/\n[ \t]*\n/', $chunk) !== 1) { return $chunk; }
        $split = $this->splitExplicitItemSegmentsWithSeparators($chunk);
        $segments = $split[0]; $separators = $split[1];
        if (count($segments) <= 1) { return $chunk; }
        $rebuilt = array_shift($segments);
        $nonEmpty = array(); $nonEmptySeps = array();
        foreach ($segments as $segIdx => $seg) {
            if (trim($seg) !== '') { $nonEmpty[] = $seg; $nonEmptySeps[] = isset($separators[$segIdx]) ? $separators[$segIdx] : ''; }
        }
        $lastIdx = count($nonEmpty) - 1;
        $prevWasDeflist = false; $prevWasTable = false;
        foreach ($nonEmpty as $idx => $seg) {
            if (preg_match('/\n\|\|[^\n]*\|\|[ \t]*$/', $rebuilt) === 1) {
                $rebuilt .= "\n";
                $prevWasTable = true;
            }
            if ($this->explicitSegmentStartsWithBlock($seg)) {
                $d = preg_quote($this->wiki->delim, '/');
                $inline = preg_match('/^\s*' . $d . '(\d+)' . $d . '/', $seg, $sm)
                    && isset($this->wiki->tokens[(int)$sm[1]])
                    && in_array($this->wiki->tokens[(int)$sm[1]][0], array('Math', 'Tabview'), true);
                $prevEndsDeflist = (preg_match('/(?:^|\n): [^\n]+:[^\n]*$/', $rebuilt) === 1);
                $rebuilt .= ($inline || $prevEndsDeflist) ? "\n\n" . $seg
                    : $this->addListTok('explicit_raw_nl') . $seg;
                $prevWasDeflist = false; $prevWasTable = false;
                continue;
            }
            if (strncmp($seg, ': ', 2) === 0 && (strpos($seg, "\n") !== false || $idx < $lastIdx)) {
                // REFCORR342: a deflist segment right after a Blockquote end with only the
                // Blockquote rule's own trailing "\n\n" (no blank line in the source)
                // stays literal: raw Blockquote consumes the quoted line's newline, so
                // Deflist cannot match without a real blank line. Join with a raw-nl
                // token (renders "\n" but carries no literal newline for Deflist to
                // anchor on) instead of padding a synthetic blank line. A separator
                // with an extra blank line (3+ newlines or spaces) keeps the "\n\n" pad.
                $sepBefore = isset($nonEmptySeps[$idx]) ? $nonEmptySeps[$idx] : '';
                $dBq = preg_quote($this->wiki->delim, '/');
                $prevEndsBlockquote = (preg_match('/' . $dBq . '(\d+)' . $dBq . '$/', $rebuilt, $bqDm) === 1
                    && $this->isTok($bqDm[1], 'Blockquote', 'end'));
                if ($prevEndsBlockquote && $sepBefore === "\n\n") {
                    $rebuilt .= $this->addListTok('explicit_raw_nl') . $seg . (substr($seg, -1) === "\n" ? '' : "\n");
                } else {
                    $rebuilt .= "\n\n" . $seg . (substr($seg, -1) === "\n" ? '' : "\n");
                }
                $prevWasDeflist = true;
                continue;
            }
            if (preg_match('/^\|\|[^\n]*\|\|[ \t]*(?:\n|\z)/', $seg) === 1) {
                $rebuilt .= "\n\n" . $seg . (substr($seg, -1) === "\n" ? '' : "\n");
                $prevWasDeflist = false; $prevWasTable = false;
                continue;
            }
            if ($scored && !$insideSpan && $idx !== $lastIdx && preg_match('/\n\|\|[^\n]*\|\|[ \t]*$/', $seg) === 1) {
                $rebuilt .= $this->addListTok('explicit_empty', array('blank_sep' => true)) . $seg . "\n";
                $prevWasDeflist = false; $prevWasTable = true;
                continue;
            }
            if ($idx === $lastIdx) {
                if (($scored && !$insideSpan) || !$wrapLastSeg) {
                    $rebuilt .= $preserveLastBlank ? ("\n\n" . $seg) : ($this->addListTok('explicit_empty', array('blank_sep' => true)) . $seg);
                    $prevWasDeflist = false; $prevWasTable = false;
                    continue;
                }
                if ($skipLastAfterBlockquote) {
                    $d = preg_quote($this->wiki->delim, '/');
                    if ($prevWasDeflist || $prevWasTable
                        || (preg_match('/' . $d . '(\d+)' . $d . '\s*$/', $rebuilt, $bqm)
                            && $this->isTokIn($bqm[1], array('Blockquote' => 'end', $this->rule => array('bullet_list_end', 'number_list_end'), 'Horiz' => null)))) {
                        $rebuilt .= $this->addListTok('explicit_raw_nl') . $seg;
                        $prevWasDeflist = false; $prevWasTable = false;
                        continue;
                    }
                }
            }
            if ($insideSpan) {
                if ($idx === 0) {
                    $rebuilt .= $this->addListTok('explicit_br_no_nl') . $this->addListTok('explicit_raw_nl') . $this->addListTok('explicit_br_no_nl');
                }
                if (($insideSpanOnly && $scored || $preserveLastBlank) && $idx === $lastIdx) {
                    $rebuilt .= ($preserveLastBlank ? "\n\n" : $this->addListTok('explicit_raw_nl')) . $seg;
                    $prevWasDeflist = false; $prevWasTable = false;
                    continue;
                }
            }
            $rebuilt .= ($pipeLead ? "\n\n" : $this->addListTok('explicit_raw_nl'))
                . $this->wiki->addToken('Paragraph', array('type' => 'start')) . $seg
                . $this->wiki->addToken('Paragraph', array('type' => 'end'))
                . $this->addListTok('explicit_empty', array('blank_sep' => true));
            $prevWasDeflist = false; $prevWasTable = false;
        }
        return $rebuilt;
    }
    protected function splitExplicitItemSegments($body)
    {
        $split = $this->splitExplicitItemSegmentsWithSeparators($body);
        return $split[0];
    }
    protected function splitExplicitItemSegmentsWithSeparators($body)
    {
        $delim = $this->wiki->delim; $len = strlen($body);
        $segments = array(); $separators = array(); $segStart = 0; $depth = 0; $tableDepth = 0;
        for ($pos = 0; $pos < $len; ) {
            if ($body[$pos] === $delim && ($closePos = strpos($body, $delim, $pos + 1)) !== false) {
                $idStr = substr($body, $pos + 1, $closePos - $pos - 1);
                if (ctype_digit($idStr) && isset($this->wiki->tokens[(int)$idStr])
                    && in_array($this->wiki->tokens[(int)$idStr][0], Text_Wiki_Internal_TokenTraits::EXPLICIT_LIST_BLOCK_RULES, true)) {
                    $ty = Text_Wiki_Internal_TokenTraits::tokenType($this->wiki->tokens[(int)$idStr]);
                    $depth = ($ty === 'start' || $ty === 'tabStart') ? $depth + 1
                        : ((($ty === 'end' || $ty === 'tabEnd') && $depth > 0) ? $depth - 1 : $depth);
                }
                $pos = $closePos + 1;
            } elseif ($body[$pos] === '[' && preg_match('/\G\[\[(\/)?table(?:\s[^\]]*)?\]\]/i', $body, $tm, 0, $pos)) {
                if (!empty($tm[1])) {
                    if ($tableDepth > 0) { $tableDepth--; }
                } else {
                    $tableDepth++;
                }
                $pos += strlen($tm[0]);
            } elseif ($depth === 0 && $tableDepth === 0 && $body[$pos] === "\n" && preg_match('/\G\n[ \t]*\n+/', $body, $bm, 0, $pos)) {
                $segments[] = substr($body, $segStart, $pos - $segStart);
                $separators[] = $bm[0];
                $pos += strlen($bm[0]);
                $segStart = $pos;
            } else {
                $pos++;
            }
        }
        $segments[] = substr($body, $segStart);
        return array($segments, $separators);
    }
    // REFCORR342: in an unwrapped (no-[[li]]) explicit segment, a ": " line directly
    // after a Blockquote end with only Blockquote's own trailing "\n\n" (exactly two
    // newlines, i.e. no blank line in the source) must not reach Deflist with a
    // literal blank line before ": ". Replace that separator with an explicit_raw_nl
    // token (renders "\n" but is not a literal newline Deflist/Paragraph can anchor
    // on), mirroring the formatLiChunk deflist join above. Three or more newlines
    // (a real blank line) are left untouched so a genuine deflist still forms.
    protected function neutralizeBlockquoteDeflistSeparator($chunk)
    {
        if ($chunk === '' || strpos($chunk, ': ') === false) { return $chunk; }
        $d = preg_quote($this->wiki->delim, '/');
        return preg_replace_callback(
            '/(' . $d . '(\d+)' . $d . ')\n\n(?=: )/',
            function ($m) {
                return $this->isTok($m[2], 'Blockquote', 'end')
                    ? ($m[1] . $this->addListTok('explicit_raw_nl'))
                    : $m[0];
            },
            $chunk
        );
    }
    protected function explicitSegmentStartsWithBlock($segment)
    {
        $d = preg_quote($this->wiki->delim, '/');
        if (!preg_match('/^' . $d . '(\d+)' . $d . '/', ltrim($segment, " \t\n"), $m) || !isset($this->wiki->tokens[(int)$m[1]])) {
            return false;
        }
        $tok = $this->wiki->tokens[(int)$m[1]];
        if (in_array($tok[0], Text_Wiki_Internal_TokenTraits::EXPLICIT_LIST_STANDALONE_BLOCK_RULES, true)) { return true; }
        $ty = Text_Wiki_Internal_TokenTraits::tokenType($tok);
        if (in_array($tok[0], Text_Wiki_Internal_TokenTraits::EXPLICIT_LIST_BLOCK_RULES, true)) {
            return ($ty === 'start' || $ty === 'tabStart' || $ty === '');
        }
        return ($tok[0] === $this->rule && in_array($ty, Text_Wiki_Internal_TokenTraits::LIST_START_TYPES, true));
    }
    protected function finalizeExplicitListBoundaries($source)
    {
        $delim = $this->wiki->delim;
        $d = preg_quote($delim, '/');
        $pendingScoredLeadEndKeys = array();
        foreach ($this->explicitBlocks as $sTok => $info) {
            $eTok = $info['end_tok'];
            $endKey = $info['end_key'];
            $scored = $info['scored'];
            $sPos = strpos($source, $sTok);
            if ($sPos === false || ($ePos = strpos($source, $eTok, $sPos + strlen($sTok))) === false) { continue; }
            $bodyStart = $sPos + strlen($sTok);
            $bodySpan = substr($source, $bodyStart, $ePos - $bodyStart);
            if (strpos($bodySpan, '||') !== false && strpos($bodySpan, $delim) !== false) {
                $paddedBody = preg_replace_callback(
                    '/(\n\|\|[^\n]*)\n\n(' . $d . '(\d+)' . $d . ')/',
                    function ($pm) {
                        $tk = isset($this->wiki->tokens[(int)$pm[3]]) ? $this->wiki->tokens[(int)$pm[3]] : null;
                        return ($tk !== null && in_array($tk[0], Text_Wiki_Internal_TokenTraits::EXPLICIT_LIST_BLOCK_RULES, true)
                            && Text_Wiki_Internal_TokenTraits::isEndType(Text_Wiki_Internal_TokenTraits::tokenType($tk)))
                            ? ($pm[1] . "\n\n\n" . $pm[2])
                            : $pm[0];
                    },
                    $bodySpan
                );
                if ($paddedBody !== $bodySpan) {
                    $deltaBody = strlen($paddedBody) - strlen($bodySpan);
                    $source = substr($source, 0, $bodyStart) . $paddedBody . substr($source, $ePos);
                    $ePos += $deltaBody;
                }
            }
            $afterEnd = $ePos + strlen($eTok);
            $beforeSpan = substr($source, 0, $sPos);
            $scoredLeadNoLiRoot = false;
            $leadSepLen = 0;
            $leadSingleNl = ($sPos >= 2 && $source[$sPos - 1] === "\n" && $source[$sPos - 2] !== "\n");
            if ($scored && $sPos >= 2 && preg_match('/[ \t]*\n(?:[ \t]*\n)*$/', $beforeSpan, $leadNl)) {
                $leadSepLen = strlen($leadNl[0]);
            } elseif ($scored && $sPos >= 2 && preg_match('/(?:^|\n)[^\n]*\|\|[^\n]*?([ \t]*\n(?:[ \t]*\n)*[ \t]+)$/', $beforeSpan, $leadPipeNl)) {
                $leadSepLen = strlen($leadPipeNl[1]);
            } elseif (!$scored && $leadSingleNl) {
                $leadSepLen = 1;
            }
            if ($scored && empty($info['scored_li_had_blank'])
                && preg_match('/(' . $d . '(\d+)' . $d . ')([ \t]*\n(?:[ \t]*\n)*[ \t]*)$/', $beforeSpan, $nlLead)
                && $this->isTokIn($nlLead[2], array($this->rule => array('bullet_list_end', 'number_list_end'), 'Bibliography' => 'end'))) {
                $this->spliceBoundary($source, $sPos, $ePos, $afterEnd, $sPos - strlen($nlLead[3]), strlen($nlLead[3]), '');
                $leadSepLen = 0;
            }
            if ($scored && $leadSepLen > 0 && $sPos === $leadSepLen) {
                $this->spliceBoundary($source, $sPos, $ePos, $afterEnd, 0, $sPos, '');
            }
            if ($leadSepLen > 0 && $sPos > $leadSepLen) {
                $prevEnd = $sPos - $leadSepLen;
                $ls = strrpos(substr($source, 0, $prevEnd), "\n");
                $prevLine = substr($source, ($ls === false) ? 0 : $ls + 1, $prevEnd - (($ls === false) ? 0 : $ls + 1));
                $insideCell = $this->isInsideOpenTableCell($beforeSpan, substr($source, $afterEnd));
                $prevEndTid = ($scored && substr($prevLine, -1) === $delim && preg_match('/' . $d . '(\d+)' . $d . '$/', $prevLine, $plm)) ? $plm[1] : null;
                $prevLineEndsInline = ($prevEndTid !== null && $this->isTokIn($prevEndTid, array('Size' => 'end', 'Span' => 'end', 'Anchor' => 'end', 'Footnote' => null, 'Bibcite' => null)));
                if ($prevEndTid !== null && ($this->isTok($prevEndTid, 'Size', 'start')
                    || (empty($info['scored_li_had_blank']) && $this->isTokIn($prevEndTid, array($this->rule => array('bullet_list_end', 'number_list_end')))))) {
                    $this->spliceBoundary($source, $sPos, $ePos, $afterEnd, $prevEnd, $sPos - $prevEnd, '');
                    $prevLine = '';
                }
                $prevLineEndsTableClose = $this->prevLineEndsValidTableadv($prevLine, $beforeSpan);
                $prevLineHasPipe = (strpos($prevLine, '||') !== false);
                $prevLineIsDeflist = (substr($prevLine, 0, 2) === ': ');
                if ($scored && $insideCell && !$prevLineHasPipe) {
                    $cellSameLineMatch = (preg_match('/\[\[(?:h)?cell(?:\s[^\]]*)?\]\]((?:(?!\[\[\/?(?:h)?cell\b).)+)$/i', $prevLine, $cellLeadM) === 1);
                    $cellPrevProse = $cellSameLineMatch ? $cellLeadM[1] : (preg_match('/\[\[(?:h)?cell(?:\s[^\]]*)?\]\]/i', $prevLine) === 1 ? '' : $prevLine);
                    if ($cellPrevProse !== '' && $cellPrevProse !== '--'
                        && (substr($cellPrevProse, -1) !== $delim || $prevLineEndsInline)
                        && !$prevLineEndsTableClose) {
                        $cellListHasPara = !empty($info['scored_li_had_blank']) || $this->hasTok($bodySpan, 'Paragraph');
                        $cellSep = $cellListHasPara
                            ? "\n\n"
                            : $this->addListTok('explicit_raw_nl', array('allow_strike' => true));
                        $this->spliceBoundary($source, $sPos, $ePos, $afterEnd, $prevEnd, $leadSepLen, $cellSep);
                    }
                }
                if ($prevLine !== '' && $prevLine !== '--' && ($scored || (!$prevLineHasPipe && !$prevLineIsDeflist))
                    && (substr($prevLine, -1) !== $delim || $prevLineEndsInline) && (!$insideCell || ($scored && $prevLineHasPipe))
                    && !$prevLineEndsTableClose
                    && ($scored
                        || !$this->isOnlyBlockquoteEnds(substr($source, $afterEnd), $d)
                        || preg_match('/^\n{3,}' . $d . '\d+' . $d . '/', substr($source, $afterEnd)) === 1)) {
                    if ($scored) {
                        $inContainer = ($this->openTokenDepth($beforeSpan, 'Note') > 0
                            || $this->openTokenDepth($beforeSpan, 'Collapsible') > 0);
                        if ($inContainer) {
                            if ($leadSingleNl) {
                                $this->spliceBoundary($source, $sPos, $ePos, $afterEnd, $sPos - 1, 1, "\n\n");
                            }
                        } else {
                            if (empty($info['scored_li_had_blank']) || $prevLineHasPipe) {
                                $this->wiki->tokens[$endKey][1]['no_li_root'] = true;
                                if (!$prevLineHasPipe) {
                                    $scoredLeadNoLiRoot = true;
                                }
                            }
                            if ($prevLineHasPipe) {
                                $info['scored_pipe_lead'] = true;
                            }
                            $inFootnote = ($this->openTokenDepth($beforeSpan, 'Footnoteitem') > 0);
                            if (($prevLineHasPipe || $inFootnote) && empty($info['scored_li_had_blank'])) {
                                $this->spliceBoundary($source, $sPos, $ePos, $afterEnd, $prevEnd, $leadSepLen, '');
                            } else {
                                if (!empty($info['scored_li_had_blank']) && !$prevLineHasPipe
                                    && $this->openTokenDepth($beforeSpan, 'Span') > 0
                                    && $this->openTokenDepth(substr($source, 0, $afterEnd), 'Span') > 0) {
                                    $sepTok = "\n\n";
                                } else {
                                    $rawNlOpts = (!empty($info['scored_li_had_blank']) && !$prevLineHasPipe)
                                        ? array('scored_list_lead' => true)
                                        : (!$prevLineHasPipe ? array('allow_strike' => true) : array());
                                    $sepTok = $this->addListTok('explicit_raw_nl', $rawNlOpts);
                                }
                                $this->spliceBoundary($source, $sPos, $ePos, $afterEnd, $prevEnd, $leadSepLen, $sepTok);
                            }
                        }
                    } else {
                        $hasQuote = $this->hasTok(substr($source, $sPos, $ePos - $sPos), 'Blockquote', 'start');
                        $restAfter = substr($source, $afterEnd);
                        $wsOnlyAtBof = (trim(substr($source, 0, $prevEnd)) === '');
                        $wsBofFollowedByTable = ($wsOnlyAtBof
                            && preg_match('/\[\[table(?:\s[^\]]*)?\]\]/i', $restAfter) === 1
                            && stripos($restAfter, '[[/table]]') !== false);
                        $hasPriorLineOrList = ($ls !== false && trim(substr($source, 0, $ls)) !== '')
                            || $this->hasTok($prevLine, $this->rule, 'explicit_list_end');
                        $listHasBlankSep = Text_Wiki_Internal_TokenStream::anyToken(
                            $bodySpan, $this->wiki->tokens,
                            function ($tk) {
                                return $tk[0] === 'Paragraph'
                                    || ($tk[0] === $this->rule
                                        && Text_Wiki_Internal_TokenTraits::tokenType($tk) === 'explicit_empty'
                                        && !empty($tk[1]['blank_sep']));
                            },
                            $delim
                        );
                        $bareAtBoundary = ($wsOnlyAtBof && !$wsBofFollowedByTable)
                            || ($hasPriorLineOrList
                                && !$listHasBlankSep
                                && ((preg_match('/^\n*$/', $restAfter) === 1)
                                    || (preg_match('/^\n{1,2}(' . $d . '(\d+)' . $d . ')/', $restAfter, $hmLead)
                                        && isset($this->wiki->tokens[(int)$hmLead[2]])
                                        && in_array($this->wiki->tokens[(int)$hmLead[2]][0], array('Heading', 'Horiz'), true))));
                        $brOpts = array('inline_list_lead' => true);
                        if ($hasQuote) {
                            $brOpts['quote_list_lead'] = true;
                        }
                        if ($bareAtBoundary) {
                            $brOpts['bare_list_lead'] = true;
                        }
                        $brTok = $wsBofFollowedByTable
                            ? $this->wiki->addToken('Newline', array())
                            : $this->addListTok('explicit_br_no_nl', $brOpts);
                        $sep = ($bareAtBoundary || $this->openTokenDepth($beforeSpan, 'Anchor') > 0 || $this->openTokenDepth($beforeSpan, 'Footnoteitem') > 0) ? '' : "\n\n";
                        $replaceFrom = $wsOnlyAtBof ? (($ls === false) ? 0 : ($ls + 1)) : ($sPos - 1);
                        $this->spliceBoundary($source, $sPos, $ePos, $afterEnd, $replaceFrom, $sPos - $replaceFrom, $brTok . $sep);
                    }
                }
            }

            $rest = substr($source, $afterEnd);
            if ($sPos >= 2 && $source[$sPos - 1] === "\n"
                && preg_match('/(' . $d . '(\d+)' . $d . ')\n*(' . $d . '(\d+)' . $d . ')$/', substr($source, 0, $sPos - 1), $abm)
                && preg_match('/^\n(' . $d . '(\d+)' . $d . ')\n*(' . $d . '(\d+)' . $d . ')/', $rest, $aam)
                && $this->isTok($abm[2], 'Blockquote', 'start') && $this->isTok($abm[4], 'Anchor', 'start')
                && $this->isTok($aam[2], 'Anchor', 'end') && $this->isTok($aam[4], 'Blockquote', 'end')) {
                $this->wiki->tokens[$endKey][1]['trail'] = "\n";
                $anchorAt = strrpos(substr($source, 0, $sPos - 1), $abm[3]);
                if ($anchorAt === false) { $anchorAt = ($sPos - 1) - strlen($abm[3]); }
                $source = substr($source, 0, $anchorAt)
                    . $this->wiki->addToken('Paragraph', array('type' => 'start'))
                    . $abm[3] . "\n" . substr($source, $sPos, $afterEnd - $sPos) . $aam[1]
                    . $this->wiki->addToken('Paragraph', array('type' => 'end'))
                    . substr($source, $afterEnd + 1 + strlen($aam[1]));
                continue;
            }
            if ($this->openTokenDepth(substr($source, 0, $sPos), 'Anchor') > 0
                && $this->openTokenDepth(substr($source, 0, $sPos), 'Blockquote') === 0
                && preg_match('/^(' . $d . '(\d+)' . $d . ')(?:' . $d . '(\d+)' . $d . ')?(?=\n\n|\z)/', $rest, $anNl) === 1
                && isset($this->wiki->tokens[(int)$anNl[2]])
                && $this->wiki->tokens[(int)$anNl[2]][0] === 'Newline'
                && (empty($anNl[3]) || $this->isTok($anNl[3], 'Anchor', 'end'))) {
                $dropLen = strlen($anNl[0]);
                $preA = substr($source, 0, $sPos);
                if (preg_match('/(' . $d . '(\d+)' . $d . ')(\n)?\z/', $preA, $preAm) === 1
                    && $this->isTok($preAm[2], 'Anchor', 'start')) {
                    if ($scored && !empty($preAm[3])) {
                        $preA = substr($preA, 0, strlen($preA) - 1);
                    }
                    if (!empty($this->wiki->vars['scored_anchors']) && is_array($this->wiki->vars['scored_anchors'])) {
                        foreach ($this->wiki->vars['scored_anchors'] as $saEnd => $saStart) {
                            if ($saStart === $preAm[1]) {
                                unset($this->wiki->vars['scored_anchors'][$saEnd]);
                                break;
                            }
                        }
                    }
                }
                if (substr($rest, $dropLen, 2) === "\n\n") {
                    $this->wiki->tokens[$endKey][1]['trail'] = "\n";
                }
                $source = $preA . substr($source, $sPos, $afterEnd - $sPos) . substr($rest, $dropLen);
                continue;
            }
            if (preg_match('/^' . ($scored ? '\n*' : '\n+') . '(' . $d . '(\d+)' . $d . ')(' . $d . '(\d+)' . $d . ')/', $rest, $dm)
                && $this->isTok($dm[2], 'Newline', '') && isset($this->wiki->tokens[(int)$dm[4]])
                && in_array($this->wiki->tokens[(int)$dm[4]][0], Text_Wiki_Internal_TokenTraits::EXPLICIT_LIST_BLOCK_RULES, true)
                && Text_Wiki_Internal_TokenTraits::isStartType(Text_Wiki_Internal_TokenTraits::tokenType($this->wiki->tokens[(int)$dm[4]]))) {
                $source = substr($source, 0, $afterEnd) . "\n\n" . substr($rest, strlen($dm[0]) - strlen($dm[3]));
                continue;
            }
            if ($scored && preg_match('/^([ \t]*\n(?:[ \t]*\n)*[ \t]*)(' . $d . '(\d+)' . $d . ')/', $rest, $nlNext)
                && $this->isTokIn($nlNext[3], array($this->rule => array('bullet_list_start', 'number_list_start'), 'Bibliography' => 'start'))) {
                $source = substr($source, 0, $afterEnd) . substr($rest, strlen($nlNext[1]));
                continue;
            }
            if (preg_match('/^(\n+)(' . $d . '\d+' . $d . ')/', $rest, $rm) && isset($this->explicitBlocks[$rm[2]])) {
                $nextIsScored = !empty($this->explicitBlocks[$rm[2]]['scored']);
                if ($scored && $nextIsScored) {
                    if ($scoredLeadNoLiRoot) {
                        $pendingScoredLeadEndKeys[] = $endKey;
                    }
                } else {
                    $pendingScoredLeadEndKeys = array();
                }
                if (strlen($rm[1]) === 1) {
                    $source = substr($source, 0, $afterEnd) . substr($rest, 1);
                } elseif (!$scored) {
                    $this->wiki->tokens[$endKey][1]['trail'] = "\n";
                    $source = substr($source, 0, $afterEnd) . $this->addListTok('explicit_br_no_nl')
                        . $this->addListTok('explicit_raw_nl', array('allow_strike' => true)) . substr($rest, strlen($rm[1]));
                } else {
                    $this->wiki->tokens[$endKey][1]['trail'] = "\n";
                    $source = substr($source, 0, $afterEnd) . substr($rest, strlen($rm[1]));
                }
                continue;
            }
            $chainEndKeys = $scored ? $pendingScoredLeadEndKeys : array();
            $pendingScoredLeadEndKeys = array();
            if (preg_match('/^\n*$/', $rest)) {
                $inlinePrev = false;
                $midLineProseLead = false;
                if ($sPos > 0 && $source[$sPos - 1] !== "\n") {
                    $lsPrev = strrpos(substr($source, 0, $sPos), "\n");
                    $lineLead = substr($source, ($lsPrev === false) ? 0 : $lsPrev + 1, $sPos - (($lsPrev === false) ? 0 : $lsPrev + 1));
                    $hasSpaceBefore = ($source[$sPos - 1] === ' ' || $source[$sPos - 1] === "\t");
                    $isInlineMarkupLead = (!$scored && !$hasSpaceBefore && preg_match('/^(?:\*\*|\/\/|__|--|##|\{\{|\^\^|,,)/', ltrim($lineLead)) === 1);
                    if (trim($lineLead) !== '' && (($hasSpaceBefore && ($scored || (isset($info['list_type']) && $info['list_type'] === 'ol')))
                        || $isInlineMarkupLead)) {
                        $midLineProseLead = true;
                    } elseif ($hasSpaceBefore && trim($lineLead) !== '' && preg_match('/\n[ \t]*\n/', substr($source, $sPos + strlen($sTok), $ePos - $sPos - strlen($sTok))) !== 1) {
                        $inlinePrev = true;
                    }
                }
                if ($sPos > 0 && $source[$sPos - 1] === $delim
                    && preg_match('/' . $d . '(\d+)' . $d . '$/', substr($source, 0, $sPos), $pmPrev)
                    && ($this->isTok($pmPrev[1], $this->rule, 'bullet_item_start') || $this->isTok($pmPrev[1], $this->rule, 'number_item_start'))) {
                    $inlinePrev = true;
                }
                if (!empty($info['pipe_row_literal_tail']) || $midLineProseLead) {
                    $this->wiki->tokens[$endKey][1]['no_li_root'] = true;
                }
                if ($scored && !empty($info['scored_pipe_lead'])) {
                    $source = substr($source, 0, $afterEnd);
                } elseif (!$scored && !$inlinePrev && empty($this->wiki->vars['empty_footnoteblock_at_eof'])) {
                    $source = substr($source, 0, $afterEnd) . $this->wiki->addToken('Newline', array()) . $rest;
                }
                continue;
            }
            if (!$scored && ($this->isOnlyBlockquoteEnds($rest, $d)
                || (preg_match('/^\n{1,2}(' . $d . '(\d+)' . $d . ')/', $rest, $hm)
                    && $this->isTokIn($hm[2], array('Heading' => null, 'Horiz' => null, 'Blockquote' => 'start', 'Footnoteblock' => 'start', 'Collapsible' => 'start', 'Bibliography' => 'start', 'Footnoteitem' => 'end'))))) {
                $source = substr($source, 0, $afterEnd) . $this->wiki->addToken('Newline', array()) . $rest;
                continue;
            }
            $singleNlNextTok = (substr($rest, 0, 1) === "\n" && isset($rest[1]) && $rest[1] === $delim)
                ? Text_Wiki_Internal_TokenStream::leadingPlaceholderId(substr($rest, 1), $delim) : null;
            $singleNlInlineTok = ($singleNlNextTok !== null && isset($this->wiki->tokens[(int)$singleNlNextTok]));
            if (substr($rest, 0, 1) === "\n" && substr($rest, 0, 2) !== "\n\n"
                && isset($rest[1]) && ($rest[1] !== $delim || $singleNlInlineTok)
                && (!empty($info['scored_pipe_lead']) || !$this->isMatchedTableadvCloser(substr($rest, 1), ($scored || (!empty($info['ak_none']) && preg_match('/^\[\[\/div\]\]/i', substr($rest, 1)) === 1)) ? substr($source, 0, $afterEnd) : $beforeSpan))) {
                if (!$scored) {
                    $this->wiki->tokens[$endKey][1]['trail'] = "\n";
                } elseif ($scoredLeadNoLiRoot || !empty($chainEndKeys)) {
                    $this->clearNoLiRoot($endKey, $chainEndKeys, $scoredLeadNoLiRoot);
                }
                $tail = substr($rest, 1);
                if (preg_match('/^[^\n]+\n(?=\n)/', $tail, $pm)
                    && !$this->hasTok($pm[0], $this->rule, 'explicit_list_end')) {
                    $ins = strlen($pm[0]) - 1;
                    $tail = substr($tail, 0, $ins) . $this->addListTok('explicit_raw_nl') . substr($tail, $ins);
                }
                $bqSep = !empty($info['bq_closed_in_li']) ? "\n\n" : '';
                $source = substr($source, 0, $afterEnd) . $bqSep . $tail;
                continue;
            }
            if (preg_match('/^\n{2,}/', $rest, $nm)) {
                $nlLen = strlen($nm[0]);
                $afterNl = substr($rest, $nlLen);
                if (!$scored && preg_match('/^' . $d . '(\d+)' . $d . '/', $afterNl, $tvm)
                    && $this->isTok($tvm[1], 'Tabview', 'start')) {
                    $source = substr($source, 0, $afterEnd) . $this->wiki->addToken('Newline', array()) . $rest;
                    continue;
                }
                if (preg_match('/^(' . $d . '(\d+)' . $d . ')/', $afterNl, $szm)
                    && $this->isTok($szm[2], 'Size', 'start')) {
                    $this->wiki->tokens[$endKey][1]['trail'] = "\n";
                    if (preg_match('/^(' . $d . '\d+' . $d . ')(\n{2,})/', $afterNl, $szNl)) {
                        $szBreaks = '';
                        $szCount = min(strlen($szNl[2]), 2);
                        for ($bi = 0; $bi < $szCount; $bi++) {
                            $szBreaks .= $this->wiki->addToken('Newline', array(), false, "\n");
                        }
                        $afterNl = $szNl[1] . $szBreaks . substr($afterNl, strlen($szNl[1]));
                    }
                    if (!$scored) {
                        $source = substr($source, 0, $afterEnd) . $this->addListTok('explicit_br_no_nl')
                            . $this->addListTok('explicit_raw_nl') . $afterNl;
                    } else {
                        $source = substr($source, 0, $afterEnd) . $afterNl;
                    }
                    continue;
                }
                $blankNlNextTok = (isset($rest[$nlLen]) && $rest[$nlLen] === $delim)
                    ? Text_Wiki_Internal_TokenStream::leadingPlaceholderId($afterNl, $delim) : null;
                $blankNlInlineTok = ($blankNlNextTok !== null && $this->isTokIn($blankNlNextTok, array('Raw' => null, 'Rawold' => null, 'Freelink' => null, 'Span' => 'start', 'Anchor' => 'start')));
                if (isset($rest[$nlLen]) && ($rest[$nlLen] !== $delim || $blankNlInlineTok)
                    && substr($rest, $nlLen, 3) !== '[[/' && substr($rest, $nlLen, 2) !== '= '
                    && !(preg_match('/^\[\[table(?:"[^"]*""|"[^"]*"|[^\]])*\]\]/i', substr($rest, $nlLen)) === 1
                        && stripos($rest, '[[/table]]', $nlLen) !== false)
                    && !(!$scored && preg_match('/^\[\[(?:f[<>]|[=<>])image(?:\s|\])/i', substr($rest, $nlLen)) === 1)) {
                    if ($nlLen >= 3) {
                        $this->wiki->tokens[$endKey][1]['trail'] = "\n";
                        $source = substr($source, 0, $afterEnd) . "\n\n" . substr($rest, $nlLen);
                    } elseif ($scored && (substr($rest, $nlLen, 2) === '||' || substr($rest, $nlLen, 2) === ': ')) {
                        if (empty($info['scored_pipe_lead'])) {
                            $this->wiki->tokens[$endKey][1]['trail'] = "\n";
                        }
                        $source = substr($source, 0, $afterEnd) . substr($rest, $nlLen);
                    } elseif (substr($rest, $nlLen, 2) === ': ' || substr($rest, $nlLen, 2) === '||') {
                        $source = substr($source, 0, $afterEnd) . "\n" . substr($rest, $nlLen);
                    } elseif (!$scored) {
                        $this->wiki->tokens[$endKey][1]['trail'] = "\n";
                        if (!empty($info['bq_closed_in_li'])) {
                            $source = substr($source, 0, $afterEnd) . "\n\n"
                                . $this->wiki->addToken('Newline', array()) . substr($rest, $nlLen);
                        } else {
                            $source = substr($source, 0, $afterEnd) . $this->addListTok('explicit_br_no_nl')
                                . $this->addListTok('explicit_raw_nl', array('allow_strike' => true)) . substr($rest, $nlLen);
                        }
                    } else {
                        $this->wiki->tokens[$endKey][1]['trail'] = "\n";
                        $this->clearNoLiRoot($endKey, $chainEndKeys, $scoredLeadNoLiRoot);
                        $bqSep = !empty($info['bq_closed_in_li']) ? "\n\n" : '';
                        $source = substr($source, 0, $afterEnd) . $bqSep . substr($rest, $nlLen);
                    }
                }
            } elseif ($scored && ($scoredLeadNoLiRoot || !empty($chainEndKeys)) && preg_match('/^[ \t]+\n(?:[ \t]*\n)*[^\n]/', $rest)) {
                $this->clearNoLiRoot($endKey, $chainEndKeys, $scoredLeadNoLiRoot);
            }
        }
        return $source;
    }
    protected function neutralizeScoredLoosePipes($chunk)
    {
        if (strpos($chunk, "\n||") === false) {
            return $chunk;
        }
        return preg_replace_callback('/(?:\n\|\|[^\n]*)+\z/', function ($m) {
            return preg_replace_callback('/\n(?=\|\|)/', function () {
                return $this->wiki->addToken('Newline', array());
            }, $m[0]);
        }, $chunk);
    }
    protected function prevLineEndsValidTableadv($prevLine, $beforeSpan)
    {
        if (preg_match('/\[\[\/table\]\]\s*$/i', $prevLine) !== 1) {
            return false;
        }
        if (!preg_match_all('/\[\[table(?:\s[^\]]*)?\]\]/i', $beforeSpan, $tm, PREG_OFFSET_CAPTURE)) {
            return false;
        }
        $lastOpen = end($tm[0]);
        $tblSlice = substr($beforeSpan, $lastOpen[1]);
        $rowOpens = preg_match_all('/\[\[row(?:\s[^\]]*)?\]\]/i', $tblSlice, $_r1);
        $rowCloses = preg_match_all('/\[\[\/row\]\]/i', $tblSlice, $_r2);
        $cellOpens = preg_match_all('/\[\[(?:h)?cell(?:\s[^\]]*)?\]\]/i', $tblSlice, $_c1);
        $cellCloses = preg_match_all('/\[\[\/(?:h)?cell\]\]/i', $tblSlice, $_c2);
        return ($rowOpens >= 1 && $rowOpens === $rowCloses && $cellOpens >= 1 && $cellOpens === $cellCloses);
    }
    protected function isMatchedTableadvCloser($text, $beforeSpan)
    {
        if (!preg_match('/^\[\[\/(h?cell|row|table|div|collapsible|tab|tabview)\]\]/i', $text, $m)) {
            return false;
        }
        $tag = strtolower($m[1]);
        $tokMap = array('div' => 'Div', 'collapsible' => 'Collapsible', 'tab' => 'Tabview', 'tabview' => 'Tabview');
        if (isset($tokMap[$tag])) { return $this->openTokenDepth($beforeSpan, $tokMap[$tag]) > 0; }
        if ($tag === 'cell' || $tag === 'hcell') { return $this->isInsideOpenTableCell($beforeSpan, $text); }
        return preg_match_all('/\[\[' . $tag . '(?:\s[^\]]*)?\]\]/i', $beforeSpan, $_m1) > preg_match_all('/\[\[\/' . $tag . '\]\]/i', $beforeSpan, $_m2);
    }
    protected function hasStrayBlockCloser($chunk, $delim)
    {
        if (strpos($chunk, $delim) === false) {
            return false;
        }
        $depths = array();
        foreach (Text_Wiki_Internal_TokenStream::findAllIds($chunk, $delim) as $tid) {
            $tk = isset($this->wiki->tokens[$tid]) ? $this->wiki->tokens[$tid] : null;
            if ($tk === null || !in_array($tk[0], Text_Wiki_Internal_TokenTraits::EXPLICIT_LIST_BLOCK_RULES, true)) {
                continue;
            }
            $rule = $tk[0];
            $ty = Text_Wiki_Internal_TokenTraits::tokenType($tk);
            if (Text_Wiki_Internal_TokenTraits::isStartType($ty) || $ty === 'tabStart') {
                $depths[$rule] = isset($depths[$rule]) ? $depths[$rule] + 1 : 1;
            } elseif (Text_Wiki_Internal_TokenTraits::isEndType($ty) || $ty === 'tabEnd') {
                if (empty($depths[$rule])) {
                    return true;
                }
                $depths[$rule]--;
            }
        }
        return false;
    }
    protected function hasTok($str, $rule, $type = null, $flag = null)
    {
        if ($str === '' || strpos($str, $this->wiki->delim) === false) { return false; }
        return Text_Wiki_Internal_TokenStream::anyToken(
            $str, $this->wiki->tokens,
            function ($tk) use ($rule, $type, $flag) {
                if ($tk[0] !== $rule) { return false; }
                if ($type !== null && Text_Wiki_Internal_TokenTraits::tokenType($tk) !== $type) { return false; }
                if ($flag !== null && empty($tk[1][$flag])) { return false; }
                return true;
            },
            $this->wiki->delim
        );
    }
    protected function spliceBoundary(&$source, &$sPos, &$ePos, &$afterEnd, $from, $replaceLen, $rep)
    {
        $source = substr($source, 0, $from) . $rep . substr($source, $from + $replaceLen);
        $delta = strlen($rep) - $replaceLen;
        $sPos += $delta; $ePos += $delta; $afterEnd += $delta;
    }
    protected function trimEnclosingInlineBoundary(&$out, $startOut, $source, &$pos, $rule, $adjustLead, $scored)
    {
        $d = preg_quote($this->wiki->delim, '/');
        if (preg_match('/^\n(' . $d . '(\d+)' . $d . ')/', substr($source, $pos), $cm) !== 1 || !$this->isTok($cm[2], $rule, 'end')) {
            return;
        }
        if ($adjustLead) {
            $preLead = substr($out, 0, $startOut);
            if (preg_match('/(' . $d . '(\d+)' . $d . ')\n\z/', $preLead, $om) === 1 && $this->isTok($om[2], $rule, 'start')) {
                $rep = $scored ? $om[1] : ($om[1] . $this->wiki->addToken('Newline', array()) . "\n\n");
                $out = substr($preLead, 0, strlen($preLead) - strlen($om[0])) . $rep . substr($out, $startOut);
            }
        }
        $pos++;
    }
    protected function clearNoLiRoot($endKey, array $chainEndKeys, $clearEndKey = true)
    {
        if ($clearEndKey) { unset($this->wiki->tokens[$endKey][1]['no_li_root']); }
        foreach ($chainEndKeys as $pk) { unset($this->wiki->tokens[$pk][1]['no_li_root']); }
    }
    protected function nextMatchIsCloserOrLi(array $matches, $nextIdx, $depth, $allowUlOlOpen = false)
    {
        if (!isset($matches[$nextIdx])) { return false; }
        $nm = $matches[$nextIdx];
        if (isset($nm[4][0]) && $nm[4][0] !== '') {
            $ct = strtolower($nm[4][0]);
            return ($ct === 'ul' || $ct === 'ol');
        }
        $nt = strtolower($nm[1][0]);
        $nScored = (isset($nm[2][0]) && $nm[2][0] === '_');
        if ($allowUlOlOpen && ($nt === 'ul' || $nt === 'ol')) { return true; }
        return ($nt === 'li' && !$nScored && $this->countLiClosersInScope($matches, $nextIdx + 1, $depth) >= 1);
    }
    protected function addListTok($type, array $extra = array()) { $extra['type'] = $type; return $this->wiki->addToken($this->rule, $extra); }
    protected function isTokIn($id, array $ruleTypes)
    {
        $tk = isset($this->wiki->tokens[(int)$id]) ? $this->wiki->tokens[(int)$id] : null;
        if ($tk === null) { return false; }
        if (!array_key_exists($tk[0], $ruleTypes)) { return false; }
        $expected = $ruleTypes[$tk[0]];
        return $expected === null || in_array(Text_Wiki_Internal_TokenTraits::tokenType($tk), (array)$expected, true);
    }
    protected function scanUnmatchedCloses($text)
    {
        $res = array();
        if ($text === '' || strpos($text, $this->wiki->delim) === false) { return $res; }
        $depths = array();
        foreach (Text_Wiki_Internal_TokenStream::findAllIds($text, $this->wiki->delim) as $tid) {
            $tok = isset($this->wiki->tokens[$tid]) ? $this->wiki->tokens[$tid] : null;
            if ($tok === null) { continue; }
            $r = $tok[0];
            $ty = Text_Wiki_Internal_TokenTraits::tokenType($tok);
            if ($ty === 'start') {
                $depths[$r] = isset($depths[$r]) ? $depths[$r] + 1 : 1;
            } elseif ($ty === 'end') {
                if (empty($depths[$r])) { $res[$r] = true; }
                else { $depths[$r]--; }
            }
        }
        return $res;
    }
    protected function isTok($id, $rule, $type)
    {
        $tk = isset($this->wiki->tokens[(int)$id]) ? $this->wiki->tokens[(int)$id] : null;
        return ($tk !== null && $tk[0] === $rule && Text_Wiki_Internal_TokenTraits::tokenType($tk) === $type);
    }
    protected function isOnlyBlockquoteEnds($rest, $d)
    {
        if (!preg_match('/^\n*' . $d . '(\d+)' . $d . '/', $rest, $bqm)) { return false; }
        return $this->isTok($bqm[1], 'Blockquote', 'end');
    }
    protected function scanOpenContext($prefix)
    {
        $depths = array('Span' => 0, 'Size' => 0, 'Div' => 0, 'Divalign' => 0, 'Note' => 0, 'Collapsible' => 0, 'Tabview' => 0, 'Footnoteitem' => 0);
        $divStack = array();
        if ($prefix !== '' && strpos($prefix, $this->wiki->delim) !== false) {
            foreach (Text_Wiki_Internal_TokenStream::findAllIds($prefix, $this->wiki->delim) as $tid) {
                $tok = isset($this->wiki->tokens[$tid]) ? $this->wiki->tokens[$tid] : null;
                if ($tok === null || !isset($depths[$tok[0]])) { continue; }
                $r = $tok[0];
                $ty = Text_Wiki_Internal_TokenTraits::tokenType($tok);
                $st = ($r === 'Tabview') ? 'tabStart' : 'start';
                $et = ($r === 'Tabview') ? 'tabEnd' : 'end';
                if ($ty === $st) {
                    $depths[$r]++;
                } elseif ($ty === $et && $depths[$r] > 0) {
                    $depths[$r]--;
                }
                if ($r === 'Div') {
                    if ($ty === 'start' || $ty === 'start_vanished') {
                        $divStack[] = !empty($tok[1]['scored']);
                    } elseif ($ty === 'end' && !empty($divStack)) {
                        array_pop($divStack);
                    }
                }
            }
        }
        return array(
            'in_span' => ($depths['Span'] > 0 || $depths['Size'] > 0),
            'in_div' => ($depths['Div'] > 0),
            'in_divalign' => ($depths['Divalign'] > 0),
            'in_scored_div' => (!empty($divStack) && end($divStack) === true),
            'in_container' => ($depths['Note'] > 0 || $depths['Collapsible'] > 0 || $depths['Tabview'] > 0),
            'in_footnote' => ($depths['Footnoteitem'] > 0),
        );
    }
    protected function wrapSegmentsInParagraphs(array $segs, $from, $to)
    {
        $out = '';
        for ($i = 0; $i < $from; $i++) { $out .= $segs[$i]; }
        for ($i = $from; $i < $to; $i++) {
            $out .= $this->wiki->addToken('Paragraph', array('type' => 'start'))
                . $segs[$i]
                . $this->wiki->addToken('Paragraph', array('type' => 'end'));
        }
        for ($i = $to; $i < count($segs); $i++) { $out .= $segs[$i]; }
        return $out;
    }
    protected function matchCrossedCloser(array $opener, $source, $pos)
    {
        $map = array(
            'crossed_div_close' => '/^\n(\[\[\/div\]\])/i',
            'crossed_note_close' => '/^\n(\[\[\/note\]\])/i',
            'crossed_collapsible_close' => '/^\n(\[\[\/collapsible\]\])/i',
            'crossed_divalign_close' => '/^\n(\[\[\/(?:==|=|<|>)\]\])/i',
        );
        $tail = substr($source, $pos);
        foreach ($map as $key => $pat) {
            if (!empty($opener[$key]) && preg_match($pat, $tail, $m) === 1) {
                return $m;
            }
        }
        return null;
    }
    protected function openTokenDepth($prefix, $ruleName, $startType = 'start', $endType = 'end')
    {
        if ($prefix === '' || strpos($prefix, $this->wiki->delim) === false) { return 0; }
        $depth = 0;
        foreach (Text_Wiki_Internal_TokenStream::findAllIds($prefix, $this->wiki->delim) as $tid) {
            $tok = isset($this->wiki->tokens[$tid]) ? $this->wiki->tokens[$tid] : null;
            if ($tok !== null && $tok[0] === $ruleName) {
                $ty = Text_Wiki_Internal_TokenTraits::tokenType($tok);
                $depth = ($ty === $startType) ? $depth + 1 : (($ty === $endType && $depth > 0) ? $depth - 1 : $depth);
            }
        }
        return $depth;
    }
    protected function hasUnmatchedCloseToken($text, $ruleName)
    {
        if ($text === '' || strpos($text, $this->wiki->delim) === false) { return false; }
        $depth = 0;
        foreach (Text_Wiki_Internal_TokenStream::findAllIds($text, $this->wiki->delim) as $tid) {
            $tok = isset($this->wiki->tokens[$tid]) ? $this->wiki->tokens[$tid] : null;
            if ($tok !== null && $tok[0] === $ruleName) {
                $ty = Text_Wiki_Internal_TokenTraits::tokenType($tok);
                if ($ty === 'start') {
                    $depth++;
                } elseif ($ty === 'end') {
                    if ($depth === 0) { return true; }
                    $depth--;
                }
            }
        }
        return false;
    }
    protected function inScoredSpan($prefix)
    {
        if ($prefix === '' || strpos($prefix, $this->wiki->delim) === false) { return false; }
        $spanStack = array();
        foreach (Text_Wiki_Internal_TokenStream::findAllIds($prefix, $this->wiki->delim) as $tid) {
            $tok = isset($this->wiki->tokens[$tid]) ? $this->wiki->tokens[$tid] : null;
            if ($tok !== null && $tok[0] === 'Span') {
                $ty = Text_Wiki_Internal_TokenTraits::tokenType($tok);
                if ($ty === 'start') {
                    $spanStack[] = !empty($tok[1]['scored']);
                } elseif ($ty === 'end' && count($spanStack) > 0) {
                    array_pop($spanStack);
                }
            }
        }
        return count($spanStack) > 0 && end($spanStack) === true;
    }
    protected function buildListAttrs($attrStr)
    {
        return (trim($attrStr) === '') ? array() : Text_Wiki_Internal_WikidotAttrNormalizer::parseStandardAttrs(
            $this->parseRule->getAttrs($attrStr),
            array('keep_empty_data' => true, 'delim' => $this->wiki->delim, 'normalize_id_controls' => true, 'strip_esc_and_del' => true, 'check_u_prefix_after_normalize' => true)
        );
    }
}

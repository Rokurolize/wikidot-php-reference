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
        // REFCORR278 (#782): match Wikidot's opener whitespace grammar where 2+ spaces,
        // tab, or space+newline with no attrs (e.g. [[ul  ]], [[ol  ]], [[ul_  ]], [[ul\t]])
        // are valid openers while a single trailing space ([[ul ]], [[ul_ ]]) stays literal.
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
                    // REFCORR123 (#176.3): unclosed uppercase [[UL]]/[[OL]] with no
                    // closer stays literal on live Wikidot, same as lowercase.
                    // REFCORR177 (#393): also leave a nested lowercase opener literal when
                    // all remaining closers are already needed by enclosing open lists on
                    // $stack, so its trailing newline is preserved and outer [[li]] is intact.
                    // REFCORR234 (#608): count unabsorbed enclosing frames on $stack (including
                    // non-lowercase [[Ul]]/[[OL]] openers) so unclosed nested lowercase openers
                    // stay literal with their newlines intact instead of being pushed and later demoted.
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
                    // Stage-1 uppercase quirk: raw-case [[UL]]/[[OL]] enters <ul> unclosed.
                    $emitType = $isUpper ? 'ul' : $tag;
                    // REFCORR226 (#573) + REFCORR229 (#590, #592): uppercase scored [[UL_]]/[[OL_]]
                    // following a native markdown list (* / #), Bibliography:end, or pipe row (||)
                    // absorbs the trailing separator newlines so inline formatting crosses cleanly.
                    if ($isUpper && $scored) {
                        $ulSepLen = 0;
                        if (preg_match('/(' . $d . '(\d+)' . $d . ')([ \t]*\n(?:[ \t]*\n)*[ \t]*)$/', $out . $chunk, $ulLead)
                            && ($this->isTok($ulLead[2], $this->rule, 'bullet_list_end')
                                || $this->isTok($ulLead[2], $this->rule, 'number_list_end')
                                || $this->isTok($ulLead[2], 'Bibliography', 'end'))) {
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
                    $stack[] = array(
                        'tag' => $tag, 'emit_type' => $emitType, 'is_upper' => $isUpper,
                        'raw' => $m[0][0], 'src' => $mStart,
                        'scored' => $scored, 'attrs' => $isUpper ? array() : $this->buildListAttrs($attrStr), // REFCORR234 (#607): live drops attrs on non-lowercase [[Ul]]/[[UL]]/[[Ol]]/[[OL]]
                        'start_tok' => null, 'start_out' => strlen($out),
                        'in_li' => false, 'has_li' => false, 'li_depth' => 0,
                        'li_body_start' => 0, 'li_has_nested_li' => false, 'li_leading_nl' => false,
                        'had_nl_after_open' => ($pos < $srcLen && $source[$pos] === "\n"),
                        'in_span' => ($this->openTokenDepth($out, 'Span') > 0 || $this->openTokenDepth($out, 'Size') > 0),
                        'in_div' => ($this->openTokenDepth($out, 'Div') > 0),
                        'in_divalign' => ($this->openTokenDepth($out, 'Divalign') > 0),
                        'in_scored_div' => $this->inScoredDiv($out),
                        'in_table_cell' => $this->isInsideOpenTableCell($out, substr($source, $pos)),
                        'in_container' => ($this->openTokenDepth($out, 'Note') > 0 || $this->openTokenDepth($out, 'Collapsible') > 0 || $this->openTabviewDepth($out) > 0 || $this->isInsideOpenTableCell($out, substr($source, $pos))),
                        'in_footnote' => ($this->openTokenDepth($out, 'Footnoteitem') > 0),
                        'pipe_lead' => ($scored && preg_match('/(?:^|\n)[^\n]*\|\|[^\n]*?[ \t]*\n(?:[ \t]*\n)*[ \t]*$/', $out) === 1),
                    );
                    // REFCORR161 (#322): scored [[ul_]]/[[ol_]] strips trailing horizontal
                    // whitespace before newline(s); unscored [[ul]]/[[ol]] keeps it as <br />.
                    if ($scored && $pos < $srcLen && preg_match('/^[ \t]*\n(?:[ \t]*\n)*/', substr($source, $pos), $slm)) {
                        $pos += strlen($slm[0]);
                    } else {
                        while ($pos < $srcLen && $source[$pos] === "\n") { $pos++; }
                    }
                } else {
                    $depth = count($stack);
                    // REFCORR123 (#177.4): scored [[li_]] is not recognized on live Wikidot.
                    if ($depth <= 0 || $scored) {
                        if ($depth > 0 && !empty($stack[$depth - 1]['scored']) && empty($stack[$depth - 1]['in_li'])) {
                            $chunk = $this->neutralizeScoredLoosePipes($chunk);
                        }
                        $out .= $chunk . $m[0][0];
                        continue;
                    }
                    $top = $stack[$depth - 1];
                    // REFCORR123 (#177.1, #177.2): check in_li BEFORE stripping trailing \n
                    // from $chunk, and track nested [[li]] depth when matching [[/li]] exists.
                    // REFCORR250 (#669): also keep [[li]] literal while inside a flattened
                    // outer [[li]] tail (flatten_tail) awaiting the outer [[/li]].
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
                    // REFCORR123 (#177.3, #178.6) + REFCORR179 (#398): unclosed [[li]] with
                    // no available [[/li]] before the enclosing list closes (or when all
                    // remaining [[/li]] closers in the outer open [[li]]'s scope are already
                    // needed by enclosing open [[li]] frames) stays literal on live Wikidot.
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
                        // REFCORR272 (#757): when a nested list has an unclosed inner [[li]]
                        // while an outer [[li]] is open and enough [[/li]] closers remain in
                        // the outer list scope, increment the outer [[li]]'s li_depth so the
                        // next outer [[/li]] stays literal instead of prematurely closing <li>.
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
                    // REFCORR161 (#321): include any pre-first-li literal content (e.g. [[li_]])
                    // already flushed to $out so the loose prefix wraps in one none-item instead
                    // of splitting into two <li style="list-style: none"> elements.
                    if (!$top['has_li'] && !$top['in_li'] && $top['start_out'] < strlen($out)) {
                        $preOut = substr($out, $top['start_out']);
                        $hasNestedList = Text_Wiki_Internal_TokenStream::anyToken(
                            $preOut, $this->wiki->tokens,
                            function ($tk) {
                                return $tk[0] === $this->rule
                                    && Text_Wiki_Internal_TokenTraits::tokenType($tk) !== 'explicit_empty';
                            },
                            $delim
                        );
                        if (!$hasNestedList) {
                            $chunk = $preOut . $chunk;
                            $out = substr($out, 0, $top['start_out']);
                        }
                    }
                    if (!$top['has_li'] && !$top['in_li'] && trim($chunk) !== '') {
                        // REFCORR123 (#178.1, #178.2, #178.4, #178.6): only wrap loose
                        // text or Blockquote-end chunks in none-item; leave pure block/list
                        // opener tokens bare for Stage 2 tidy, and only set loose_wrapped
                        // (forcing explicit </li>) for Blockquote-end hoisted-ol chunks.
                        $hasBqEnd = $this->hasUnmatchedCloseToken($chunk, 'Blockquote');
                        $hasLiteral = (trim(preg_replace('/' . $d . '\d+' . $d . '/', '', $chunk)) !== '');
                        // REFCORR182 (#406): a pre-first-[[li]] chunk starting with a native
                        // list (`# b` / `* b`) followed by trailing prose must stay bare for
                        // Stage 2 tidy so tidy emits `<li style="list-style: none; display: inline">`.
                        $startsWithBlock = (preg_match('/^\s*' . $d . '(\d+)' . $d . '/', $chunk, $slm) === 1
                            && ($this->isTok($slm[1], $this->rule, 'bullet_list_start')
                                || $this->isTok($slm[1], $this->rule, 'number_list_start')
                                || $this->isTok($slm[1], 'Blockquote', 'start')));
                        if ($hasBqEnd) {
                            $stack[$depth - 1]['loose_wrapped'] = true;
                            $out .= $this->addListTok('explicit_none_item_start') . rtrim($chunk, "\n") . $this->addListTok('explicit_none_item_end');
                        } elseif ($hasLiteral && !$startsWithBlock && empty($top['is_upper'])) {
                            $out .= $this->addListTok('explicit_none_item_start') . rtrim($chunk, "\n") . $this->addListTok('explicit_none_item_end');
                        } else {
                            $out .= rtrim($chunk, "\n");
                        }
                    } else {
                        // REFCORR187 (#419): Blockquote wraps start/end tokens in \n\n, so
                        // stripping only one trailing \n above leaves a single \n between
                        // Blockquote:start/Blockquote:end and explicit_item_start, causing
                        // Newline to emit a spurious <br />. Also mark loose_wrapped when
                        // exiting a blockquote so hoisted [[ol]] items emit explicit </li>.
                        if (preg_match('/' . $d . '(\d+)' . $d . '\n+$/', $chunk, $bqm)
                            && ($this->isTok($bqm[1], 'Blockquote', 'start')
                                || $this->isTok($bqm[1], 'Blockquote', 'end')
                                || (isset($this->wiki->tokens[(int)$bqm[1]]) && $this->wiki->tokens[(int)$bqm[1]][0] === 'Math'))) {
                            if ($this->isTok($bqm[1], 'Blockquote', 'end')) {
                                $stack[$depth - 1]['loose_wrapped'] = true;
                            }
                            $chunk = rtrim($chunk, "\n");
                        }
                        // REFCORR201 (#465): strip any remaining trailing newlines from
                        // loose text before [[li]] (e.g. blank lines authored directly or
                        // left by an empty [[#ifexpr]]/[[#if]] expansion).
                        $chunk = rtrim($chunk, "\n");
                        $out .= $chunk;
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
                    // REFCORR93 (#2399) + REFCORR155 (#292): strip leading blank lines inside [[li]]
                    // only when [[li]] is immediately followed by \n (preserve `[[li]] \n` as <br />).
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
                        // REFCORR12 + REFCORR250 (#670): swallow flattened closer and consume
                        // its immediately following newline so no spurious <br /> emits.
                        // REFCORR254 (#684): scored flattened lists consume \n{1,2}, unscored consume \n.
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
                    // REFCORR123 (#176.1, #176.2, #176.4, #176.5): balanced (?R) pairing
                    // across [[ul]]/[[ol]] openers and [[/ul]]/[[/ol]] closers. When fewer
                    // closers remain than outer openers on the stack, demote inner openers
                    // to literal text so the enclosing opener pairs with this closer.
                    $pendingSwallows = 0;
                    foreach ($stack as $_sf) {
                        $pendingSwallows += (isset($_sf['swallow_ul']) ? $_sf['swallow_ul'] : 0)
                            + (isset($_sf['swallow_ol']) ? $_sf['swallow_ol'] : 0);
                    }
                    $availClosers = max(0, $remainingListClosers - $pendingSwallows);
                    $foundIdx = count($stack) - 1;
                    $override = false;
                    // REFCORR217 (#531): uppercase frames that already absorbed a closer
                    // do not compete for remaining closers when pairing nested lists.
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
                            // REFCORR246 (#658): an uppercase frame that already absorbed its own
                            // closer was matched, not unclosed; do not reinject its raw opener.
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
                        // REFCORR220 (#544): root-level scored uppercase [[UL_]]/[[OL_]] followed by
                        // a blank line and another explicit list closes cleanly into a sibling list.
                        // REFCORR250 (#671): do not close as sibling inside [[div]]/[[div_]].
                        $closeUpperAsSibling = ($foundIdx === 0
                            && !empty($stack[$foundIdx]['scored'])
                            && empty($stack[$foundIdx]['in_footnote'])
                            && empty($stack[$foundIdx]['in_div'])
                            && empty($stack[$foundIdx]['in_divalign'])
                            && empty($stack[$foundIdx]['in_container'])
                            && $pos < $srcLen
                            && preg_match('/^\n[ \t]*\n\[\[(?:ul|ol)_?(?:\s[^\]]*)?\]\]/i', substr($source, $pos)) === 1);
                        // REFCORR220 (#542): scored uppercase [[Ul_]]/[[Ol_]] inside [[table]][[cell]]
                        // with a blank-line paragraph inside [[Li]] closes </ul> before that paragraph
                        // and registers in explicitBlocks so inline cell lead wraps in <p>lead</p>.
                        $closeUpperInCellBlank = ($foundIdx === 0
                            && !empty($stack[$foundIdx]['scored'])
                            && !empty($stack[$foundIdx]['in_container'])
                            && $stack[$foundIdx]['has_li']
                            && Text_Wiki_Internal_TokenStream::anyToken(
                                substr($out, $stack[$foundIdx]['start_out']) . $chunk,
                                $this->wiki->tokens,
                                function ($tk) { return $tk[0] === 'Paragraph'; },
                                $delim
                            ));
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
                                if (preg_match('/' . $d . '(\d+)' . $d . '/', $listBody, $pmAll, PREG_OFFSET_CAPTURE)) {
                                    // Find first Paragraph:start token inside the list body
                                    if (preg_match_all('/' . $d . '(\d+)' . $d . '/', $listBody, $allToks, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
                                        foreach ($allToks as $at) {
                                            if ($this->isTok($at[1][0], 'Paragraph', 'start')) {
                                                $paraPos = $at[0][1];
                                                break;
                                            }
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
                        // REFCORR244 (#653) + REFCORR246 (#658): scored uppercase [[UL_]]/[[OL_]]
                        // trims the trailing newline before its absorbed closer so no spurious <br /> emits.
                        if (!empty($stack[$foundIdx]['scored'])) {
                            $chunk = $this->trimBeforeListClose($chunk, $d);
                        }
                        $out .= $chunk;
                        if ($pos < $srcLen && $source[$pos] === "\n") {
                            $afterCloseNl = ltrim(substr($source, $pos), "\n");
                            $nextIsContainerClose = (preg_match('/^' . $d . '(\d+)' . $d . '/', $afterCloseNl, $ncm) === 1
                                && ($this->isTok($ncm[1], 'Div', 'end')
                                    || $this->isTok($ncm[1], 'Collapsible', 'end')));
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
                        // REFCORR177 (#385): strip trailing horizontal spaces/tabs before blank
                        // lines in loose text inside an explicit list so Tighten does not emit
                        // a spurious space when collapsing the blank line.
                        $chunk = preg_replace('/[ \t]+(\n[ \t]*\n)/', '$1', $chunk);
                    }
                    if (!empty($opener['scored']) && !$opener['in_li']) {
                        $chunk = $this->neutralizeScoredLoosePipes($chunk);
                    }
                    $out .= $chunk;
                    array_splice($stack, $foundIdx);
                    $isRoot = (count($stack) === 0);
                    $endOpts = array('list_type' => $opener['emit_type'], 'trail' => '');
                    if ($isRoot && !$opener['has_li'] && !$opener['in_div']
                        && $this->openTokenDepth(substr($out, $opener['start_out']), 'Collapsible') === 0
                        && preg_match('/\n[ \t]*\n/', substr($out, $opener['start_out'])) === 1) {
                        // REFCORR193 (#434): trailing prose after a block rule in a no-[[li]]
                        // explicit list stays bare at EOF or before Heading/Horiz (where a
                        // trailing <br /> is emitted), but wraps in <p> before Clearfloat or prose.
                        $restAfterClose = substr($source, $pos);
                        $isEofOrBreakBlock = (preg_match('/^[ \t]*\n*[ \t]*\S/', $restAfterClose) !== 1)
                            || (preg_match('/^\n{1,2}(' . $d . '(\d+)' . $d . ')/', $restAfterClose, $hmNoLi)
                                && isset($this->wiki->tokens[(int)$hmNoLi[2]])
                                && in_array($this->wiki->tokens[(int)$hmNoLi[2]][0], array('Heading', 'Horiz'), true));
                        // REFCORR261 (#713): when a no-[[li]] list contains a nested explicit
                        // list whose item has a blank-line split (split_lead), live Wikidot
                        // wraps the preceding blank-line loose segment in <p>...</p> before
                        // the nested list rather than suppressing <p> via no_li_root.
                        $hasNestedSplitLead = Text_Wiki_Internal_TokenStream::anyToken(
                            substr($out, $opener['start_out']) . $chunk,
                            $this->wiki->tokens,
                            function ($tk) {
                                return $tk[0] === $this->rule
                                    && Text_Wiki_Internal_TokenTraits::tokenType($tk) === 'explicit_item_start'
                                    && !empty($tk[1]['split_lead']);
                            },
                            $delim
                        );
                        if ($isEofOrBreakBlock && !$hasNestedSplitLead) {
                            $endOpts['no_li_root'] = true;
                        }
                        if (!$opener['scored']) {
                            $endOpts['trail'] = "\n";
                        }
                    } elseif ($isRoot && !$opener['in_li'] && !empty($opener['li_closed_in_nested'])
                        && $this->openTokenDepth(substr($out, $opener['start_out']), 'Blockquote') > 0) {
                        // REFCORR151 (#282): loose text inside a crossed Blockquote after
                        // outer [[li]] closed in a nested scored list stays bare without <p>.
                        $endOpts['no_li_root'] = true;
                    } elseif (!empty($opener['loose_tail_blank_line'])
                        && (($isRoot && (preg_match('/^[ \t]*\n*[ \t]*\S/', substr($source, $pos)) !== 1
                                || ((!empty($opener['scored']) || (!empty($opener['in_span']) && $this->inScoredSpan(substr($out, 0, $opener['start_out'])))) && empty($opener['in_table_cell'])
                                    && (!empty($opener['in_div']) || !empty($opener['in_container']) || !empty($opener['in_span']))
                                    && preg_match('/^[ \t]*\n*' . $d . '(\d+)' . $d . '/', substr($source, $pos), $ltCloseM) === 1
                                    && ($this->isTok($ltCloseM[1], 'Div', 'end')
                                        || $this->isTok($ltCloseM[1], 'Note', 'end')
                                        || $this->isTok($ltCloseM[1], 'Collapsible', 'end')
                                        || $this->isTok($ltCloseM[1], 'Tabview', 'tabEnd')
                                        || $this->isTok($ltCloseM[1], 'Span', 'end')))))
                            || (!$isRoot && !empty($opener['scored'])))) {
                        // REFCORR168 (#349) + REFCORR177 (#385) + REFCORR261 (#714) + REFCORR264 (#722) + REFCORR267 (#731, #732):
                        // trailing loose segment after a blank-line paragraph crossing [[/li]] stays
                        // bare at EOF root list close, in scored [[ol_]]/[[ul_]] immediately before
                        // [[/div]]/[[/note]]/[[/collapsible]]/[[/span]] (not in table cells or with
                        // trailing prose), and when a nested scored [[ol_]]/[[ul_]] closes inside [[li]].
                        $endOpts['no_li_root'] = true;
                    } elseif ($isRoot && !empty($opener['in_container'])
                        && stripos(substr($out, $opener['start_out']), '[[/table]]') !== false
                        && preg_match('/^[ \t]*\n*[ \t]*\S/', substr($source, $pos)) !== 1) {
                        // REFCORR217 (#530): an explicit list opened inside [[table]][[cell]]
                        // that closes past [[/table]] at EOF leaves its post-table tail bare
                        // rather than wrapping it in <p>.
                        $endOpts['no_li_root'] = true;
                    } elseif ($isRoot && !$opener['in_div']
                        && preg_match('/\[\[table(?:\s[^\]]*)?\]\]/i', substr($out, $opener['start_out'])) === 1
                        && stripos(substr($out, $opener['start_out']), '[[/table]]') !== false
                        && preg_match('/^[ \t]*\n*[ \t]*\S/', substr($source, $pos)) !== 1) {
                        // REFCORR244 (#650): [[table]]...[[/table]] inside a root explicit list
                        // injects \n\n after Tableadv:end; keep trailing text before EOF list
                        // close bare rather than wrapping it in <p>.
                        $endOpts['no_li_root'] = true;
                    } elseif ($isRoot && $opener['in_div'] && !$opener['in_scored_div'] && !empty($opener['scored'])
                        && preg_match('/\[\[table(?:\s[^\]]*)?\]\]/i', substr($out, $opener['start_out'])) === 1
                        && stripos(substr($out, $opener['start_out']), '[[/table]]') !== false
                        && preg_match('/\[\[\/table\]\][ \t]*\n[ \t]*\n/i', substr($out, $opener['start_out'])) !== 1
                        && preg_match('/^[ \t]*\n*' . $d . '(\d+)' . $d . '/', substr($source, $pos), $divEndM) === 1
                        && $this->isTok($divEndM[1], 'Div', 'end')) {
                        // REFCORR247 (#659): scored [[ul_]]/[[ol_]] inside [[div]] immediately
                        // before [[/div]] with [[table]]...[[/table]] + single-newline tail keeps
                        // the post-table tail bare rather than wrapping it in <p>.
                        $endOpts['no_li_root'] = true;
                    }
                    // ak-101 + REFCORR196 (#456) + REFCORR244 (#652): empty list with a stray
                    // (unmatched) block closer anywhere in its body (not just the last chunk
                    // after a literal [[/li]]) gets a none-item wrap; a matched block pair
                    // stays bare for Stage 2 tidy inline-wrapping.
                    $listBody = substr($out, $opener['start_out']);
                    $hasDivEndBeforeLiClose = (preg_match_all('/' . $d . '(\d+)' . $d . '(\s*)\[\[\/li\]\]/i', $listBody, $dlm, PREG_SET_ORDER) > 0);
                    $strayDivEndBeforeLiClose = false;
                    if ($hasDivEndBeforeLiClose) {
                        foreach ($dlm as $dm) {
                            if ($dm[2] === '' || $this->isTok($dm[1], 'Div', 'end')) {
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
                        // REFCORR267 (#734): when depth-1 text (e.g. `> mid`) sits between
                        // `> [[/li]]` and the depth-0 `[[/ol]]`/`[[/ul]]` closer's Blockquote:end,
                        // wrap the leading depth-1 text segment in Paragraph so it renders as <p>mid</p>.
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
                            if (preg_match('/\n[ \t]*\n/', $snbTail) === 1) {
                                $snbSegs = preg_split('/(?:\n[ \t]*){2,}/', $snbTail);
                                $snbRebuilt = '';
                                for ($si = 0; $si < count($snbSegs) - 1; $si++) {
                                    $snbRebuilt .= $this->wiki->addToken('Paragraph', array('type' => 'start'))
                                        . $snbSegs[$si]
                                        . $this->wiki->addToken('Paragraph', array('type' => 'end'));
                                }
                                $snbRebuilt .= $snbSegs[count($snbSegs) - 1];
                                $out = substr($out, 0, $chunkStartOut2) . $snbRebuilt;
                            } else {
                                $out = substr($out, 0, $chunkStartOut2)
                                    . $this->wiki->addToken('Paragraph', array('type' => 'start'))
                                    . $snbTail
                                    . $this->wiki->addToken('Paragraph', array('type' => 'end'));
                            }
                        }
                    }
                    if ($isRoot && !empty($opener['crossed_table_post_tail'])
                        && preg_match('/^[ \t]*\n[ \t]*\n/', substr($source, $pos), $ctNlM) === 1) {
                        $pos += strlen($ctNlM[0]);
                        $out .= !empty($opener['scored']) ? ' ' : $this->wiki->addToken('Newline', array());
                        continue;
                    }
                    $endTok = $this->addListTok('explicit_list_end', $endOpts);
                    $out .= ($noneEnd !== null ? $noneEnd : '') . $bqLiCloseTok . $endTok . $residual;

                    if ($isRoot) {
                        // REFCORR264 (#722): scored [[ol_]]/[[ul_]] with loose_tail_blank_line
                        // inside [[div]] or [[note]] wraps every middle blank-line segment in
                        // <p>...</p> and leaves the final trailing loose segment bare.
                        if (!empty($opener['loose_tail_blank_line']) && (!empty($opener['scored']) || (!empty($opener['in_span']) && $this->inScoredSpan(substr($out, 0, $opener['start_out']))))
                            && empty($opener['in_table_cell'])
                            && (!empty($opener['in_div']) || !empty($opener['in_container']) || !empty($opener['in_span']))
                            && preg_match('/^[ \t]*\n*' . $d . '(\d+)' . $d . '/', substr($source, $pos), $ltCloseM2) === 1
                            && ($this->isTok($ltCloseM2[1], 'Div', 'end')
                                || $this->isTok($ltCloseM2[1], 'Note', 'end')
                                || $this->isTok($ltCloseM2[1], 'Collapsible', 'end')
                                || $this->isTok($ltCloseM2[1], 'Tabview', 'tabEnd')
                                || $this->isTok($ltCloseM2[1], 'Span', 'end'))) {
                            $rootSpan = substr($out, $opener['start_out']);
                            $rootSegs = preg_split('/(?:\n[ \t]*){2,}/', $rootSpan);
                            if (is_array($rootSegs) && count($rootSegs) >= 3) {
                                $rebuiltRoot = $rootSegs[0];
                                for ($ri = 1; $ri < count($rootSegs) - 1; $ri++) {
                                    $rebuiltRoot .= $this->wiki->addToken('Paragraph', array('type' => 'start'))
                                        . $rootSegs[$ri]
                                        . $this->wiki->addToken('Paragraph', array('type' => 'end'));
                                }
                                $rebuiltRoot .= $rootSegs[count($rootSegs) - 1];
                                $out = substr($out, 0, $opener['start_out']) . $rebuiltRoot;
                            }
                        }
                        // REFCORR272 (#756) + REFCORR274 (#765) + REFCORR278 (#781): unscored
                        // [[ul]]/[[ol]] inside unscored [[span]] (at root or inside block
                        // containers, with or without a blank-line tail) consumes the single
                        // trailing newline before <Span:end> and (outside <td>) wraps leading
                        // <Span:start>\n in <p><span><br /></span></p>.
                        if (!empty($opener['span_blank_loose_tail']) && trim($chunk) !== '') {
                            $tailLen = strlen($chunk) + strlen($endTok) + strlen($residual);
                            $beforeTail = substr($out, 0, strlen($out) - $tailLen);
                            if (preg_match('/(' . $d . '(\d+)' . $d . ')((?:' . $d . '\d+' . $d . ')*)\z/', $beforeTail, $sblM) === 1
                                && $this->isTok($sblM[2], 'Paragraph', 'end')
                                && !Text_Wiki_Internal_TokenStream::anyToken(
                                    $sblM[3],
                                    $this->wiki->tokens,
                                    function ($tk) {
                                        return $tk[0] === $this->rule
                                            && Text_Wiki_Internal_TokenTraits::tokenType($tk) === 'explicit_list_end';
                                    },
                                    $delim
                                )) {
                                $out = substr($beforeTail, 0, strlen($beforeTail) - strlen($sblM[0]))
                                    . $sblM[3] . $chunk . $sblM[1] . $endTok . $residual;
                            }
                        }
                        if (!empty($opener['in_span'])
                            && !$this->inScoredSpan(substr($out, 0, $opener['start_out']))
                            && preg_match('/^\n(' . $d . '(\d+)' . $d . ')/', substr($source, $pos), $usSpanClose) === 1
                            && $this->isTok($usSpanClose[2], 'Span', 'end')) {
                            if (empty($opener['in_table_cell'])) {
                                $preLead = substr($out, 0, $opener['start_out']);
                                if (preg_match('/(' . $d . '(\d+)' . $d . ')\n\z/', $preLead, $usSpanOpen) === 1
                                    && $this->isTok($usSpanOpen[2], 'Span', 'start')) {
                                    if (!empty($opener['scored'])) {
                                        $out = substr($preLead, 0, strlen($preLead) - 1)
                                            . substr($out, $opener['start_out']);
                                    } else {
                                        $leadTok = $usSpanOpen[1]
                                            . $this->wiki->addToken('Newline', array())
                                            . "\n\n";
                                        $out = substr($preLead, 0, strlen($preLead) - strlen($usSpanOpen[0]))
                                            . $leadTok
                                            . substr($out, $opener['start_out']);
                                    }
                                }
                            }
                            $pos++;
                        }
                        // REFCORR274 (#764) + REFCORR278 (#781): explicit list inside unscored
                        // [[a ...]]...\n[[/a]] (at root or inside [[div]], scored or unscored,
                        // with or without blank-line tail) consumes the single trailing newline
                        // before <Anchor:end>; scored [[ul_]]/[[ol_]] also drops the leading
                        // newline after <Anchor:start> so <p><a ...></a></p> has no <br />.
                        if ($this->openTokenDepth(substr($out, 0, $opener['start_out']), 'Blockquote') === 0
                            && preg_match('/^\n(' . $d . '(\d+)' . $d . ')/', substr($source, $pos), $usAnchorClose) === 1
                            && $this->isTok($usAnchorClose[2], 'Anchor', 'end')) {
                            if (!empty($opener['scored'])) {
                                $preLeadA = substr($out, 0, $opener['start_out']);
                                if (preg_match('/(' . $d . '(\d+)' . $d . ')\n\z/', $preLeadA, $usAnchorOpen) === 1
                                    && $this->isTok($usAnchorOpen[2], 'Anchor', 'start')) {
                                    $out = substr($preLeadA, 0, strlen($preLeadA) - 1)
                                        . substr($out, $opener['start_out']);
                                }
                            }
                            $pos++;
                        }
                        // REFCORR278 (#780) + REFCORR280 (#790) + REFCORR282 (#797): when [[/ul]]
                        // closes with loose tail text after a crossed Div/Note/Collapsible end inside
                        // [[li]], consume the single newline before trailing literal [[/div]]/[[/note]]/[[/collapsible]];
                        // when [[/ol]] does so, Stage 2 Tidy wraps that trailing literal closer in
                        // <ul><li style="list-style: none">...</li></ul>.
                        if (!empty($opener['in_table_cell'])
                            && trim($chunk) !== ''
                            && !empty($opener['crossed_div_close'])
                            && preg_match('/^\n(\[\[\/div\]\])/i', substr($source, $pos), $ccLitCellM) === 1) {
                            $pos++;
                            $out .= ' ';
                        } elseif (empty($opener['in_table_cell'])
                            && (trim($chunk) !== '' || !empty($opener['li_after_crossed_container']))
                            && ((!empty($opener['crossed_div_close'])
                                    && preg_match('/^\n(\[\[\/div\]\])/i', substr($source, $pos), $ccLitM) === 1)
                                || (!empty($opener['crossed_note_close'])
                                    && preg_match('/^\n(\[\[\/note\]\])/i', substr($source, $pos), $ccLitM) === 1)
                                || (!empty($opener['crossed_collapsible_close'])
                                    && preg_match('/^\n(\[\[\/collapsible\]\])/i', substr($source, $pos), $ccLitM) === 1)
                                || (!empty($opener['crossed_divalign_close'])
                                    && preg_match('/^\n(\[\[\/(?:==|=|<|>)\]\])/i', substr($source, $pos), $ccLitM) === 1))) {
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
                                if (!empty($opener['li_after_crossed_container'])) {
                                    $endLen = strlen($endTok) + strlen($residual);
                                    $noneItem = $this->addListTok('explicit_none_item_start')
                                        . $ccLitM[1]
                                        . $this->addListTok('explicit_none_item_end')
                                        . $this->addListTok('explicit_list_end', array('list_type' => 'ul', 'trail' => ''));
                                    $out = substr($out, 0, strlen($out) - $endLen) . $noneItem . $residual;
                                } else {
                                    $out .= "\n\n"
                                        . $this->addListTok('explicit_list_start', array('list_type' => 'ul', 'attrs' => array()))
                                        . $this->addListTok('explicit_none_item_start')
                                        . $ccLitM[1]
                                        . $this->addListTok('explicit_none_item_end')
                                        . $this->addListTok('explicit_list_end', array('list_type' => 'ul', 'trail' => ''));
                                }
                            } else {
                                $pos++;
                            }
                        } elseif (empty($opener['in_table_cell'])
                            && trim($chunk) === ''
                            && empty($opener['li_after_crossed_container'])
                            && ((!empty($opener['crossed_div_close'])
                                    && preg_match('/^\n(\[\[\/div\]\])/i', substr($source, $pos), $ccLitM2) === 1)
                                || (!empty($opener['crossed_note_close'])
                                    && preg_match('/^\n(\[\[\/note\]\])/i', substr($source, $pos), $ccLitM2) === 1)
                                || (!empty($opener['crossed_collapsible_close'])
                                    && preg_match('/^\n(\[\[\/collapsible\]\])/i', substr($source, $pos), $ccLitM2) === 1)
                                || (!empty($opener['crossed_divalign_close'])
                                    && preg_match('/^\n(\[\[\/(?:==|=|<|>)\]\])/i', substr($source, $pos), $ccLitM2) === 1))) {
                            if (preg_match('/(' . $d . '(\d+)' . $d . ')((?:' . $d . '\d+' . $d . ')*)\z/', $out, $ccPm) === 1
                                && $this->isTok($ccPm[2], 'Paragraph', 'end')) {
                                $pos += strlen($ccLitM2[0]);
                                $beforePEnd = substr($out, 0, strlen($out) - strlen($ccPm[0]));
                                $ccLeadNl = (preg_match('/' . $d . '(\d+)' . $d . $d . '(\d+)' . $d . '\n[^' . $d . ']*\z/', $beforePEnd, $ccPsM) === 1
                                    && $this->isTok($ccPsM[1], 'Paragraph', 'start')
                                    && $this->isTok($ccPsM[2], 'Collapsible', 'end'));
                                $out = $beforePEnd
                                    . ($ccLeadNl ? '' : ' ') . $ccLitM2[1] . $ccPm[1] . $ccPm[3]
                                    . $this->addListTok('explicit_empty', array('blank_sep' => true));
                            }
                        }
                        // REFCORR264 (#723): only treat bq_closed_in_li as wrapping trailing
                        // prose in <p> when [[/ul]]/[[/ol]] closes at the same blockquote depth
                        // as [[/li]] (no further unmatched Blockquote:end between [[/li]] and
                        // [[/ul]]/[[/ol]]).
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
                        // REFCORR261 (#713) + REFCORR264 (#721): when a nested explicit list with
                        // a split_lead item closes inside a scored parent list's loose pre-item
                        // text (!in_li), wrap every post-blank-line loose segment in <p>...</p>
                        // and promote any preceding nested split_lead item's collapsed blank_sep
                        // into <p>...</p>.
                        $parentIdx = count($stack) - 1;
                        if (empty($stack[$parentIdx]['in_li']) && !empty($stack[$parentIdx]['scored'])) {
                            $nestedSpan = substr($out, $opener['start_out']);
                            $nestedHasSplitLead = Text_Wiki_Internal_TokenStream::anyToken(
                                $nestedSpan,
                                $this->wiki->tokens,
                                function ($tk) {
                                    return $tk[0] === $this->rule
                                        && Text_Wiki_Internal_TokenTraits::tokenType($tk) === 'explicit_item_start'
                                        && !empty($tk[1]['split_lead']);
                                },
                                $delim
                            );
                            if ($nestedHasSplitLead) {
                                $pStart = $stack[$parentIdx]['start_out'];
                                $preLoose = substr($out, $pStart, $opener['start_out'] - $pStart);
                                $changedPre = false;
                                // Promote collapsed blank_sep inside earlier nested explicit items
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
                                    $wrappedPre = $preSegs[0];
                                    for ($pi = 1; $pi < count($preSegs); $pi++) {
                                        $wrappedPre .= $this->wiki->addToken('Paragraph', array('type' => 'start'))
                                            . $preSegs[$pi]
                                            . $this->wiki->addToken('Paragraph', array('type' => 'end'));
                                    }
                                    $preLoose = $wrappedPre;
                                    $changedPre = true;
                                }
                                if ($changedPre) {
                                    $out = substr($out, 0, $pStart) . $preLoose . substr($out, $opener['start_out']);
                                }
                            }
                        }
                        // REFCORR261 (#714) + REFCORR264 (#722): when a nested scored list with
                        // loose_tail_blank_line closes inside an outer [[li]], wrap every middle
                        // blank-line-separated segment in Paragraph:start...Paragraph:end and keep
                        // the trailing loose tail bare so Paragraph does not wrap the tail in <p>.
                        if (!empty($opener['loose_tail_blank_line']) && !empty($opener['scored'])
                            && !empty($stack[$parentIdx]['in_li'])) {
                            $nestedSpan = substr($out, $opener['start_out']);
                            $ltSegs = preg_split('/(?:\n[ \t]*){2,}/', $nestedSpan);
                            if (is_array($ltSegs) && count($ltSegs) >= 3) {
                                $rebuiltNested = $ltSegs[0];
                                for ($li = 1; $li < count($ltSegs) - 1; $li++) {
                                    $rebuiltNested .= $this->wiki->addToken('Paragraph', array('type' => 'start'))
                                        . $ltSegs[$li]
                                        . $this->wiki->addToken('Paragraph', array('type' => 'end'));
                                }
                                $rebuiltNested .= $ltSegs[count($ltSegs) - 1];
                                $out = substr($out, 0, $opener['start_out']) . $rebuiltNested;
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
                    // [[/li]] — omit </li> (omit_close => true) for uniform Stage 2 libtidy repair.
                    $depth = count($stack);
                    if ($depth > 0 && !$stack[$depth - 1]['in_li'] && !empty($stack[$depth - 1]['flatten_tail'])) {
                        if (!empty($stack[$depth - 1]['flatten_li_depth'])) {
                            $stack[$depth - 1]['flatten_li_depth']--;
                            $out .= $chunk . $m[0][0];
                            continue;
                        }
                        $stack[$depth - 1]['flatten_tail'] = false;
                        // REFCORR220 (#547): drop whitespace-only newline between swallowed flattened
                        // uppercase closer and outer [[/li]] inside a scored list so no spurious <br /> emits.
                        if (!empty($stack[$depth - 1]['scored']) && trim($chunk) === '') {
                            if ($pos < $srcLen && $source[$pos] === "\n") { $pos++; }
                        } else {
                            $out .= $chunk;
                        }
                        continue;
                    } // REFCORR12: outer [[/li]] after flattened closer is consumed
                    $liFrameIdx = $depth - 1;
                    // REFCORR151 (#282) + REFCORR157 (#310) + REFCORR170 (#362): when a nested
                    // list is not currently inside a [[li]] (e.g. literal [[li_]]), [[/li]]
                    // closes the nearest enclosing open [[li]].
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
                        // REFCORR157 (#304, #312) + REFCORR161 (#323) + REFCORR163 (#320): literal
                        // [[/li]] inside an open list followed by optional horizontal space and blank
                        // line(s) consumes them so neither a spurious <br /> nor a <p> wrapper is
                        // emitted, while emitting a zero-width boundary token so downstream Url does
                        // not fuse `[[/li]]` with a following `[[li_ ...]]` into a `[url text]` link.
                        // REFCORR274 (#766): in a scored [[ul_]]/[[ol_]] with no valid [[li]],
                        // preserve the blank line after literal [[/li]] when the preceding chunk
                        // contains a [[table]]...[[/table]] or a Break token followed by another
                        // block after list close, so Paragraph emits <p> matching live.
                        $preserveScoredNoLiBlank = false;
                        if ($depth > 0 && !empty($stack[$depth - 1]['scored']) && empty($stack[$depth - 1]['has_li'])) {
                            if (preg_match('/\[\[table(?:\s[^\]]*)?\]\].*\[\[\/table\]\]/si', $chunk) === 1) {
                                $preserveScoredNoLiBlank = true;
                            } elseif (Text_Wiki_Internal_TokenStream::anyToken(
                                $chunk,
                                $this->wiki->tokens,
                                function ($tk) { return $tk[0] === 'Break'; },
                                $delim
                            )) {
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
                                        if (preg_match('/^' . $d . '(\d+)' . $d . '/', $snm[1], $sbm) === 1
                                            && isset($this->wiki->tokens[(int)$sbm[1]])) {
                                            $sbTok = $this->wiki->tokens[(int)$sbm[1]];
                                            $sbTy = Text_Wiki_Internal_TokenTraits::tokenType($sbTok);
                                            if (in_array($sbTok[0], array('Heading', 'Horiz', 'Blockquote'), true)
                                                || (in_array($sbTok[0], array('Div', 'Note', 'Collapsible', 'Divalign', 'Footnoteitem', 'Tabview'), true)
                                                    && ($sbTy === 'end' || $sbTy === 'tabEnd'))) {
                                                $isBreakBlock = true;
                                            }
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
                        && in_array($this->wiki->tokens[(int)$sbEndM[1]][0], array('Horiz', 'Clearfloat'), true));
                    $hadBlankAfterLiClose = ($pos < $srcLen && preg_match('/^\n[ \t]*\n/', substr($source, $pos)) === 1);
                    if ($hadBlankAfterLiClose) {
                        $stack[$liFrameIdx]['had_blank_after_li_close'] = true;
                    }
                    $liHasLooseTailBlankPre = !empty($stack[$liFrameIdx]['scored']) && !empty($stack[$liFrameIdx]['in_container'])
                        && $this->hasLooseTailBlankLineAfterLiClose($source, $pos);
                    // REFCORR331 (#965) + REFCORR333 (#972): scored [[ol_]]/[[ul_]] inside
                    // [[note]], [[collapsible]], or [[tabview]] stays scored when [[li]] has
                    // no leading newline (preserving #279/refcorr151 where [[li]]\n wraps <p>).
                    $liScoredInContainer = (!empty($stack[$liFrameIdx]['in_container'])
                        && empty($stack[$liFrameIdx]['in_table_cell'])
                        && empty($stack[$liFrameIdx]['li_leading_nl']));
                    $liScored = (!empty($stack[$liFrameIdx]['scored']) && (empty($stack[$liFrameIdx]['in_container']) || $liScoredInContainer || $liHasLooseTailBlankPre)) || !empty($stack[$liFrameIdx]['in_scored_div']);
                    // REFCORR250 (#672): re-check whether the enclosing Span/Size is still open
                    // at this [[li]] rather than keeping in_span latched after [[/span]] closed.
                    // REFCORR254 (#686, #687): also detect a [[span]] opened inside $chunk
                    // that crosses [[/li]], and track whether the open Span is scored [[span_]].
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
                    // REFCORR269 (#742) + REFCORR272 (#756, #758): generalize unscored loose-tail
                    // suppression to block containers, Divalign, top-level li_leading_nl, and Span.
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
                    // REFCORR259 (#707) + REFCORR267 (#732) + REFCORR272 (#756): also record
                    // loose_tail_blank_line for scored [[ul_]]/[[ol_]] and unscored lists inside
                    // scored [[span_]] so the root list close keeps the trailing loose segment bare.
                    if (((!$wrapLastStrict || $liScored) && !$liInSpan || $scoredSpanLooseTail) && empty($stack[$liFrameIdx]['loose_wrapped']) && $hasLooseTailBlank) {
                        $stack[$liFrameIdx]['loose_tail_blank_line'] = true;
                    }
                    // REFCORR170 (#371) + REFCORR177 (#386): scored [[ul_]]/[[ol_]] with horizontal
                    // whitespace before a trailing blank line, or followed immediately after its
                    // closing tags by trailing prose, preserves the last blank line inside [[li]].
                    $scoredTrailingPipeBlank = ($liScored && !$liInSpan && empty($stack[$liFrameIdx]['loose_wrapped'])
                        && preg_match('/^[ \t]*\n\[\[\/(?:ul|ol)\]\][ \t]*\n(?:[ \t]*\n)+[ \t]*\|\|/i', substr($source, $pos)) === 1);
                    $scoredTrailingFootnoteBlank = ($liScored && empty($stack[$liFrameIdx]['is_upper']) && !$liInSpan && empty($stack[$liFrameIdx]['loose_wrapped'])
                        && !empty($stack[$liFrameIdx]['in_footnote'])
                        && $this->hasTrailingBlankLineAfterLiClose($source, $pos, true));
                    $scoredPipeLeadBlank = ($liScored && empty($stack[$liFrameIdx]['is_upper']) && !$liInSpan && empty($stack[$liFrameIdx]['loose_wrapped'])
                        && !empty($stack[$liFrameIdx]['pipe_lead']));
                    // REFCORR333 (#973): root scored [[ul_]]/[[ol_]] with a pipe table + tail
                    // followed by a trailing blank line (e.g. \n\npara or \n[[>]]/[[=]]) wraps
                    // the post-table tail in <p>...</p> on live Wikidot.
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
                        || Text_Wiki_Internal_TokenStream::anyToken(
                            substr($out, $stack[$liFrameIdx]['start_out']),
                            $this->wiki->tokens,
                            function ($tk) { return $tk[0] === 'Paragraph'; },
                            $delim
                        ))) {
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
                        // Leave [[/table]] + blank line + tail untouched so Tableadv + Paragraph join tail and para.
                    } elseif ($upperSplitBareSegs !== null) {
                        $chunk = array_shift($upperSplitBareSegs)
                            . $this->addListTok('explicit_list_end', array('list_type' => $stack[$liFrameIdx]['emit_type'], 'trail' => ''))
                            . implode("
", $upperSplitBareSegs);
                    } else {
                        $chunk = $this->formatLiChunk($chunk, $liInSpan, $liScored && !$scoredNonFinalWrap && !$upperFollowLiTrailing && !$scoredTrailingTableDivalign, $wrapLast || $scoredTrailingTableDivalign, $preserveLastBlank || $scoredTrailingSpaceBlank, !$wrapLastStrict, !$nextIsFollowLi, ($liOpenScoredSpan && !$liOpenSize) && !$spanBlankLooseTail, $scoredPipeLeadBlank);
                    }
                    // REFCORR157 (#300): when [[/li]] crosses an enclosing [[div]] (Div:end
                    // inside the item), emit a real </li> and preserve any newline right after
                    // Div:end so Stage 2 libtidy reproduces the crossed trailing <ul>.
                    // REFCORR260 (#711): when [[/li]] closes outside an enclosing
                    // Blockquote (unmatched Blockquote:end inside the item), trailing
                    // prose after [[/ul]]/[[/ol]] wraps in <p> on live Wikidot.
                    $crossedBqClose = $this->hasUnmatchedCloseToken($chunk, 'Blockquote');
                    if ($crossedBqClose) {
                        $stack[$liFrameIdx]['bq_closed_in_li'] = true;
                    }
                    $hasUnmatchedDivClose = !empty($stack[$liFrameIdx]['in_div'])
                        && $this->hasUnmatchedCloseToken($chunk, 'Div');
                    if ($hasUnmatchedDivClose) {
                        $stack[$liFrameIdx]['crossed_div_close'] = true;
                    }
                    if (!empty($stack[$liFrameIdx]['in_container'])
                        && $this->hasUnmatchedCloseToken($chunk, 'Note')) {
                        $stack[$liFrameIdx]['crossed_note_close'] = true;
                    }
                    if (!empty($stack[$liFrameIdx]['in_container'])
                        && $this->hasUnmatchedCloseToken($chunk, 'Collapsible')) {
                        $stack[$liFrameIdx]['crossed_collapsible_close'] = true;
                    }
                    if (!empty($stack[$liFrameIdx]['in_divalign'])
                        && $this->hasUnmatchedCloseToken($chunk, 'Divalign')) {
                        $stack[$liFrameIdx]['crossed_divalign_close'] = true;
                    }
                    $crossedDivClose = $hasUnmatchedDivClose
                        && preg_match('/' . $d . '(\d+)' . $d . '\s*$/', $chunk, $cdEndM) === 1
                        && $this->isTok($cdEndM[1], 'Div', 'end');
                    if ($crossedDivClose && preg_match('/(' . $d . '(\d+)' . $d . ')\n$/', $chunk, $cdm)
                        && $this->isTok($cdm[2], 'Div', 'end')) {
                        $chunk = substr($chunk, 0, -1) . $this->wiki->addToken('Newline', array());
                    }
                    // REFCORR280 (#789) + REFCORR284 (#805): in scored [[div_]] or scored [[ul_]]/[[ol_]]
                    // with loose tail text after [[/li]], keep omit_close=true so Stage 2 libtidy does not
                    // emit a stray <ul><li style="list-style: none">tail</li></ul>.
                    $crossedDivEmitClose = $crossedDivClose
                        && !((!empty($stack[$liFrameIdx]['in_scored_div']) || !empty($stack[$liFrameIdx]['scored']))
                            && preg_match('/^[ \t]*\n*(?!\[\[\/(?:ul|ol)\]\])\S/i', substr($source, $pos)) === 1);
                    // REFCORR220 (#543): when [[/li]] crosses an enclosing [[/table]], emit a real
                    // </li> so Stage 2 libtidy reproduces the live <ul><li style="list-style: none">
                    // repair for crossed [[ol]] while keeping crossed [[ul]] unchanged.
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
                    // REFCORR196 (#454): Tighten trims spaces before explicit_item_end, but
                    // when omit_close is true and a literal text line immediately follows [[/li]],
                    // live Wikidot preserves the trailing space separating the item text from it.
                    if ($omitClose && $residual === '' && !$hadBlankAfterLiClose
                        && preg_match('/[ \t]$/', $chunk) === 1
                        && $nextPosAfterNl < $srcLen && $source[$nextPosAfterNl] !== $delim) {
                        $nextIsStructuralTag = false;
                        if (isset($matches[$mIdx + 1]) && $matches[$mIdx + 1][0][1] === $nextPosAfterNl) {
                            $nm2 = $matches[$mIdx + 1];
                            $nm2Close = (isset($nm2[4][0]) && $nm2[4][0] !== '');
                            if ($nm2Close) {
                                $nct2 = strtolower($nm2[4][0]);
                                if ($nct2 === 'ul' || $nct2 === 'ol') {
                                    $nextIsStructuralTag = true;
                                }
                            } else {
                                $nt2 = strtolower($nm2[1][0]);
                                $nScored2 = (isset($nm2[2][0]) && $nm2[2][0] === '_');
                                if ($nt2 === 'ul' || $nt2 === 'ol'
                                    || ($nt2 === 'li' && !$nScored2 && $this->countLiClosersInScope($matches, $mIdx + 2, $depth) >= 1)) {
                                    $nextIsStructuralTag = true;
                                }
                            }
                        }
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
                    // REFCORR157 (#305) + REFCORR170 (#368): when a pipe-table row or native list
                    // ends [[li]] and is followed by literal text (e.g. unclosed [[li]] or [[li_]])
                    // rather than a list closer or valid [[li]], separate it with \n\n so Table
                    // does not swallow the tail (or Paragraph wraps the loose tail after native list).
                    // REFCORR193 (#434): also preserve a blank-line boundary after Horiz/Clearfloat
                    // when [[/li]] is followed by a blank line and loose text before a non-EOF closer.
                    $scoredNativeListPostProse = ($endsWithNativeList && $liScored && preg_match('/\[\[\/(?:ul|ol)\]\][ \t]*\n(?![ \t]*\n)[ \t]*[^\s\[<]/i', substr($source, $pos)) === 1);
                    $endsWithSelfTable = (!$liScored
                        && (!empty($stack[$liFrameIdx]['in_div']) || !empty($stack[$liFrameIdx]['in_container']))
                        && empty($stack[$liFrameIdx]['in_table_cell'])
                        && $hadBlankAfterLiClose
                        && preg_match('/\[\[table(?:\s[^\]]*)?\]\].*\[\[\/table\]\][ \t]*$/si', $chunk) === 1);
                    if (($endsWithPipeRow || (($endsWithNativeList || $endsWithMathBlock) && $hasLooseTailBlank) || $scoredNativeListPostProse || $endsWithStandaloneBlock || $endsWithSelfTable) && $pos < $srcLen) {
                        $nextIsListCloseOrValidLi = false;
                        if (isset($matches[$mIdx + 1]) && $matches[$mIdx + 1][0][1] === $pos) {
                            $nm = $matches[$mIdx + 1];
                            $nmClose = (isset($nm[4][0]) && $nm[4][0] !== '');
                            if ($nmClose) {
                                $nct = strtolower($nm[4][0]);
                                if ($nct === 'ul' || $nct === 'ol') {
                                    $nextIsListCloseOrValidLi = true;
                                }
                            } else {
                                $nt = strtolower($nm[1][0]);
                                $nScored = (isset($nm[2][0]) && $nm[2][0] === '_');
                                if ($nt === 'li' && !$nScored && $this->countLiClosersInScope($matches, $mIdx + 2, $depth) >= 1) {
                                    $nextIsListCloseOrValidLi = true;
                                }
                            }
                        }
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

        // REFCORR234 (#607, #608): absorbed non-lowercase [[Ul]]/[[UL]]/[[Ol]]/[[OL]]
        // emits no Stage-1 <ul> opener on live Wikidot; Stage-2 libtidy wraps bare <li>
        // items in a bare <ul> and closes it before a following native list.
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
            $hasBlockBeforeLastLi = Text_Wiki_Internal_TokenStream::anyToken(
                $upperSpan, $this->wiki->tokens,
                function ($tk) {
                    return $tk[0] === $this->rule
                        && in_array(Text_Wiki_Internal_TokenTraits::tokenType($tk), array('bullet_list_end', 'number_list_end'), true);
                },
                $delim
            );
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
                    // REFCORR168 (#355): mirror balanced (?R) closer demotion so
                    // unmatched nested openers do not mask an outer [[/li]].
                    $newTotal = min($outerDepth + $listDepth - 1, $remClosers);
                    if ($newTotal < $outerDepth) {
                        break;
                    }
                    $listDepth = $newTotal - $outerDepth;
                } elseif ($ct === 'li') {
                    // REFCORR179 (#398): [[/li]] inside a nested list without its own
                    // [[li]] (e.g. literal [[li_]]) still closes an outer [[li]].
                    $count++;
                }
            }
        }
        return $count;
    }
    protected function findMatchingOpener(array $stack, $closeTag)
    {
        $firstUpper = -1; for ($i = count($stack) - 1; $i >= 0; $i--) {
            if ($stack[$i]['is_upper']) {
                if ($stack[$i]['tag'] === $closeTag) { return array($i, true); }
                $firstUpper = $i; continue;
            }
            return array($i, false);
        }
        return array($firstUpper, $firstUpper >= 0); // s129 synthetic: cross-type closer with only uppercase openers degrades the bottom-most one
    }
    protected function trimBeforeListClose($chunk, $d)
    {
        if (preg_match('/(' . $d . '(\d+)' . $d . ')\n+$/', $chunk, $ntm)
            && ($this->isTok($ntm[2], $this->rule, 'bullet_list_end')
                || $this->isTok($ntm[2], $this->rule, 'number_list_end')
                || $this->isTok($ntm[2], 'Blockquote', 'end'))) {
            return rtrim($chunk, "\n");
        }
        // ak-098: token-only chunk (e.g. Blockquote end before [[/ol]]) is contiguous in s129; a retained "\n" becomes a stray <br />.
        if (preg_match('/^(?:' . $d . '\d+' . $d . '|\s)*$/', $chunk) === 1) { return rtrim($chunk, "\n"); }
        return (substr($chunk, -1) === "\n") ? substr($chunk, 0, -1) : $chunk;
    }
    protected function stripNativeListStartNewline($out, $d)
    {
        // Native `* [[ul]]\n` cleanup (REFCORR110 ak-004): drop stray \n after native list end.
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
            // REFCORR256 (#694): when $chunk ends in Divalign:start + \n\n, stripping one \n
            // would leave a single \n that Newline turns into a spurious <br />; keep \n\n intact.
            $d = preg_quote($this->wiki->delim, '/');
            if ($childScored && preg_match('/' . $d . '(\d+)' . $d . '\n{2,}$/', $chunk, $dam)
                && $this->isTok($dam[1], 'Divalign', 'start')) {
                return $chunk;
            }
            // REFCORR168 (#343, #354): preserve trailing newline after non-empty loose text before unscored nested list.
            if (substr($chunk, -1) === "\n" && ($childScored || trim($chunk) === '')) {
                return substr($chunk, 0, -1);
            }
            return $chunk;
        }
        $inSpan = ($this->openTokenDepth($outSoFar, 'Span') > 0 || $this->openTokenDepth($outSoFar, 'Size') > 0);
        if (preg_match('/^(.*?)(\n[ \t]*\n+)$/s', $chunk, $bm)) {
            $d = preg_quote($this->wiki->delim, '/');
            // REFCORR226 (#576): nested scored [[ul_]]/[[ol_]] after a native markdown
            // list inside [[li]] absorbs the trailing separator newlines without emitting
            // explicit_raw_nl so inline formatting can cross into the nested scored list.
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
    // REFCORR165 (#338): whether real content follows a blank line after [[/ul]]/[[/ol]] or [[/li]].
    protected function hasTrailingBlankLineAfterListClose($source, $pos)
    {
        return preg_match('/^[ \t]*\n(?:[ \t]*\n)+[ \t]*\S/', substr($source, $pos)) === 1;
    }
    // REFCORR211 (#503): whether $before sits inside an unclosed [[cell]]/[[hcell]]
    // that has a matching closer in $after (Tableadv runs after List).
    protected function isInsideOpenTableCell($before, $after)
    {
        if (stripos($before, '[[cell') === false && stripos($before, '[[hcell') === false) {
            return false;
        }
        if (stripos($after, '[[/cell]]') === false && stripos($after, '[[/hcell]]') === false) {
            return false;
        }
        // REFCORR259 (#706): require an enclosing [[table]]...[[/table]] pair so an
        // unclosed [[table]] (rejected by Tableadv) does not trigger cell-mode breaks.
        if (stripos($before, '[[table') === false || stripos($after, '[[/table]]') === false) {
            return false;
        }
        // REFCORR261 (#712): Tableadv rejects tables with stray non-whitespace text
        // between [[table...]] and the first [[row...]], or between [[row...]] and the
        // first [[cell]]/[[hcell]], leaving the tags literal.
        if (!preg_match_all('/\[\[table(?:\s[^\]]*)?\]\]/i', $before, $_tm, PREG_OFFSET_CAPTURE)) {
            return false;
        }
        $lastTableOpen = end($_tm[0]);
        $afterTableOpen = substr($before, $lastTableOpen[1] + strlen($lastTableOpen[0]));
        if (!preg_match('/^(.*?)\[\[row(?:\s[^\]]*)?\]\]/si', $afterTableOpen, $_trm)
            || trim($_trm[1]) !== '') {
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
            if (preg_match('/^(.*?)\[\[(?:h)?cell(?:\s[^\]]*)?\]\]/si', $afterRowOpen, $_rcm)
                && trim($_rcm[1]) !== '') {
                return false;
            }
        }
        if (preg_match_all('/\[\[(?:h)?cell(?:\s[^\]]*)?\]\]/i', $cellScope, $_m1)
            <= preg_match_all('/\[\[\/(?:h)?cell\]\]/i', $cellScope, $_m2)) {
            return false;
        }
        // REFCORR256 (#696): if the cell closes before stray non-whitespace text with no
        // following [[cell]]/[[hcell]] before [[/row]], Tableadv rejects the table so the
        // [[cell]] tags stay literal rather than forming a real table cell.
        if (preg_match('/\[\[\/(?:h)?cell\]\](.*?)\[\[\/row\]\]/si', $after, $rm)) {
            $afterCell = $rm[1];
            if (trim($afterCell) !== ''
                && stripos($afterCell, '[[cell') === false
                && stripos($afterCell, '[[hcell') === false) {
                return false;
            }
        }
        // REFCORR259 (#706): if stray non-whitespace text appears between [[/row]] and
        // [[/table]] with no following [[row]] (or [[/row]] is missing before [[/table]]),
        // Tableadv rejects the table so the [[cell]] tags stay literal.
        if (preg_match('/\[\[\/row\]\](.*?)\[\[\/table\]\]/si', $after, $tm)) {
            $afterRow = $tm[1];
            if (trim($afterRow) !== '' && stripos($afterRow, '[[row') === false
                && preg_match('/\[\[\/row\]\].*?\[\[\/table\]\](?:\s*\[\[\/(?:h)?cell\]\]\s*\[\[\/row\]\]\s*\[\[\/table\]\]){2}/si', $after) !== 1) {
                return false;
            }
        } else {
            return false;
        }
        return true;
    }
    protected function hasTrailingBlankLineAfterLiClose($source, $pos, $scored = false)
    {
        $tail = substr($source, $pos);
        $d = preg_quote($this->wiki->delim, '/');
        if (preg_match('/^[ \t]*\n(?:[ \t]*\n)+[ \t]*\S/', $tail) === 1) { return true; }
        // REFCORR284 (#803): when [[/li]] is followed by a real list tag (sibling [[li]],
        // nested list, or [[/ul]]/[[/ol]]/[[/li]] closer chain — not loose tail text handled by
        // hasLooseTailBlankLineAfterLiClose), scan forward to the first blank line + non-whitespace.
        if (preg_match('/^[ \t]*\n?\[\[(?:\/(?:ul|ol|li)\]\]|li(?![_a-z0-9])|(?:ul|ol)_?[ \t\]])/i', $tail) === 1
            && preg_match('/\n[ \t]*\n(?:[ \t]*\n)*[ \t]*(\S[^\n]*)/', $tail, $m, PREG_OFFSET_CAPTURE) === 1) {
            $beforeBlank = substr($tail, 0, $m[0][1]);
            $afterBlankLine = $m[1][0];
            if (preg_match('/\[\[\/(?:ul|ol)\]\]/i', $beforeBlank) === 1) {
                if (!$scored && strncmp($afterBlankLine, '||', 2) === 0) {
                    return false;
                }
                // REFCORR211 (#499): Footnoteblock appends "\n\n" . Footnoteitem:end
                // after every footnote body; do not mistake that synthetic closer for
                // authored trailing content after [[/ul]]/[[/ol]].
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
    // REFCORR168 (#349): whether loose text immediately following [[/li]] contains
    // a blank line before the next real [[li]] or list tag, so Paragraph wraps the
    // joined segment across [[/li]] instead of collapsing the preceding blank line.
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
    // REFCORR170 (#371): whether a scored [[ul_]]/[[ol_]] closing after this [[/li]]
    // (with only loose/literal content before the closer) has trailing horizontal
    // whitespace before a blank line and following content, preventing the scored
    // list closer from consuming the blank line.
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
    // REFCORR177 (#386): whether a scored [[li]] closes directly into list/item
    // closers followed by a single newline and trailing prose (e.g. Tail\n), so
    // Paragraph wraps the final blank-line segment inside the inner <li>.
    protected function hasScoredTrailingProseAfterLiClose($source, $pos)
    {
        $tail = substr($source, $pos);
        return preg_match('/^(?:[ \t]*\n?[ \t]*\[\[\/(?:li|ul|ol)\]\])+[ \t]*\n(?![ \t]*\n)[ \t]*[^\s\[<]/i', $tail) === 1;
    }
    // REFCORR182 (#406): whether an explicit [[li]] body contains a blank-line
    // split (e.g. from Horiz, Heading, Blockquote, or an authored blank line)
    // after a non-empty literal lead segment, so Paragraph does not collapse
    // preceding loose prose as a bare block lead-in into the item.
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
        // REFCORR155 (#294) + REFCORR208 (#489, #491): only strip trailing \n after a
        // line-anchored pipe-table row preceded by \n (first-line rows stay literal and
        // need \n for <br />) and only when no following [[li]] sits after [[/li]] (so
        // Table does not swallow the next [[li]]).
        if ($stripTrailingPipeNl && preg_match('/\n\|\|[^\n]*\|\|[ \t]*\n$/', $chunk) === 1) { $chunk = substr($chunk, 0, -1); }
        if (preg_match('/\n[ \t]*\n/', $chunk) !== 1) { return $chunk; }
        $segments = $this->splitExplicitItemSegments($chunk);
        if (count($segments) <= 1) { return $chunk; }
        $rebuilt = array_shift($segments);
        $nonEmpty = array();
        foreach ($segments as $seg) {
            if (trim($seg) !== '') { $nonEmpty[] = $seg; }
        }
        $lastIdx = count($nonEmpty) - 1;
        $prevWasDeflist = false; $prevWasTable = false;
        $prevWasTable = false;
        foreach ($nonEmpty as $idx => $seg) {
            // REFCORR208 (#490, #491): when splitExplicitItemSegments() stripped \n\n
            // after a pipe-table row inside [[li]], restore a terminating \n before the
            // next segment so Table does not match across it and drop/truncate the tail.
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
            // REFCORR193 (#433): preserve a leading newline before a downstream
            // Deflist segment (`: term : def\n`) so Deflist can match inside [[li]].
            // REFCORR201 (#463): also match single-line Deflist segments whose trailing
            // newline was consumed by splitExplicitItemSegments() before a following block.
            if (strncmp($seg, ': ', 2) === 0 && (strpos($seg, "\n") !== false || $idx < $lastIdx)) {
                $rebuilt .= "\n\n" . $seg . (substr($seg, -1) === "\n" ? '' : "\n");
                $prevWasDeflist = true;
                continue;
            }
            // REFCORR206 (#483): preserve leading/trailing newlines around a downstream
            // pipe-table segment (`|| ... ||`) so Table can match inside [[li]].
            if (preg_match('/^\|\|[^\n]*\|\|[ \t]*(?:\n|\z)/', $seg) === 1) {
                $rebuilt .= "\n\n" . $seg . (substr($seg, -1) === "\n" ? '' : "\n");
                $prevWasDeflist = false; $prevWasTable = false;
                continue;
            }
            if ($scored && !$insideSpan) {
                if ($idx === $lastIdx) {
                    if ($preserveLastBlank) {
                        $rebuilt .= "\n\n" . $seg;
                    } else {
                        $rebuilt .= $this->addListTok('explicit_empty', array('blank_sep' => true)) . $seg;
                    }
                    $prevWasDeflist = false; $prevWasTable = false;
                    continue;
                }
                if (preg_match('/\n\|\|[^\n]*\|\|[ \t]*$/', $seg) === 1) {
                    $rebuilt .= $this->addListTok('explicit_empty', array('blank_sep' => true)) . $seg . "\n";
                    $prevWasDeflist = false; $prevWasTable = true;
                    continue;
                }
            }
            if ($idx === $lastIdx) {
                if (!$wrapLastSeg) {
                    $rebuilt .= $preserveLastBlank
                        ? ("\n\n" . $seg)
                        : ($this->addListTok('explicit_empty', array('blank_sep' => true)) . $seg);
                    continue;
                }
                // REFCORR168 (#356): a Blockquote:end injects \n\n before trailing
                // text inside [[li]]\n...[[/li]]; without an enclosing container or
                // trailing blank line, keep that trailing text bare instead of <p>.
                if ($skipLastAfterBlockquote) {
                    $d = preg_quote($this->wiki->delim, '/');
                    if ($prevWasDeflist || $prevWasTable
                        || (preg_match('/' . $d . '(\d+)' . $d . '\s*$/', $rebuilt, $bqm)
                        && ($this->isTok($bqm[1], 'Blockquote', 'end')
                            || $this->isTok($bqm[1], $this->rule, 'bullet_list_end')
                            || $this->isTok($bqm[1], $this->rule, 'number_list_end')
                            || (isset($this->wiki->tokens[(int)$bqm[1]]) && $this->wiki->tokens[(int)$bqm[1]][0] === 'Horiz')))) {
                        $rebuilt .= $this->addListTok('explicit_raw_nl') . $seg;
                        $prevWasDeflist = false; $prevWasTable = false;
                        continue;
                    }
                }
            }
            if ($insideSpan) {
                if (($insideSpanOnly && $scored || $preserveLastBlank) && $idx === $lastIdx) {
                    // REFCORR256 (#693) + REFCORR267 (#732): when a prior segment already emitted
                    // <p>...</p> ($idx > 0), do not inject <br /><br /> inside the trailing scored
                    // [[span_]]. When $preserveLastBlank is true (loose_tail_blank_line), emit blank line
                    // before $seg so root loose_tail_blank_line rebuild wraps inner2+looseA in <p>.
                    if ($idx === 0) {
                        $rebuilt .= $this->addListTok('explicit_br_no_nl') . $this->addListTok('explicit_raw_nl') . $this->addListTok('explicit_br_no_nl');
                    }
                    $rebuilt .= ($preserveLastBlank ? "\n\n" : $this->addListTok('explicit_raw_nl')) . $seg;
                    $prevWasDeflist = false; $prevWasTable = false;
                    continue;
                }
                if ($idx === 0) {
                    $rebuilt .= $this->addListTok('explicit_br_no_nl') . $this->addListTok('explicit_raw_nl') . $this->addListTok('explicit_br_no_nl');
                }
            }
            // REFCORR214 (#516): emit a blank_sep line barrier after synthetic
            // Paragraph:end inside [[li]] (matching Paragraph::parse()'s trailing \n\n)
            // so Strikethrough does not match across <li></p> into a following cell/block.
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
        $delim = $this->wiki->delim; $len = strlen($body);
        $segments = array(); $segStart = 0; $depth = 0; $tableDepth = 0;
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
                $pos += strlen($bm[0]);
                $segStart = $pos;
            } else {
                $pos++;
            }
        }
        $segments[] = substr($body, $segStart);
        return $segments;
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
            // REFCORR170 (#361): Table::process() omits trailing newlines inside explicit lists
            // (insideExplicitLi), consuming 1 of the 2 newlines before Blockquote:end and causing
            // Newline to emit a spurious <br /> before </blockquote>. Pad to \n\n\n so \n\n remains.
            $bodyStart = $sPos + strlen($sTok);
            $bodySpan = substr($source, $bodyStart, $ePos - $bodyStart);
            if (strpos($bodySpan, '||') !== false && strpos($bodySpan, $delim) !== false) {
                $paddedBody = preg_replace_callback(
                    '/(\n\|\|[^\n]*)\n\n(' . $d . '(\d+)' . $d . ')/',
                    function ($pm) {
                        return $this->isTok($pm[3], 'Blockquote', 'end')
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
            // Preceding prose line before root explicit list -> \n\n paragraph signal
            // (REFCORR143 #259 + REFCORR155 #295: bare lead without <p>/<br /> when scored,
            // including across trailing horizontal spaces + blank lines).
            $leadSepLen = 0;
            $leadSingleNl = ($sPos >= 2 && $source[$sPos - 1] === "\n" && $source[$sPos - 2] !== "\n");
            if ($scored && $sPos >= 2 && preg_match('/[ \t]*\n(?:[ \t]*\n)*$/', $beforeSpan, $leadNl)) {
                $leadSepLen = strlen($leadNl[0]);
            } elseif ($scored && $sPos >= 2 && preg_match('/(?:^|\n)[^\n]*\|\|[^\n]*?([ \t]*\n(?:[ \t]*\n)*[ \t]+)$/', $beforeSpan, $leadPipeNl)) {
                // REFCORR229 (#590): indented scored [[ul_]]/[[ol_]] after a pipe row (||)
                // absorbs the separator newline and leading indentation onto the pipe line.
                $leadSepLen = strlen($leadPipeNl[1]);
            } elseif (!$scored && $leadSingleNl) {
                $leadSepLen = 1;
            }
            // REFCORR223 (#565) + REFCORR226 (#577): scored [[ul_]]/[[ol_]] (including
            // indented openers with leading spaces/tabs) following a native markdown list
            // (* / #) absorbs the trailing separator newlines + indent emitted after
            // bullet_list_end/number_list_end when no blank line occurs inside [[li]].
            if ($scored && empty($info['scored_li_had_blank'])
                && preg_match('/(' . $d . '(\d+)' . $d . ')([ \t]*\n(?:[ \t]*\n)*[ \t]*)$/', $beforeSpan, $nlLead)
                && ($this->isTok($nlLead[2], $this->rule, 'bullet_list_end')
                    || $this->isTok($nlLead[2], $this->rule, 'number_list_end')
                    || $this->isTok($nlLead[2], 'Bibliography', 'end'))) {
                $sepLen = strlen($nlLead[3]);
                $source = substr($source, 0, $sPos - $sepLen) . substr($source, $sPos);
                $delta = -$sepLen;
                $sPos += $delta; $ePos += $delta; $afterEnd += $delta;
                $leadSepLen = 0;
            }
            // REFCORR211 (#500): BOF whitespace-only line before a scored [[ul_]]/[[ol_]]
            // (e.g. after empty [[footnoteblock]]   \n) is consumed with no <br />.
            if ($scored && $leadSepLen > 0 && $sPos === $leadSepLen) {
                $source = substr($source, $sPos);
                $delta = -$sPos;
                $sPos = 0; $ePos += $delta; $afterEnd += $delta;
            }
            if ($leadSepLen > 0 && $sPos > $leadSepLen) {
                $prevEnd = $sPos - $leadSepLen;
                $ls = strrpos(substr($source, 0, $prevEnd), "\n");
                $prevLine = substr($source, ($ls === false) ? 0 : $ls + 1, $prevEnd - (($ls === false) ? 0 : $ls + 1));
                $insideCell = $this->isInsideOpenTableCell($beforeSpan, substr($source, $afterEnd));
                // REFCORR159 (#303): scored root [[ul_]]/[[ol_]] joins a preceding line ending
                // in an inline Size/Span/Anchor closing token just like plain prose.
                $prevLineEndsInline = ($scored && substr($prevLine, -1) === $delim
                    && preg_match('/' . $d . '(\d+)' . $d . '$/', $prevLine, $plm)
                    && isset($this->wiki->tokens[(int)$plm[1]])
                    && ((in_array($this->wiki->tokens[(int)$plm[1]][0], array('Size', 'Span', 'Anchor'), true)
                            && Text_Wiki_Internal_TokenTraits::tokenType($this->wiki->tokens[(int)$plm[1]]) === 'end')
                        || in_array($this->wiki->tokens[(int)$plm[1]][0], array('Footnote', 'Bibcite'), true)));
                // REFCORR206 (#478): scored [[ul_]]/[[ol_]] immediately following [[size ...]]
                // on the next line absorbs the separator newline so Size:start does not
                // produce a spurious <p><span ...><br /></span></p> before <ul>/<ol>.
                if ($scored && substr($prevLine, -1) === $delim
                    && preg_match('/' . $d . '(\d+)' . $d . '$/', $prevLine, $szLead)
                    && $this->isTok($szLead[1], 'Size', 'start')) {
                    $source = substr($source, 0, $prevEnd) . substr($source, $sPos);
                    $delta = -$leadSepLen;
                    $sPos += $delta; $ePos += $delta; $afterEnd += $delta;
                    $prevLine = '';
                }
                // REFCORR223 (#565): scored [[ul_]]/[[ol_]] following a native markdown
                // list (* / #) absorbs the trailing separator newlines emitted by List so
                // inline formatting can cross from the native list into [[ul_]]/[[ol_]].
                if ($scored && empty($info['scored_li_had_blank']) && substr($prevLine, -1) === $delim
                    && preg_match('/' . $d . '(\d+)' . $d . '$/', $prevLine, $nlLead)
                    && ($this->isTok($nlLead[1], $this->rule, 'bullet_list_end')
                        || $this->isTok($nlLead[1], $this->rule, 'number_list_end'))) {
                    $source = substr($source, 0, $prevEnd) . substr($source, $sPos);
                    $delta = -$leadSepLen;
                    $sPos += $delta; $ePos += $delta; $afterEnd += $delta;
                    $prevLine = '';
                }
                $prevLineEndsTableClose = $this->prevLineEndsValidTableadv($prevLine, $beforeSpan);
                $prevLineHasPipe = (strpos($prevLine, '||') !== false);
                // REFCORR193 (#432): Deflist runs after List; do not glue a `: ` line
                // to a following unscored explicit list opener.
                $prevLineIsDeflist = (substr($prevLine, 0, 2) === ': ');
                // REFCORR214 (#515): scored [[ul_]]/[[ol_]] inside [[cell]]/[[hcell]]
                // also joins a preceding prose line on the same/prior line (emitting
                // explicit_raw_nl when no blank line in [[li]], or \n\n for <p> when
                // scored_li_had_blank is set).
                if ($scored && $insideCell && !$prevLineHasPipe) {
                    $cellSameLineMatch = (preg_match('/\[\[(?:h)?cell(?:\s[^\]]*)?\]\]((?:(?!\[\[\/?(?:h)?cell\b).)+)$/i', $prevLine, $cellLeadM) === 1);
                    $cellPrevProse = $cellSameLineMatch ? $cellLeadM[1] : (preg_match('/\[\[(?:h)?cell(?:\s[^\]]*)?\]\]/i', $prevLine) === 1 ? '' : $prevLine);
                    if ($cellPrevProse !== '' && $cellPrevProse !== '--'
                        && (substr($cellPrevProse, -1) !== $delim || $prevLineEndsInline)
                        && !$prevLineEndsTableClose) {
                        $cellListHasPara = !empty($info['scored_li_had_blank'])
                            || Text_Wiki_Internal_TokenStream::anyToken(
                                $bodySpan, $this->wiki->tokens,
                                function ($tk) { return $tk[0] === 'Paragraph'; },
                                $delim
                            );
                        // REFCORR256 (#695): separate-line cell prose before scored [[ul_]]/[[ol_]]
                        // also joins with explicit_raw_nl when !$cellListHasPara (no spurious <br />).
                        $cellSep = $cellListHasPara
                            ? "\n\n"
                            : $this->addListTok('explicit_raw_nl', array('allow_strike' => true));
                        $source = substr($source, 0, $prevEnd) . $cellSep . substr($source, $sPos);
                        $delta = strlen($cellSep) - $leadSepLen;
                        $sPos += $delta; $ePos += $delta; $afterEnd += $delta;
                    }
                }
                if ($prevLine !== '' && $prevLine !== '--' && ($scored || (!$prevLineHasPipe && !$prevLineIsDeflist))
                    && (substr($prevLine, -1) !== $delim || $prevLineEndsInline) && (!$insideCell || ($scored && $prevLineHasPipe))
                    && !$prevLineEndsTableClose
                    // REFCORR173 (#370): scored [[ul_]]/[[ol_]] inside a blockquote still
                    // joins a preceding prose line with explicit_raw_nl (no <br />), and
                    // unscored lists followed by a step-down/blank-line Blockquote:end
                    // (\n{3,}) still wrap the preceding prose line in <p>a<br /></p>.
                    && ($scored
                        || !$this->isOnlyBlockquoteEnds(substr($source, $afterEnd), $delim, $d)
                        || preg_match('/^\n{3,}' . $d . '\d+' . $d . '/', substr($source, $afterEnd)) === 1)) {
                    if ($scored) {
                        $inContainer = ($this->openTokenDepth($beforeSpan, 'Note') > 0
                            || $this->openTokenDepth($beforeSpan, 'Collapsible') > 0);
                        if ($inContainer) {
                            if ($leadSingleNl) {
                                $source = substr($source, 0, $sPos - 1) . "\n\n" . substr($source, $sPos);
                                $delta = 1;
                                $sPos += $delta; $ePos += $delta; $afterEnd += $delta;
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
                            // REFCORR226 (#579) + REFCORR229 (#593): pipe-table line (||) or prose
                            // inside [[footnote]] immediately before a scored [[ul_]]/[[ol_]] drops
                            // the separator newline without explicit_raw_nl so inline formatting can cross.
                            $inFootnote = ($this->openTokenDepth($beforeSpan, 'Footnoteitem') > 0);
                            if (($prevLineHasPipe || $inFootnote) && empty($info['scored_li_had_blank'])) {
                                $source = substr($source, 0, $prevEnd) . substr($source, $sPos);
                                $delta = -$leadSepLen;
                                $sPos += $delta; $ePos += $delta; $afterEnd += $delta;
                            } else {
                                // REFCORR214 (#513): scored-list lead explicit_raw_nl without
                                // blank-line paragraphing or pipe-table lead allows Strikethrough
                                // to cross into/through the scored list.
                                // REFCORR250 (#672): when scored_li_had_blank is set under an
                                // open [[span]]/[[span_]] that closes after [[/ul]]/[[/ol]],
                                // emit \n\n so Paragraph wraps the leading span prose in <p>.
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
                                $source = substr($source, 0, $prevEnd) . $sepTok . substr($source, $sPos);
                                $delta = strlen($sepTok) - $leadSepLen;
                                $sPos += $delta; $ePos += $delta; $afterEnd += $delta;
                            }
                        }
                    } else {
                        $hasQuote = Text_Wiki_Internal_TokenStream::anyToken(
                            substr($source, $sPos, $ePos - $sPos), $this->wiki->tokens,
                            function ($tk) { return $tk[0] === 'Blockquote' && Text_Wiki_Internal_TokenTraits::tokenType($tk) === 'start'; },
                            $delim
                        );
                        $restAfter = substr($source, $afterEnd);
                        // REFCORR189 (#424): prose lines immediately preceding an unscored
                        // [[ul]]/[[ol]] at EOF or before Heading/Horiz stay bare on live
                        // Wikidot (no <p> wrapper). Require $ls !== false so single-line
                        // root `lead\n[[ul]]...` stays aligned with refcorr143's pinned control.
                        // REFCORR211 (#500): whitespace-only line at BOF before unscored
                        // [[ul]]/[[ol]] (e.g. `[[footnoteblock]]   \n[[ul]]`) emits a bare
                        // `<br />\n<ul>` without wrapping the whitespace in `<p><br /></p>`.
                        $wsOnlyAtBof = (trim(substr($source, 0, $prevEnd)) === '');
                        // REFCORR217 (#527): when a closed [[table]] follows later after the
                        // unscored list, Tableadv introduces a paragraph boundary and live
                        // wraps the BOF <br /> in <p><br /></p> rather than leaving it bare.
                        $wsBofFollowedByTable = ($wsOnlyAtBof
                            && preg_match('/\[\[table(?:\s[^\]]*)?\]\]/i', $restAfter) === 1
                            && stripos($restAfter, '[[/table]]') !== false);
                        // REFCORR244 (#651): a preceding scored [[ul_]]/[[ol_]] replaces its
                        // surrounding newlines with explicit_raw_nl/explicit_list_end, leaving
                        // $ls === false even though prior content precedes this unscored list.
                        $hasPriorLineOrList = ($ls !== false && trim(substr($source, 0, $ls)) !== '')
                            || Text_Wiki_Internal_TokenStream::anyToken(
                                $prevLine, $this->wiki->tokens,
                                function ($tk) {
                                    return $tk[0] === $this->rule
                                        && Text_Wiki_Internal_TokenTraits::tokenType($tk) === 'explicit_list_end';
                                },
                                $delim
                            );
                        // REFCORR254 (#688): an unscored list with an internal blank line
                        // inside [[li]] (blank_sep/Paragraph) wraps preceding multi-line lead prose in <p>.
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
                        $source = substr($source, 0, $replaceFrom) . $brTok . $sep . substr($source, $sPos);
                        $delta = strlen($brTok) + strlen($sep) - ($sPos - $replaceFrom);
                        $sPos += $delta; $ePos += $delta; $afterEnd += $delta;
                    }
                }
            }

            $rest = substr($source, $afterEnd);
            if (preg_match('/^(\s*\[\[\/(?:h)?cell\]\]\s*\[\[\/row\]\]\s*\[\[\/table\]\])\n(?=[^\n])/i', $rest, $tm)) {
                $pLen = strlen($tm[1]);
                $source = substr($source, 0, $afterEnd + $pLen) . "\n\n" . substr($rest, $pLen + 1);
                continue;
            }
            // REFCORR110 (ak-002): `> [[a href="#x"]]\n> [[ul]]...[[/ul]]\n> [[/a]]`
            if ($sPos >= 2 && $source[$sPos - 1] === "\n"
                && preg_match('/(' . $d . '(\d+)' . $d . ')\n*(' . $d . '(\d+)' . $d . ')$/', substr($source, 0, $sPos - 1), $abm)
                && preg_match('/^\n(' . $d . '(\d+)' . $d . ')\n*(' . $d . '(\d+)' . $d . ')/', $rest, $aam)
                && $this->isTok($abm[2], 'Blockquote', 'start') && $this->isTok($abm[4], 'Anchor', 'start')
                && $this->isTok($aam[2], 'Anchor', 'end') && $this->isTok($aam[4], 'Blockquote', 'end')) {
                $this->wiki->tokens[$endKey][1]['trail'] = "\n";
                // REFCORR119: locate anchor-start via strrpos (PCRE $ also matches before one trailing \n).
                $anchorAt = strrpos(substr($source, 0, $sPos - 1), $abm[3]);
                if ($anchorAt === false) { $anchorAt = ($sPos - 1) - strlen($abm[3]); }
                $source = substr($source, 0, $anchorAt)
                    . $this->wiki->addToken('Paragraph', array('type' => 'start'))
                    . $abm[3] . "\n" . substr($source, $sPos, $afterEnd - $sPos) . $aam[1]
                    . $this->wiki->addToken('Paragraph', array('type' => 'end'))
                    . substr($source, $afterEnd + 1 + strlen($aam[1]));
                continue;
            }
            // REFCORR280 (#791) + REFCORR282 (#798, #799): when an explicit list (scored or
            // unscored) opened inside [[a]]/[[a_]] closes after a crossed inner [[a]]...[[/a]]
            // and Anchor replaced the trailing \n[[/a]] with a standalone Newline token
            // (optionally followed by an orphan Anchor:end) before \n\n or EOF, drop the
            // Newline/Anchor:end tokens, drop leading \n after <Anchor:start> for scored lists,
            // and clear scored_anchors on outer [[a_]] so <p><a ...></a></p> wraps cleanly.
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
            // REFCORR124 (#192) + REFCORR177 (#391): consume single newline between
            // [[/ul]]/[[/ol]] and a closing [[/size]] or opening [[tabview]] so Newline
            // does not emit a spurious <br />.
            if (preg_match('/^\n(' . $d . '(\d+)' . $d . ')/', $rest, $sm)
                && ($this->isTok($sm[2], 'Size', 'end') || $this->isTok($sm[2], 'Tabview', 'start'))) {
                $source = substr($source, 0, $afterEnd) . substr($rest, 1);
                continue;
            }
            // REFCORR130 (#225): Div::process() injects a leading Newline token when
            // [[div]] follows [[/ul]]/[[/ol]] across any whitespace, which is only
            // needed for a single newline (REFCORR55 R1). Across a blank line, at
            // least one raw \n remains before that Newline token; drop both so no
            // spurious <br /> tags appear before <div>.
            if (preg_match('/^\n+(' . $d . '(\d+)' . $d . ')(' . $d . '(\d+)' . $d . ')/', $rest, $dm)
                && isset($this->wiki->tokens[(int)$dm[2]]) && $this->wiki->tokens[(int)$dm[2]][0] === 'Newline'
                && $this->isTok($dm[4], 'Div', 'start')) {
                $source = substr($source, 0, $afterEnd) . "\n\n" . substr($rest, strlen($dm[0]) - strlen($dm[3]));
                continue;
            }
            // REFCORR333: scored [[ul_]]/[[ol_]] followed by single \n + [[div]] drops
            // Div::process()'s synthetic leading Newline token so no <br /> emits before <div>.
            if ($scored && preg_match('/^(' . $d . '(\d+)' . $d . ')(' . $d . '(\d+)' . $d . ')/', $rest, $dm2)
                && isset($this->wiki->tokens[(int)$dm2[2]]) && $this->wiki->tokens[(int)$dm2[2]][0] === 'Newline'
                && $this->isTok($dm2[4], 'Div', 'start')) {
                $source = substr($source, 0, $afterEnd) . "\n\n" . substr($rest, strlen($dm2[1]));
                continue;
            }
            // REFCORR226 (#571): scored [[ul_]]/[[ol_]] immediately followed by a native
            // markdown list (* / #) absorbs the separator newlines emitted before
            // bullet_list_start/number_list_start so inline formatting can cross.
            if ($scored && preg_match('/^([ \t]*\n(?:[ \t]*\n)*[ \t]*)(' . $d . '(\d+)' . $d . ')/', $rest, $nlNext)
                && ($this->isTok($nlNext[3], $this->rule, 'bullet_list_start')
                    || $this->isTok($nlNext[3], $this->rule, 'number_list_start')
                    || $this->isTok($nlNext[3], 'Bibliography', 'start'))) {
                $source = substr($source, 0, $afterEnd) . substr($rest, strlen($nlNext[1]));
                continue;
            }
            // Adjacent explicit lists: 1 \n eaten, 2+ \n emit <br /> (REFCORR110 ak-003)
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
                    // REFCORR220 (#546): allow Strikethrough to cross the post-<br />
                    // formatting newline between an unscored list and a following explicit list.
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
            // EOF trailing <br /> (skip scored or native-list-item-preceded `* [[ul]]`).
            // REFCORR123 (#177.5, #178.5, #178.7): empty [[ul]][[/ul]] and inline-text-led
            // lists (e.g. `lead[[ul]]...`, `[[div]][[ul]]...`) emit trailing <br /> on live.
            if (preg_match('/^\n*$/', $rest)) {
                $inlinePrev = false;
                $midLineProseLead = false;
                if ($sPos > 0 && $source[$sPos - 1] !== "\n") {
                    $lsPrev = strrpos(substr($source, 0, $sPos), "\n");
                    $lineLead = substr($source, ($lsPrev === false) ? 0 : $lsPrev + 1, $sPos - (($lsPrev === false) ? 0 : $lsPrev + 1));
                    $hasSpaceBefore = ($source[$sPos - 1] === ' ' || $source[$sPos - 1] === "\t");
                    if (trim($lineLead) !== '' && (($hasSpaceBefore && ($scored || (isset($info['list_type']) && $info['list_type'] === 'ol')))
                        || (!$hasSpaceBefore && isset($info['list_type']) && $info['list_type'] === 'ol' && strpos($lineLead, '##') !== false))) {
                        // REFCORR168 (#354) + REFCORR170 (#360) + REFCORR235 (#616): mid-line `x [[ol]]...[[/ol]]`,
                        // `##color|x[[ol]]...[[/ol]]`, or scored `x [[ul_]]...[[/ul]]` at EOF leaves the prefix bare.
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
            // Before Blockquote end(s) (REFCORR85/95; REFCORR135 #237), Heading/Horiz/Blockquote/Footnoteblock start (REFCORR93 / REFCORR123 #178.3 / REFCORR157 #313), or Footnoteitem end (REFCORR163 #318)
            if (!$scored && ($this->isOnlyBlockquoteEnds($rest, $delim, $d)
                || (preg_match('/^\n{1,2}(' . $d . '(\d+)' . $d . ')/', $rest, $hm)
                    && isset($this->wiki->tokens[(int)$hm[2]])
                    && (in_array($this->wiki->tokens[(int)$hm[2]][0], array('Heading', 'Horiz'), true)
                        || (in_array($this->wiki->tokens[(int)$hm[2]][0], array('Blockquote', 'Footnoteblock', 'Collapsible', 'Bibliography'), true)
                            && Text_Wiki_Internal_TokenTraits::tokenType($this->wiki->tokens[(int)$hm[2]]) === 'start')
                        || ($this->wiki->tokens[(int)$hm[2]][0] === 'Footnoteitem'
                            && Text_Wiki_Internal_TokenTraits::tokenType($this->wiki->tokens[(int)$hm[2]]) === 'end'))))) {
                $source = substr($source, 0, $afterEnd) . $this->wiki->addToken('Newline', array()) . $rest;
                continue;
            }
            // Single newline + prose (REFCORR155 #293: also allow inline Raw/Rawold tokens such as @@...@@)
            $singleNlNextTok = (substr($rest, 0, 1) === "\n" && isset($rest[1]) && $rest[1] === $delim)
                ? Text_Wiki_Internal_TokenStream::leadingPlaceholderId(substr($rest, 1), $delim)
                : null;
            $singleNlInlineTok = ($singleNlNextTok !== null
                && isset($this->wiki->tokens[$singleNlNextTok])
                && (in_array($this->wiki->tokens[$singleNlNextTok][0], array('Raw', 'Rawold'), true)
                    || ($this->wiki->tokens[$singleNlNextTok][0] === 'Span'
                        && Text_Wiki_Internal_TokenTraits::tokenType($this->wiki->tokens[$singleNlNextTok]) === 'start')));
            if (substr($rest, 0, 1) === "\n" && substr($rest, 0, 2) !== "\n\n"
                && isset($rest[1]) && ($rest[1] !== $delim || $singleNlInlineTok)
                && (!empty($info['scored_pipe_lead']) || !$this->isMatchedTableadvCloser(substr($rest, 1), ($scored || (!empty($info['ak_none']) && preg_match('/^\[\[\/div\]\]/i', substr($rest, 1)) === 1)) ? substr($source, 0, $afterEnd) : $beforeSpan))) {
                if (!$scored) {
                    $this->wiki->tokens[$endKey][1]['trail'] = "\n";
                } elseif ($scoredLeadNoLiRoot || !empty($chainEndKeys)) {
                    // REFCORR204 (#473) + REFCORR208 (#494): when trailing prose joins after
                    // a scored list (or chain of adjacent scored lists), allow Paragraph to
                    // wrap the preceding prose lead in <p>...</p>.
                    if ($scoredLeadNoLiRoot) {
                        unset($this->wiki->tokens[$endKey][1]['no_li_root']);
                    }
                    foreach ($chainEndKeys as $pk) {
                        unset($this->wiki->tokens[$pk][1]['no_li_root']);
                    }
                }
                $tail = substr($rest, 1);
                if (preg_match('/^[^\n]+\n(?=\n)/', $tail, $pm)
                    && !Text_Wiki_Internal_TokenStream::anyToken(
                        $pm[0], $this->wiki->tokens,
                        function ($tk) { return $tk[0] === $this->rule && Text_Wiki_Internal_TokenTraits::tokenType($tk) === 'explicit_list_end'; },
                        $delim
                    )) {
                    $ins = strlen($pm[0]) - 1;
                    $tail = substr($tail, 0, $ins) . $this->addListTok('explicit_raw_nl') . substr($tail, $ins);
                }
                $bqSep = !empty($info['bq_closed_in_li']) ? "\n\n" : '';
                $source = substr($source, 0, $afterEnd) . $bqSep . $tail;
                continue;
            }
            // Blank line + prose / Tabview / Deflist / Table (REFCORR3 C-SUSPECT-G15-1; REFCORR130 #218, #224; REFCORR135 #238)
            if (preg_match('/^\n{2,}/', $rest, $nm)) {
                $nlLen = strlen($nm[0]);
                $afterNl = substr($rest, $nlLen);
                if (!$scored && preg_match('/^' . $d . '(\d+)' . $d . '/', $afterNl, $tvm)
                    && $this->isTok($tvm[1], 'Tabview', 'start')) {
                    $source = substr($source, 0, $afterEnd) . $this->wiki->addToken('Newline', array()) . $rest;
                    continue;
                }
                // REFCORR151 (#278, #283): inline Size:start after blank line joins the
                // explicit list boundary like prose (bare after scored [[ul_]]/[[ol_]],
                // <br /> + leading internal blank-line <br />s after unscored [[ul]]/[[ol]]).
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
                // REFCORR165 (#337) + REFCORR335 (#980): allow inline Raw/Rawold/Freelink/Span:start/Anchor:start after blank line.
                $blankNlNextTok = (isset($rest[$nlLen]) && $rest[$nlLen] === $delim)
                    ? Text_Wiki_Internal_TokenStream::leadingPlaceholderId($afterNl, $delim)
                    : null;
                $blankNlInlineTok = ($blankNlNextTok !== null
                    && isset($this->wiki->tokens[$blankNlNextTok])
                    && (in_array($this->wiki->tokens[$blankNlNextTok][0], array('Raw', 'Rawold', 'Freelink'), true)
                        || (in_array($this->wiki->tokens[$blankNlNextTok][0], array('Span', 'Anchor'), true)
                            && Text_Wiki_Internal_TokenTraits::tokenType($this->wiki->tokens[$blankNlNextTok]) === 'start')));
                if (isset($rest[$nlLen]) && ($rest[$nlLen] !== $delim || $blankNlInlineTok)
                    && substr($rest, $nlLen, 3) !== '[[/' && substr($rest, $nlLen, 2) !== '= '
                    && !(preg_match('/^\[\[table(?:"[^"]*""|"[^"]*"|[^\]])*\]\]/i', substr($rest, $nlLen)) === 1
                        && stripos($rest, '[[/table]]', $nlLen) !== false)
                    && !(!$scored && preg_match('/^\[\[(?:f[<>]|[=<>])image(?:\s|\])/i', substr($rest, $nlLen)) === 1)) {
                    // REFCORR196 (#455): when 3+ newlines remain after [[/ul]]/[[/ol]]
                    // (e.g. an empty [[#ifexpr]] expansion after Prefilter collapsed raw blank
                    // lines to \n\n), eating one newline leaves \n\n, so neither Deflist/Table
                    // nor prose emits a spurious <br />.
                    if ($nlLen >= 3) {
                        $this->wiki->tokens[$endKey][1]['trail'] = "\n";
                        $source = substr($source, 0, $afterEnd) . "\n\n" . substr($rest, $nlLen);
                    } elseif ($scored && (substr($rest, $nlLen, 2) === '||' || substr($rest, $nlLen, 2) === ': ')) {
                        // REFCORR206 (#481): scored [[ul_]]/[[ol_]] collapses a following blank
                        // line before `||` (embedding the list as a middle <td> cell when joined
                        // to a preceding pipe-table row, or leaving `|| ... ||` literal when not).
                        if (empty($info['scored_pipe_lead'])) {
                            $this->wiki->tokens[$endKey][1]['trail'] = "\n";
                        }
                        $source = substr($source, 0, $afterEnd) . substr($rest, $nlLen);
                    } elseif (substr($rest, $nlLen, 2) === ': ' || substr($rest, $nlLen, 2) === '||') {
                        // REFCORR135 (#238): preserve a literal \n before downstream line-anchored
                        // Deflist (`: `) and Table (`||`) so they still match and Newline emits <br />.
                        $source = substr($source, 0, $afterEnd) . "\n" . substr($rest, $nlLen);
                    } elseif (!$scored) {
                        $this->wiki->tokens[$endKey][1]['trail'] = "\n";
                        // REFCORR217 (#529): allow Strikethrough to cross the post-<br />
                        // formatting newline after an unscored list's blank-line break.
                        if (!empty($info['bq_closed_in_li'])) {
                            $source = substr($source, 0, $afterEnd) . "\n\n"
                                . $this->wiki->addToken('Newline', array()) . substr($rest, $nlLen);
                        } else {
                            $source = substr($source, 0, $afterEnd) . $this->addListTok('explicit_br_no_nl')
                                . $this->addListTok('explicit_raw_nl', array('allow_strike' => true)) . substr($rest, $nlLen);
                        }
                    } else {
                        $this->wiki->tokens[$endKey][1]['trail'] = "\n";
                        if ($scoredLeadNoLiRoot) {
                            unset($this->wiki->tokens[$endKey][1]['no_li_root']);
                        }
                        foreach ($chainEndKeys as $pk) {
                            unset($this->wiki->tokens[$pk][1]['no_li_root']);
                        }
                        $bqSep = !empty($info['bq_closed_in_li']) ? "\n\n" : '';
                        $source = substr($source, 0, $afterEnd) . $bqSep . substr($rest, $nlLen);
                    }
                }
            } elseif ($scored && ($scoredLeadNoLiRoot || !empty($chainEndKeys)) && preg_match('/^[ \t]+\n(?:[ \t]*\n)*[^\n]/', $rest)) {
                // REFCORR206 (#482) + REFCORR208 (#494): trailing horizontal spaces after
                // [[/ul]]/[[/ol]] before trailing prose still allow Paragraph to wrap the
                // preceding prose lead in <p>.
                if ($scoredLeadNoLiRoot) {
                    unset($this->wiki->tokens[$endKey][1]['no_li_root']);
                }
                foreach ($chainEndKeys as $pk) {
                    unset($this->wiki->tokens[$pk][1]['no_li_root']);
                }
            }
        }
        return $source;
    }
    // REFCORR161 (#324) + REFCORR168 (#345): in scored [[ul_]]/[[ol_]] outside [[li]],
    // only neutralize a trailing unterminated pipe-row run (no terminating newline
    // before non-pipe text); a terminated pipe row still parses as a Table.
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
    // REFCORR170 (#366): whether $prevLine ends with a valid (non-rejected) [[/table]]
    // that Tableadv will tokenize into a block table rather than leaving as literal prose.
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
    // REFCORR170 (#372): only defer single-newline prose-join before a closing block tag
    // when a matching opener was actually open before this list; unmatched literal closers
    // join like prose without emitting a spurious <br />.
    protected function isMatchedTableadvCloser($text, $beforeSpan)
    {
        if (!preg_match('/^\[\[\/(h?cell|row|table|div|collapsible|tab|tabview)\]\]/i', $text, $m)) {
            return false;
        }
        $tag = strtolower($m[1]);
        if ($tag === 'div') {
            return $this->openTokenDepth($beforeSpan, 'Div') > 0;
        }
        if ($tag === 'collapsible') {
            return $this->openTokenDepth($beforeSpan, 'Collapsible') > 0;
        }
        if ($tag === 'tab' || $tag === 'tabview') {
            return $this->openTokenDepth($beforeSpan, 'Tabview') > 0;
        }
        if ($tag === 'cell' || $tag === 'hcell') {
            return $this->isInsideOpenTableCell($beforeSpan, $text);
        } else {
            $openPat = '/\[\[' . $tag . '(?:\s[^\]]*)?\]\]/i';
            $closePat = '/\[\[\/' . $tag . '\]\]/i';
        }
        return preg_match_all($openPat, $beforeSpan, $_m1) > preg_match_all($closePat, $beforeSpan, $_m2);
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
    protected function addListTok($type, array $extra = array()) { $extra['type'] = $type; return $this->wiki->addToken($this->rule, $extra); }
    protected function isTok($id, $rule, $type)
    {
        $tk = isset($this->wiki->tokens[(int)$id]) ? $this->wiki->tokens[(int)$id] : null;
        return ($tk !== null && $tk[0] === $rule && Text_Wiki_Internal_TokenTraits::tokenType($tk) === $type);
    }
    // REFCORR135 (#237): match leading \n* + Blockquote:end without EOF anchor
    // so non-EOF blockquotes containing explicit lists keep <br /> and bare lead text.
    protected function isOnlyBlockquoteEnds($rest, $delim, $d)
    {
        if (!preg_match('/^\n*' . $d . '(\d+)' . $d . '/', $rest, $bqm)) { return false; }
        return $this->isTok($bqm[1], 'Blockquote', 'end');
    }
    protected function openTabviewDepth($prefix)
    {
        if ($prefix === '' || strpos($prefix, $this->wiki->delim) === false) { return 0; }
        $depth = 0;
        foreach (Text_Wiki_Internal_TokenStream::findAllIds($prefix, $this->wiki->delim) as $tid) {
            $tok = isset($this->wiki->tokens[$tid]) ? $this->wiki->tokens[$tid] : null;
            if ($tok !== null && $tok[0] === 'Tabview') {
                $ty = Text_Wiki_Internal_TokenTraits::tokenType($tok);
                $depth = ($ty === 'tabStart') ? $depth + 1 : (($ty === 'tabEnd' && $depth > 0) ? $depth - 1 : $depth);
            }
        }
        return $depth;
    }
    protected function openTokenDepth($prefix, $ruleName)
    {
        if ($prefix === '' || strpos($prefix, $this->wiki->delim) === false) { return 0; }
        $depth = 0;
        foreach (Text_Wiki_Internal_TokenStream::findAllIds($prefix, $this->wiki->delim) as $tid) {
            $tok = isset($this->wiki->tokens[$tid]) ? $this->wiki->tokens[$tid] : null;
            if ($tok !== null && $tok[0] === $ruleName) {
                $ty = Text_Wiki_Internal_TokenTraits::tokenType($tok);
                $depth = ($ty === 'start') ? $depth + 1 : (($ty === 'end' && $depth > 0) ? $depth - 1 : $depth);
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
    protected function inScoredDiv($prefix)
    {
        if ($prefix === '' || strpos($prefix, $this->wiki->delim) === false) { return false; }
        $divStack = array();
        foreach (Text_Wiki_Internal_TokenStream::findAllIds($prefix, $this->wiki->delim) as $tid) {
            $tok = isset($this->wiki->tokens[$tid]) ? $this->wiki->tokens[$tid] : null;
            if ($tok !== null && $tok[0] === 'Div') {
                $ty = Text_Wiki_Internal_TokenTraits::tokenType($tok);
                if ($ty === 'start' || $ty === 'start_vanished') {
                    $divStack[] = !empty($tok[1]['scored']);
                } elseif ($ty === 'end' && count($divStack) > 0) {
                    array_pop($divStack);
                }
            }
        }
        return count($divStack) > 0 && end($divStack) === true;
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

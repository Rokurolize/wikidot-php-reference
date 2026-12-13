<?php

/**
* 
* Parses for implied line breaks indicated by newlines.
* 
* @category Text
* 
* @package Text_Wiki
* 
* @author Paul M. Jones <pmjones@php.net>
* @author Michal Frackowiak
* 
* @license LGPL
* 
* @version $Id$
* 
*/

/**
* 
* Parses for implied line breaks indicated by newlines.
* 
* This class implements a Text_Wiki_Parse to mark implied line breaks in the
* source text, usually a single carriage return in the middle of a paragraph
* or block-quoted text.
*
* @category Text
* 
* @package Text_Wiki
* 
* @author Paul M. Jones <pmjones@php.net>
* @author Michal Frackowiak
* 
*/

class Text_Wiki_Parse_Newline extends Text_Wiki_Parse {

    /**
    * 
    * The regular expression used to parse the source text and find
    * matches conforming to this rule.  Used by the parse() method.
    * 
    * @access public
    * 
    * @var string
    * 
    * @see parse()
    * 
    */
    public $regex = '/([^\n])\n(?!\n)/m';
    
    /**
    * 
    * Generates a replacement token for the matched text.
    * 
    * @access public
    *
    * @param array &$matches The array of matches from parse().
    *
    * @return string A delimited token to be used as a placeholder in
    * the source text.
    *
    */
    
    /**
     * REFCORR16: a line break before an advanced-table block that
     * directly follows a block-level token is layout, not a break:
     * live emits no <br /> at the table-after-table and
     * div-end-to-table junctions of the package 2.1 holdout, while a
     * break before a line table or a div block is served. The block
     * set for the preceding token is the Paragraph rule's skip list.
     * Every other single newline keeps the original Wikidot behavior.
     */
    function parse()
    {
        // REFCORR121: flatten the Raw empty-cross-line sentinel to
        // a single space immediately before Paragraph runs. Size no
        // longer flattens it (Div must still see it), so capturers that
        // ran between Size and here may have baked the sentinel into
        // token string values; flatten those too (pre-REFCORR121 Size
        // flattening made both forms spaces).
        // REFCORR169 (#344): Blockquote emits \n\n before Blockquote:end when stepping
        // down from a deeper nesting level (yielding \n{3,} after [[/ul]]\n), whereas
        // closing at the end of a blockquote emits only \n (\n\n after [[/ul]]\n).
        // Strip the spurious Newline token emitted by ExplicitListParser before a
        // step-down Blockquote:end preceded by 3+ newlines.
        if (strpos($this->wiki->source, $this->wiki->delim) !== false) {
            $dQ = preg_quote($this->wiki->delim, '/');
            $this->wiki->source = preg_replace_callback(
                '/(' . $dQ . '(\d+)' . $dQ . ')' . $dQ . '(\d+)' . $dQ . '(\n{3,}' . $dQ . '(\d+)' . $dQ . ')/',
                function ($m) {
                    $prev = $this->wiki->tokens[(int)$m[2]] ?? null;
                    $mid = $this->wiki->tokens[(int)$m[3]] ?? null;
                    $next = $this->wiki->tokens[(int)$m[5]] ?? null;
                    if ($prev !== null && $prev[0] === 'List'
                        && isset($prev[1]['type']) && $prev[1]['type'] === 'explicit_list_end'
                        && $mid !== null && $mid[0] === 'Newline'
                        && $next !== null && $next[0] === 'Blockquote'
                        && isset($next[1]['type']) && $next[1]['type'] === 'end') {
                        return $m[1] . $m[4];
                    }
                    return $m[0];
                },
                $this->wiki->source
            );
        }

        $this->wiki->source = str_replace("\xFE\xFE", ' ', $this->wiki->source);
        if (!empty($this->wiki->tokens)) {
            $flattenSentinel = function (&$value) use (&$flattenSentinel) {
                if (is_string($value)) {
                    if (strpos($value, "\xFE\xFE") !== false) {
                        $value = str_replace("\xFE\xFE", ' ', $value);
                    }
                } elseif (is_array($value)) {
                    foreach ($value as &$item) {
                        $flattenSentinel($item);
                    }
                    unset($item);
                }
            };
            foreach ($this->wiki->tokens as &$tokenValue) {
                $flattenSentinel($tokenValue);
            }
            unset($tokenValue);
        }

        $src = $this->wiki->source;
        $hasNewline = (strpos($src, "\n") !== false);
        $hasDelim = (strpos($src, $this->wiki->delim) !== false);

        $hasDivalign = false;
        $hasSpanOrSize = false;
        $hasInlineScope = false;
        if ($hasDelim && !empty($this->wiki->tokens)) {
            foreach ($this->wiki->tokens as $tok) {
                if (!is_array($tok)) {
                    continue;
                }
                $r = $tok[0];
                if ($r === 'Divalign') {
                    $hasDivalign = true;
                } elseif ($r === 'Span' || $r === 'Size') {
                    $hasSpanOrSize = true;
                    $hasInlineScope = true;
                } elseif ($r === 'Anchor') {
                    $hasInlineScope = true;
                }
            }
        }

        if (!$hasNewline && !($hasDivalign && $hasSpanOrSize)) {
            return;
        }

        if ($hasDivalign && $hasSpanOrSize) {
            $src = $this->_insertDivalignSegmentBreaks($src);
            $this->wiki->source = $src;
        }

        // A blank-line run immediately inside a Span or Size opener is
        // inline content before it is paragraph layout. Live serves those
        // line breaks in the leading empty fragment that Stage 2 repair
        // leaves before a following block boundary; treating the run as a
        // paragraph separator here loses the fragment.
        //
        // Linear-time O(N) pass: pre-index all token placeholders in $src once
        // ($src is immutable throughout the blank-line loop) and advance a
        // single monotonic token cursor with incremental stack/depth trackers.
        if (!$hasNewline) {
            return;
        }

        $numTokens = 0;
        if ($hasInlineScope && strpos($src, "\n\n") !== false) {
            $delimQuoted = preg_quote($this->wiki->delim, '/');
            $placeholder = '/' . $delimQuoted . '(\d+)' . $delimQuoted . '/';
            $tokStart = array();
            $tokEnd = array();
            $tokId = array();
            if (preg_match_all($placeholder, $src, $allMatches, PREG_OFFSET_CAPTURE)) {
                $numTokens = count($allMatches[0]);
                for ($ti = 0; $ti < $numTokens; $ti++) {
                    $start = $allMatches[0][$ti][1];
                    $tokStart[$ti] = $start;
                    $tokEnd[$ti] = $start + strlen($allMatches[0][$ti][0]);
                    $tokId[$ti] = (int)$allMatches[1][$ti][0];
                }
            }
        }

        if ($numTokens > 0) {
            $newlineRun = '/\n{2,}/';
            $leadOut = '';
            $cursor = 0;
            $search = 0;

            $tokCursor = 0;
            $inlineDepth = 0;
            $inlineStack = array();
            $lastHorizPi = -1;
            $lastBlockStartPi = -1;
            $containerDepth = 0;
            $blockBalance = 0;
            $divalignDepth = 0;
            $divalignAligns = array();
            $lastCenterDivalignEndByDepth = array();

            static $inlineScopeRules = array('Span' => true, 'Size' => true, 'Anchor' => true);
            static $spanSizeRules = array('Span' => true, 'Size' => true);
            static $blockLeadRules = array(
                'Div' => true, 'Divalign' => true, 'Center' => true,
                'Horiz' => true, 'Table' => true, 'Tableadv' => true,
            );
            static $blockStartRules = array(
                'Center' => true, 'List' => true, 'Deflist' => true,
                'Table' => true, 'Tableadv' => true, 'Blockquote' => true,
                'Heading' => true, 'Div' => true, 'Divalign' => true,
                'Collapsible' => true, 'Tabview' => true,
                'Footnoteblock' => true, 'Footnoteitem' => true,
                'Bibliography' => true, 'Bibitem' => true, 'Note' => true,
            );
            static $enclosingBlockRules = array(
                'Div' => true, 'Divalign' => true, 'Collapsible' => true,
                'Tabview' => true,
                'Footnoteitem' => true, 'Footnoteblock' => true,
                'Bibliography' => true, 'Bibitem' => true, 'Note' => true,
            );
            static $containerRules = array(
                'Div' => true, 'Divalign' => true, 'Collapsible' => true,
                'Tabview' => true, 'Blockquote' => true,
            );
            static $nextBlockStartRules = array(
                'Collapsible' => true, 'Div' => true, 'Divalign' => true,
                'Table' => true, 'Tableadv' => true,
            );

            while (preg_match($newlineRun, $src, $m, PREG_OFFSET_CAPTURE, $search)) {
                $fullPos = $m[0][1];
                $fullLen = strlen($m[0][0]);

                // Advance incremental token state up to $fullPos.
                while ($tokCursor < $numTokens && $tokEnd[$tokCursor] <= $fullPos) {
                    $tid = $tokId[$tokCursor];
                    $tok = isset($this->wiki->tokens[$tid]) ? $this->wiki->tokens[$tid] : null;
                    if ($tok !== null) {
                        $rule = $tok[0];
                        if ($rule === 'Horiz') {
                            $lastHorizPi = $tokCursor;
                        }
                        if (isset($tok[1]['type'])) {
                            $type = $tok[1]['type'];
                            if (isset($blockStartRules[$rule])
                                && ($type === 'start' || substr($type, -6) === '_start')) {
                                $lastBlockStartPi = $tokCursor;
                            }
                            if (isset($containerRules[$rule])) {
                                if ($type === 'start') {
                                    $containerDepth++;
                                } elseif ($type === 'end' && $containerDepth > 0) {
                                    $containerDepth--;
                                }
                            }
                            if (isset($enclosingBlockRules[$rule])) {
                                if ($type === 'start') {
                                    $blockBalance++;
                                } elseif ($type === 'end') {
                                    $blockBalance--;
                                    if ($inlineDepth > 0) {
                                        $topIdx = $inlineDepth - 1;
                                        if ($blockBalance < $inlineStack[$topIdx]['minBlockBalance']) {
                                            $inlineStack[$topIdx]['minBlockBalance'] = $blockBalance;
                                        }
                                    }
                                }
                            }
                            if ($rule === 'Divalign') {
                                if ($type === 'start') {
                                    $divalignDepth++;
                                    $divalignAligns[] = isset($tok[1]['align']) ? $tok[1]['align'] : '';
                                } elseif ($type === 'end' && $divalignDepth > 0) {
                                    $endedAlign = array_pop($divalignAligns);
                                    if ($endedAlign === 'center') {
                                        $lastCenterDivalignEndByDepth[$divalignDepth] = array(
                                            $tokCursor,
                                            $tokStart[$tokCursor],
                                            $tokEnd[$tokCursor],
                                        );
                                    }
                                    $divalignDepth--;
                                }
                            }
                            if (isset($inlineScopeRules[$rule])) {
                                if ($type === 'start') {
                                    $inlineStack[] = array(
                                        'pi' => $tokCursor,
                                        'tid' => $tid,
                                        'openedInsideContainer' => ($containerDepth > 0),
                                        'baseDivalignDepth' => $divalignDepth,
                                        'blockBalance0' => $blockBalance,
                                        'minBlockBalance' => $blockBalance,
                                        'leadChecked' => false,
                                        'afterBlockEnd' => false,
                                        'prevBlockRule' => null,
                                        'ordinaryInlineScanPos' => $tokEnd[$tokCursor],
                                        'hasOrdinaryInlineLine' => false,
                                    );
                                    $inlineDepth++;
                                } elseif ($type === 'end' && $inlineDepth > 0) {
                                    $popped = array_pop($inlineStack);
                                    $inlineDepth--;
                                    if ($inlineDepth > 0) {
                                        $topIdx = $inlineDepth - 1;
                                        if ($popped['minBlockBalance'] < $inlineStack[$topIdx]['minBlockBalance']) {
                                            $inlineStack[$topIdx]['minBlockBalance'] = $popped['minBlockBalance'];
                                        }
                                    }
                                }
                            }
                        }
                    }
                    $tokCursor++;
                }

                // Fast path: outside any Span/Size/Anchor scope, only check for
                // REFCORR324 (#945): a Collapsible-suppressed Size opener directly
                // after Divalign:end + single \n before Collapsible:start still
                // emits <span style="font-size:...;"><br />\n<br /></span> on live.
                if ($inlineDepth === 0) {
                    $supLast = $tokCursor - 1;
                    if ($supLast > 0 && $tokEnd[$supLast] === $fullPos) {
                        $supTok = isset($this->wiki->tokens[$tokId[$supLast]])
                            ? $this->wiki->tokens[$tokId[$supLast]] : null;
                        $supPrev = isset($this->wiki->tokens[$tokId[$supLast - 1]])
                            ? $this->wiki->tokens[$tokId[$supLast - 1]] : null;
                        $supAfterDivalignEnd = false;
                        if ($supPrev !== null
                            && preg_match('/\A\n[ \t]*\z/', substr($src, $tokEnd[$supLast - 1], $tokStart[$supLast] - $tokEnd[$supLast - 1])) === 1
                            && isset($supPrev[1]['type']) && $supPrev[1]['type'] === 'end') {
                            if ($supPrev[0] === 'Divalign') {
                                $supAfterDivalignEnd = true;
                            } elseif ($supPrev[0] === 'Size' && $supLast > 1) {
                                // REFCORR325 (#948): Size:end-bridged Divalign:end before suppressed Size.
                                $supPrev2 = isset($this->wiki->tokens[$tokId[$supLast - 2]])
                                    ? $this->wiki->tokens[$tokId[$supLast - 2]] : null;
                                if ($supPrev2 !== null && $supPrev2[0] === 'Divalign'
                                    && isset($supPrev2[1]['type']) && $supPrev2[1]['type'] === 'end'
                                    && preg_match('/\A\n[ \t]*\z/', substr($src, $tokEnd[$supLast - 2], $tokStart[$supLast - 1] - $tokEnd[$supLast - 2])) === 1) {
                                    $supAfterDivalignEnd = true;
                                }
                            }
                        }
                        if ($supTok !== null && $supTok[0] === 'Size'
                            && isset($supTok[1]['type']) && $supTok[1]['type'] === 'suppressed'
                            && isset($supTok[1]['size'])
                            && $supAfterDivalignEnd) {
                            $supAfter = substr($src, $fullPos + $fullLen, 200);
                            if (preg_match('/\A' . $delimQuoted . '(\d+)' . $delimQuoted . '/', $supAfter, $cm)) {
                                $colTok = isset($this->wiki->tokens[(int)$cm[1]])
                                    ? $this->wiki->tokens[(int)$cm[1]] : null;
                                if ($colTok !== null && $colTok[0] === 'Collapsible'
                                    && isset($colTok[1]['type']) && $colTok[1]['type'] === 'start') {
                                    $sStart = $this->wiki->addToken('Size', array('type' => 'start', 'size' => $supTok[1]['size']));
                                    $sEnd = $this->wiki->addToken('Size', array('type' => 'end'));
                                    $br = $this->wiki->addToken($this->rule, array(), false, "
")
                                        . $this->wiki->addToken($this->rule, array(), false, "
");
                                    $leadOut .= substr($src, $cursor, $fullPos - $cursor) . $sStart . $br . $sEnd . $m[0][0];
                                    $cursor = $fullPos + $fullLen;
                                    $search = $cursor;
                                    continue;
                                }
                            }
                        }
                    }
                    $search = $fullPos + $fullLen;
                    continue;
                }

                $topIdx = $inlineDepth - 1;
                $scopeFrame = &$inlineStack[$topIdx];
                $scopePi = $scopeFrame['pi'];
                $looseScopeTokenId = $scopeFrame['tid'];
                $scopeTok = isset($this->wiki->tokens[$looseScopeTokenId])
                    ? $this->wiki->tokens[$looseScopeTokenId] : null;

                if (!$scopeFrame['leadChecked']) {
                    $scopeFrame['leadChecked'] = true;
                    $scopeAfterBlockEnd = false;
                    $scopePrevBlockRule = null;
                    if ($scopePi > 0) {
                        $scopeStartPos = $tokStart[$scopePi];
                        $prevEndPos = $tokEnd[$scopePi - 1];
                        $scopeBetween = substr($src, $prevEndPos, $scopeStartPos - $prevEndPos);
                        $scopePrevTok = isset($this->wiki->tokens[$tokId[$scopePi - 1]])
                            ? $this->wiki->tokens[$tokId[$scopePi - 1]] : null;
                        $scopeAfterBlockEnd = $scopePrevTok !== null
                            && preg_match('/\A\n[ \t]*\z/', $scopeBetween) === 1
                            && isset($scopePrevTok[1]['type']) && $scopePrevTok[1]['type'] === 'end'
                            && isset($blockLeadRules[$scopePrevTok[0]]);
                        if ($scopeAfterBlockEnd) {
                            $scopePrevBlockRule = $scopePrevTok[0];
                        } elseif ($scopeTok !== null && isset($inlineScopeRules[$scopeTok[0]])) {
                            // REFCORR324 (#946): nested [[size]]/[[span]] openers separated
                            // only by single newlines inherit an enclosing Divalign:end lead.
                            $walkPi = $scopePi;
                            while ($walkPi > 0) {
                                $wBetween = substr($src, $tokEnd[$walkPi - 1], $tokStart[$walkPi] - $tokEnd[$walkPi - 1]);
                                $wPrev = isset($this->wiki->tokens[$tokId[$walkPi - 1]])
                                    ? $this->wiki->tokens[$tokId[$walkPi - 1]] : null;
                                if ($wPrev === null || preg_match('/\A\n[ \t]*\z/', $wBetween) !== 1
                                    || !isset($wPrev[1]['type'])) {
                                    break;
                                }
                                if (isset($spanSizeRules[$wPrev[0]]) && $wPrev[1]['type'] === 'start') {
                                    $walkPi--;
                                    continue;
                                }
                                if ($wPrev[0] === 'Divalign' && $wPrev[1]['type'] === 'end') {
                                    $scopeAfterBlockEnd = true;
                                    $scopePrevBlockRule = 'Divalign';
                                }
                                break;
                            }
                        }
                    }
                    if (!$scopeAfterBlockEnd) {
                        $looseLeadRule = $this->_inlineScopeBlockLeadRule(
                            $src, $tokStart, $tokEnd, $tokId, $scopePi);
                        if ($looseLeadRule !== null) {
                            $scopeAfterBlockEnd = true;
                            $scopePrevBlockRule = $looseLeadRule;
                        }
                    }
                    $scopeFrame['afterBlockEnd'] = $scopeAfterBlockEnd;
                    $scopeFrame['prevBlockRule'] = $scopePrevBlockRule;
                }
                $scopeAfterBlockEnd = $scopeFrame['afterBlockEnd'];
                $scopePrevBlockRule = $scopeFrame['prevBlockRule'];

                $lastIndex = $tokCursor - 1;
                $edgeAtFullPos = ($lastIndex >= 0 && $tokEnd[$lastIndex] === $fullPos);
                $edgeTok = ($edgeAtFullPos && isset($this->wiki->tokens[$tokId[$lastIndex]]))
                    ? $this->wiki->tokens[$tokId[$lastIndex]] : null;

                $directInlineLead = false;
                $directLeadAfterDivalignEnd = false;
                if ($edgeTok !== null
                    && isset($inlineScopeRules[$edgeTok[0]])
                    && isset($edgeTok[1]['type']) && $edgeTok[1]['type'] === 'start') {
                    $edgeIsSpanSize = isset($spanSizeRules[$edgeTok[0]]);
                    if ($lastIndex > 0) {
                        $inlineStartPos = $tokStart[$lastIndex];
                        $prevEndPos = $tokEnd[$lastIndex - 1];
                        $between = substr($src, $prevEndPos, $inlineStartPos - $prevEndPos);
                        $prevTok = isset($this->wiki->tokens[$tokId[$lastIndex - 1]])
                            ? $this->wiki->tokens[$tokId[$lastIndex - 1]] : null;
                        if ($prevTok !== null
                            && preg_match('/\A\n[ \t]*\z/', $between) === 1
                            && isset($prevTok[1]['type']) && $prevTok[1]['type'] === 'end'
                            && (($edgeIsSpanSize && isset($blockLeadRules[$prevTok[0]]))
                                || (!$edgeIsSpanSize && $prevTok[0] === 'Divalign'))) {
                            $directInlineLead = true;
                            if ($prevTok[0] === 'Divalign') {
                                $directLeadAfterDivalignEnd = true;
                            }
                        } elseif ($scopeAfterBlockEnd && $scopePrevBlockRule === 'Divalign'
                            && $prevTok !== null
                            && preg_match('/\A\n[ \t]*\z/', $between) === 1
                            && isset($spanSizeRules[$prevTok[0]])
                            && isset($prevTok[1]['type']) && $prevTok[1]['type'] === 'start') {
                            // REFCORR324 (#946) + REFCORR325 (#948): nested [[size]]/[[span]]/[[a]]
                            // inside [[size]]/[[span]] after Divalign:end.
                            $directInlineLead = true;
                            $directLeadAfterDivalignEnd = true;
                        } elseif ($edgeIsSpanSize && $prevTok !== null
                            && preg_match('/\A\n[ \t]*\z/', $between) === 1
                            && $prevTok[0] === 'Size'
                            && isset($prevTok[1]['type']) && $prevTok[1]['type'] === 'end'
                            && $lastIndex > 1) {
                            // REFCORR243 (#646) + REFCORR325 (#948): [[size]] wrapping [[=]]...[[/=]]
                            // followed by [[span]]/[[size]] has Size:end between Divalign:end
                            // and the new Span/Size opener.
                            $prev2Tok = isset($this->wiki->tokens[$tokId[$lastIndex - 2]])
                                ? $this->wiki->tokens[$tokId[$lastIndex - 2]] : null;
                            $between2 = substr($src, $tokEnd[$lastIndex - 2], $tokStart[$lastIndex - 1] - $tokEnd[$lastIndex - 2]);
                            if ($prev2Tok !== null
                                && $prev2Tok[0] === 'Divalign'
                                && isset($prev2Tok[1]['type']) && $prev2Tok[1]['type'] === 'end'
                                && preg_match('/\A\n[ \t]*\z/', $between2) === 1) {
                                $directInlineLead = true;
                                $directLeadAfterDivalignEnd = true;
                            }
                        }
                        if ($directInlineLead) {
                            $openerEnd = $tokEnd[$lastIndex];
                            if (preg_match('/\A\s*' . $delimQuoted . '(\d+)' . $delimQuoted . '/',
                                substr($src, $openerEnd, 200), $bm)) {
                                $bodyTok = isset($this->wiki->tokens[(int)$bm[1]])
                                    ? $this->wiki->tokens[(int)$bm[1]] : null;
                                if ($bodyTok !== null && $bodyTok[0] === 'Blockquote' && !$directLeadAfterDivalignEnd) {
                                    $directInlineLead = false;
                                }
                            }
                        }
                    }
                }

                $afterPos = $fullPos + $fullLen;
                $after = substr($src, $afterPos, 300);
                $beforeHoriz = false;
                $hm = null;
                if (preg_match('/^\s*' . $delimQuoted . '(\d+)' . $delimQuoted . '/', $after, $hm)) {
                    $horizTok = isset($this->wiki->tokens[(int)$hm[1]])
                        ? $this->wiki->tokens[(int)$hm[1]] : null;
                    $beforeHoriz = $horizTok !== null && $horizTok[0] === 'Horiz';
                }

                $scopeHasPriorHoriz = ($lastHorizPi > $scopePi);
                $scopeHasContentParagraphBreak = ($scopeTok !== null
                    && !empty($scopeTok[1]['loose_scope_content_breaks']));
                $looseScopeContentBreaks = false;
                if ($scopeAfterBlockEnd && !$directInlineLead && !$scopeHasContentParagraphBreak
                    && $scopeTok !== null && $scopePrevBlockRule === 'Divalign'
                    && !$scopeHasPriorHoriz && !($lastBlockStartPi > $scopePi)) {
                    if (!$scopeFrame['hasOrdinaryInlineLine']) {
                        $chunkStart = $scopeFrame['ordinaryInlineScanPos'];
                        if ($chunkStart < $fullPos) {
                            $chunk = substr($src, $chunkStart, $fullPos - $chunkStart);
                            $chunkText = preg_replace($placeholder, '', $chunk);
                            foreach (preg_split('/\r\n|\r|\n/', $chunkText) as $sinceLine) {
                                $lineText = trim($sinceLine);
                                if ($lineText !== '' && preg_match('/^(?:[*#] |=|\+|>|:|\|\|)/', $lineText) !== 1) {
                                    $scopeFrame['hasOrdinaryInlineLine'] = true;
                                    break;
                                }
                            }
                            $scopeFrame['ordinaryInlineScanPos'] = $fullPos;
                        }
                    }
                    $looseScopeContentBreaks = $scopeFrame['hasOrdinaryInlineLine'];
                }

                $endsAfterWhitespaceOnlyLine = ($fullPos >= 3 && substr($src, $fullPos - 3, 3) === "\xE3\x80\x80")
                    || ($fullPos >= 1 && (
                        $src[$fullPos - 1] === ' ' || $src[$fullPos - 1] === "\t"
                        || $src[$fullPos - 1] === "\r" || $src[$fullPos - 1] === "\n"
                    ));
                $horizNeedsLooseScopeBreaks = !$directInlineLead
                    && $beforeHoriz && $scopeAfterBlockEnd && $scopePrevBlockRule === 'Divalign'
                    && $scopeTok !== null && isset($spanSizeRules[$scopeTok[0]])
                    && !$scopeHasPriorHoriz
                    && !$scopeHasContentParagraphBreak && !$endsAfterWhitespaceOnlyLine;

                $directBeforeBlockedHoriz = false;
                if ($directInlineLead && $beforeHoriz && !$directLeadAfterDivalignEnd
                    && preg_match_all($placeholder, $after, $directRestTokens, PREG_OFFSET_CAPTURE)) {
                    $directScanDepth = 1;
                    foreach ($directRestTokens[1] as $directTid) {
                        $directTok = isset($this->wiki->tokens[(int)$directTid[0]])
                            ? $this->wiki->tokens[(int)$directTid[0]] : null;
                        if ($directTok === null || !isset($directTok[1]['type'])) {
                            continue;
                        }
                        if (isset($inlineScopeRules[$directTok[0]])) {
                            if ($directTok[1]['type'] === 'start') {
                                $directScanDepth++;
                            } elseif ($directTok[1]['type'] === 'end') {
                                $directScanDepth--;
                                if ($directScanDepth === 0) {
                                    break;
                                }
                            }
                        }
                        if ($directScanDepth > 0
                            && ($directTok[0] === 'Center' || $directTok[0] === 'Divalign')
                            && ($directTok[1]['type'] === 'start'
                                || substr($directTok[1]['type'], -6) === '_start')) {
                            $directBeforeBlockedHoriz = true;
                            break;
                        }
                    }
                }
                $directInlineLeadForBreaks = $directInlineLead && !$directBeforeBlockedHoriz;

                $scopeCrossedEnclosingBlockEnd = ($scopeFrame['minBlockBalance'] < $scopeFrame['blockBalance0']);
                $scopeOpenedInsideContainer = $scopeFrame['openedInsideContainer'];

                $divalignLeadingBreaks = false;
                $isDivalignStartEdge = ($edgeTok !== null && $edgeTok[0] === 'Divalign'
                    && isset($edgeTok[1]['type']) && $edgeTok[1]['type'] === 'start');
                $isCenterDivalignStart = $isDivalignStartEdge
                    && isset($edgeTok[1]['align']) && $edgeTok[1]['align'] === 'center';
                if ($scopeTok !== null && isset($spanSizeRules[$scopeTok[0]])
                    && ($isCenterDivalignStart
                        || ($isDivalignStartEdge && $scopeAfterBlockEnd && $scopePrevBlockRule === 'Divalign'))) {
                    $divalignLeadingBreaks = true;
                    if ($scopeTok !== null) {
                        $alreadySupplied = !empty($scopeTok[1]['loose_scope_content_breaks']);
                        if ($alreadySupplied) {
                            $divalignLeadingBreaks = false;
                        } else {
                            $scopeTokenEnd = $tokEnd[$scopePi];
                            $edgeTokenStart = $tokStart[$lastIndex];
                            $beforeEdge = substr($src, $scopeTokenEnd, $edgeTokenStart - $scopeTokenEnd);
                            $beforeEdgeText = preg_replace($placeholder, '', $beforeEdge);
                            $hasOrdinaryText = false;
                            foreach (preg_split('/\r\n|\r|\n/', $beforeEdgeText) as $beforeLine) {
                                if (trim($beforeLine) !== '') {
                                    $hasOrdinaryText = true;
                                    break;
                                }
                            }
                            $hasBlockquote = false;
                            $scopeHasHorizBeforeEdge = false;
                            for ($bi = $scopePi + 1; $bi < $lastIndex; $bi++) {
                                $btok = isset($this->wiki->tokens[$tokId[$bi]])
                                    ? $this->wiki->tokens[$tokId[$bi]] : null;
                                if ($btok !== null) {
                                    if ($btok[0] === 'Blockquote') {
                                        $hasBlockquote = true;
                                    } elseif ($btok[0] === 'Horiz') {
                                        $scopeHasHorizBeforeEdge = true;
                                    } elseif (($btok[0] === 'Anchor' && isset($btok[1]['name']))
                                        || in_array($btok[0], array(
                                            'Freelink', 'Wikilink', 'Url', 'Interwiki', 'Image',
                                            'Footnote', 'Bibcite', 'Eref', 'Mathinline', 'User',
                                        ), true)) {
                                        // REFCORR238 (#626): self-contained inline tokens (such as
                                        // named [[# anchor]] or [[[wikilink]]]) occupy a real inline
                                        // line before [[=]] just like ordinary text, so Paragraph
                                        // already wraps the leading run in <p>...</p> and Stage 2
                                        // Tidy supplies the two <br /> elements.
                                        $hasOrdinaryText = true;
                                    }
                                }
                            }
                            $singleNlAfterDivalignEnd = $scopeAfterBlockEnd
                                && $scopePrevBlockRule === 'Divalign'
                                && !$hasOrdinaryText && !$hasBlockquote
                                && preg_match('/\A\s*\z/', $beforeEdgeText) === 1
                                && substr_count($beforeEdgeText, "\n") === 1;
                            $alreadySupplied = !$singleNlAfterDivalignEnd
                                && !$hasOrdinaryText && !$hasBlockquote
                                && preg_match('/\A\s*\z/', $beforeEdgeText) === 1
                                && substr_count($beforeEdgeText, "\n") === 1;
                            if (!$isCenterDivalignStart && !$singleNlAfterDivalignEnd) {
                                $alreadySupplied = true;
                            }

                            $hasPriorInlineParagraphBreak = false;
                            $scopeSegmentText = preg_replace($placeholder, 'X', $beforeEdge);
                            $sawOrdinarySegmentLine = false;
                            $pendingSegmentBlank = false;
                            foreach (preg_split('/\r\n|\r|\n/', $scopeSegmentText) as $segmentLine) {
                                $segmentLineText = trim($segmentLine);
                                if ($segmentLineText === '') {
                                    if ($sawOrdinarySegmentLine) {
                                        $pendingSegmentBlank = true;
                                    }
                                    continue;
                                }
                                if (preg_match('/^(?:[*#=+>]|:|\|\|)/', $segmentLineText) !== 1) {
                                    if ($pendingSegmentBlank && $sawOrdinarySegmentLine) {
                                        $hasPriorInlineParagraphBreak = true;
                                        break;
                                    }
                                    $sawOrdinarySegmentLine = true;
                                }
                            }
                            $divalignLeadingBreaks = !$alreadySupplied && !$scopeCrossedEnclosingBlockEnd
                                && !((!$scopeAfterBlockEnd || $scopeOpenedInsideContainer) && $hasOrdinaryText)
                                && !($hasPriorInlineParagraphBreak && !$scopeHasHorizBeforeEdge);
                        }
                    }
                }

                $divalignSegmentBreaks = false;
                $divalignSegmentConsume = false;
                $divalignSegmentEndPos = null;
                if ($scopeTok !== null) {
                    $targetDepth = $scopeFrame['baseDivalignDepth'] + 1;
                    if (isset($lastCenterDivalignEndByDepth[$targetDepth])
                        && $lastCenterDivalignEndByDepth[$targetDepth][0] > $scopePi) {
                        $lastNestedDivalignEndPos = $lastCenterDivalignEndByDepth[$targetDepth][1];
                        $lastNestedDivalignEndTokenEnd = $lastCenterDivalignEndByDepth[$targetDepth][2];
                        if (!isset($scopeTok[1]['loose_scope_divalign_segment'])
                            || $scopeTok[1]['loose_scope_divalign_segment'] !== $lastNestedDivalignEndPos) {
                            $divalignSegmentConsume = true;
                            $divalignSegmentEndPos = $lastNestedDivalignEndPos;
                            $sinceBlockEnd = substr($src, $lastNestedDivalignEndTokenEnd,
                                $fullPos - $lastNestedDivalignEndTokenEnd);
                            // REFCORR243 (#643): strip pipe-table spans so text inside
                            // Table cells after Divalign:end does not trigger spurious
                            // segment <br /><br /> after </table>.
                            $sinceNoTable = $sinceBlockEnd;
                            if (preg_match_all($placeholder, $sinceBlockEnd, $stms, PREG_OFFSET_CAPTURE)) {
                                $tblDepth = 0;
                                $tblStartOff = 0;
                                $rebuilt = '';
                                $stCursor = 0;
                                foreach ($stms[0] as $sti => $stWhole) {
                                    $stTok = isset($this->wiki->tokens[(int)$stms[1][$sti][0]])
                                        ? $this->wiki->tokens[(int)$stms[1][$sti][0]] : null;
                                    if ($stTok !== null && $stTok[0] === 'Table' && isset($stTok[1]['type'])) {
                                        if ($stTok[1]['type'] === 'table_start') {
                                            if ($tblDepth === 0) {
                                                $rebuilt .= substr($sinceBlockEnd, $stCursor, $stWhole[1] - $stCursor);
                                                $tblStartOff = $stWhole[1];
                                            }
                                            $tblDepth++;
                                        } elseif ($stTok[1]['type'] === 'table_end' && $tblDepth > 0) {
                                            $tblDepth--;
                                            if ($tblDepth === 0) {
                                                $stCursor = $stWhole[1] + strlen($stWhole[0]);
                                            }
                                        }
                                    }
                                }
                                if ($tblDepth === 0) {
                                    $sinceNoTable = $rebuilt . substr($sinceBlockEnd, $stCursor);
                                } else {
                                    $sinceNoTable = $rebuilt;
                                }
                            }
                            $sinceText = preg_replace($placeholder, '', $sinceNoTable);
                            foreach (preg_split('/\r\n|\r|\n/', $sinceText) as $sinceLine) {
                                $lineText = trim($sinceLine);
                                if ($lineText !== '' && preg_match('/^(?:[*#] |=|\+|>|:|\|\|)/', $lineText) !== 1) {
                                    $divalignSegmentBreaks = !$scopeCrossedEnclosingBlockEnd;
                                    break;
                                }
                            }
                        }
                    }
                }
                if ($divalignSegmentConsume) {
                    $this->wiki->tokens[$looseScopeTokenId][1]['loose_scope_divalign_segment'] = $divalignSegmentEndPos;
                }

                $replacement = null;
                if ($directInlineLeadForBreaks || $horizNeedsLooseScopeBreaks
                    || $looseScopeContentBreaks || $divalignLeadingBreaks || $divalignSegmentBreaks) {
                    $crossesEnclosingBlockEnd = false;
                    $scanAnchor = ($looseScopeContentBreaks
                        || ($scopeTok !== null && $scopeTok[0] === 'Anchor'));
                    $nestedBlockDepth = $blockBalance - $scopeFrame['minBlockBalance'];

                    $afterTokIdx = $tokCursor;
                    while ($afterTokIdx < $numTokens && $tokStart[$afterTokIdx] < $afterPos) {
                        $afterTokIdx++;
                    }
                    $scanDepth = 1;
                    for ($ri = $afterTokIdx; $ri < $numTokens; $ri++) {
                        $rtok = isset($this->wiki->tokens[$tokId[$ri]])
                            ? $this->wiki->tokens[$tokId[$ri]] : null;
                        if ($rtok === null || !isset($rtok[1]['type'])) {
                            continue;
                        }
                        $rRule = $rtok[0];
                        $rType = $rtok[1]['type'];
                        if (isset($spanSizeRules[$rRule]) || ($scanAnchor && $rRule === 'Anchor')) {
                            if ($rType === 'start') {
                                $scanDepth++;
                            } elseif ($rType === 'end') {
                                $scanDepth--;
                                if ($scanDepth === 0) {
                                    break;
                                }
                            }
                        }
                        if ($scanDepth > 0 && isset($enclosingBlockRules[$rRule])) {
                            if ($rType === 'start') {
                                $nestedBlockDepth++;
                            } elseif ($rType === 'end') {
                                if ($nestedBlockDepth > 0) {
                                    $nestedBlockDepth--;
                                } else {
                                    $crossesEnclosingBlockEnd = true;
                                    break;
                                }
                            }
                        }
                    }

                    $beforeCollapsible = $crossesEnclosingBlockEnd;
                    $beforeCenteredDivalign = false;
                    $scanOffset = 0;
                    while (preg_match($placeholder, $after, $nm, PREG_OFFSET_CAPTURE, $scanOffset)) {
                        if ($nm[0][1] !== $scanOffset) {
                            break;
                        }
                        $nextTok = isset($this->wiki->tokens[(int)$nm[1][0]])
                            ? $this->wiki->tokens[(int)$nm[1][0]] : null;
                        if ($nextTok !== null && isset($nextBlockStartRules[$nextTok[0]])
                            && isset($nextTok[1]['type']) && $nextTok[1]['type'] === 'start') {
                            $beforeCollapsible = true;
                            $beforeCenteredDivalign = $nextTok[0] === 'Divalign'
                                && isset($nextTok[1]['align']) && $nextTok[1]['align'] === 'center';
                            break;
                        }
                        if ($nextTok === null || $nextTok[0] !== 'Paragraph') {
                            break;
                        }
                        $scanOffset += strlen($nm[0][0]);
                    }
                    if (($beforeCenteredDivalign && $divalignSegmentBreaks)
                        || (!$crossesEnclosingBlockEnd
                            && ($directLeadAfterDivalignEnd
                                || ($looseScopeContentBreaks && $scopeAfterBlockEnd && $scopePrevBlockRule === 'Divalign'))
                            && isset($nextTok) && $nextTok !== null
                            && ($nextTok[0] === 'Div' || $nextTok[0] === 'Collapsible' || $nextTok[0] === 'Tableadv'))) {
                        $beforeCollapsible = false;
                    }
                    if ($directInlineLeadForBreaks || $looseScopeContentBreaks) {
                        $this->wiki->tokens[$looseScopeTokenId][1]['loose_scope_content_breaks'] = true;
                    }
                    if (!$beforeCollapsible) {
                        if ($horizNeedsLooseScopeBreaks) {
                            $this->wiki->tokens[(int)$hm[1]][1]['loose_scope_breaks'] = true;
                        } else {
                            $breaks = '';
                            for ($i = 0; $i < min($fullLen, 2); $i++) {
                                $breaks .= $this->wiki->addToken($this->rule, array(), false, "\n");
                            }
                            $replacement = $breaks . $m[0][0];
                        }
                    }
                }
                unset($scopeFrame);

                if ($replacement !== null) {
                    $leadOut .= substr($src, $cursor, $fullPos - $cursor) . $replacement;
                    $cursor = $afterPos;
                }
                $search = $afterPos;
            }
            if ($cursor > 0) {
                $src = $leadOut . substr($src, $cursor);
                $this->wiki->source = $src;
            }
        }

        if (!preg_match_all($this->regex, $src, $ms, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            return;
        }
        $out = '';
        $last = 0;
        foreach ($ms as $m) {
            $off = $m[0][1];
            $out .= substr($src, $last, $off - $last);
            $end = $off + strlen($m[0][0]);
            // REFCORR19 F4(b): a scored-div ([[div_]]) component body is
            // re-inserted into the source stream by the Div parse rule, so
            // the newlines that merely indent its block closers reach this
            // rule and are served as breaks. Live closes those divs with no
            // <br> at all (fragment:scp-7943-1 top-box, firsthand raw HTML).
            // An authored line break between two text lines (foo\nbar) is
            // still served, so only a newline whose next non-whitespace
            // item is a block-closing token is absorbed.
            if ($this->_beforeBlockClose($src, $end)) {
                // Consume the LF as indentation, not as a break: leaving it
                // in the stream makes the later Paragraph rule wrap the
                // following div closer in a spurious <p>.
                $out .= $m[1][0];
            } elseif ($this->_afterExplicitItemBeforeBlock($src, $off, strlen($m[0][0]))) {
                $out .= $m[1][0];
            } elseif ($this->_afterBlockBeforeExplicitItemEnd($src, $off, strlen($m[0][0]))) {
                $out .= $m[1][0];
            } elseif ($this->_betweenBlocks($src, $off, strlen($m[0][0]))) {
                $out .= $m[0][0];
            } else {
                $out .= $this->process(array($m[0][0], $m[1][0]));
                if ($this->_afterDivalignSpanEndBeforeScoredBlock($src, $off, $end)) {
                    $out .= "\n\n";
                }
            }
            $last = $off + strlen($m[0][0]);
        }
        $this->wiki->source = $out . substr($src, $last);
    }

    /**
     * REFCORR241 (#637): when an unscored [[span]] closing after a Divalign:end
     * is followed on the next line by a scored [[span_]] wrapping a block
     * ([[footnoteblock]] or [[bibliography]]), Paragraph's Divalign:end+Span:end
     * <p> wrapper would otherwise cross into the scored span's first block item
     * and emit spurious trailing <br /> tags via Stage 2 Tidy. Emit a paragraph
     * break after the <br /> so <p> closes before the scored span.
     */
    private function _afterDivalignSpanEndBeforeScoredBlock($src, $off, $end)
    {
        $delim = $this->wiki->delim;
        $q = preg_quote($delim, '/');
        if (!preg_match('/\G' . $q . '(\d+)' . $q . $q . '(\d+)' . $q . '/', $src, $nm, 0, $end)) {
            return false;
        }
        $t1 = isset($this->wiki->tokens[(int)$nm[1]]) ? $this->wiki->tokens[(int)$nm[1]] : null;
        $t2 = isset($this->wiki->tokens[(int)$nm[2]]) ? $this->wiki->tokens[(int)$nm[2]] : null;
        if ($t1 === null || $t2 === null) {
            return false;
        }
        if ($t1[0] !== 'Span' || empty($t1[1]['scored'])
            || !isset($t1[1]['type']) || $t1[1]['type'] !== 'start') {
            return false;
        }
        if (($t2[0] !== 'Footnoteblock' && $t2[0] !== 'Bibliography' && $t2[0] !== 'Note')
            || !isset($t2[1]['type']) || $t2[1]['type'] !== 'start') {
            return false;
        }
        $runStart = strrpos(substr($src, 0, $end), "\n\n");
        $prefix = ($runStart === false) ? substr($src, 0, $end) : substr($src, $runStart + 2, $end - ($runStart + 2));
        if (!preg_match_all('/' . $q . '(\d+)' . $q . '/', $prefix, $pm)) {
            return false;
        }
        $hasDivalignEnd = false;
        $hasSpanEnd = false;
        foreach ($pm[1] as $tidStr) {
            $pt = isset($this->wiki->tokens[(int)$tidStr]) ? $this->wiki->tokens[(int)$tidStr] : null;
            if ($pt === null || !isset($pt[1]['type'])) {
                continue;
            }
            if ($pt[0] === 'Divalign' && $pt[1]['type'] === 'end') {
                $hasDivalignEnd = true;
            } elseif ($pt[0] === 'Span' && $pt[1]['type'] === 'end') {
                $hasSpanEnd = true;
            }
        }
        return $hasDivalignEnd && $hasSpanEnd;
    }

    private function _insertDivalignSegmentBreaks($src)
    {
        $delim = preg_quote($this->wiki->delim, '/');
        if (!preg_match_all('/' . $delim . '(\d+)' . $delim . '/', $src, $ms, PREG_OFFSET_CAPTURE)) {
            return $src;
        }
        static $enclosingBlockRules = array(
            'Div' => true, 'Collapsible' => true,
            'Footnoteitem' => true, 'Footnoteblock' => true,
        );
        $divaligns = array();
        $blockBalance = 0;
        $inlineOpen = array();
        $insertAt = array();
        foreach ($ms[0] as $i => $wholem) {
            $id = (int)$ms[1][$i][0];
            $tok = isset($this->wiki->tokens[$id]) ? $this->wiki->tokens[$id] : null;
            if ($tok === null || !isset($tok[1]['type'])) {
                continue;
            }
            $rule = $tok[0];
            $type = $tok[1]['type'];
            $pos = $wholem[1];
            $endPos = $pos + strlen($wholem[0]);
            if (isset($enclosingBlockRules[$rule])) {
                if ($type === 'start') {
                    $blockBalance++;
                } elseif ($type === 'end') {
                    $blockBalance--;
                    foreach ($inlineOpen as $openId => $open) {
                        if ($blockBalance < $open['block_balance0']) {
                            $inlineOpen[$openId]['crossed_enclosing_block'] = true;
                        }
                    }
                }
                continue;
            }
            if (($rule === 'Span' || $rule === 'Size') && $type === 'start') {
                $inlineOpen[$id] = array(
                    'rule' => $rule,
                    'base_depth' => count($divaligns),
                    'block_balance0' => $blockBalance,
                    'crossed_enclosing_block' => false,
                    'segmented' => false,
                );
                continue;
            }
            if (($rule === 'Span' || $rule === 'Size') && $type === 'end') {
                foreach (array_reverse(array_keys($inlineOpen), true) as $openId) {
                    if ($inlineOpen[$openId]['rule'] === $rule) {
                        unset($inlineOpen[$openId]);
                        break;
                    }
                }
                continue;
            }
            if ($rule !== 'Divalign') {
                continue;
            }
            if ($type === 'start') {
                $align = isset($tok[1]['align']) ? $tok[1]['align'] : '';
                if ($align === 'center' && !$this->_divalignStartHasInlineLead($src, $pos)) {
                    foreach ($inlineOpen as $open) {
                        if (!empty($open['segmented']) && empty($open['crossed_enclosing_block'])) {
                            $insertAt[$endPos] = true;
                            break;
                        }
                    }
                }
                $divaligns[] = $align;
                continue;
            }
            if ($type === 'end' && count($divaligns) > 0) {
                $align = array_pop($divaligns);
                if ($align === 'center') {
                    foreach ($inlineOpen as $openId => $open) {
                        if (empty($open['crossed_enclosing_block'])) {
                            $inlineOpen[$openId]['segmented'] = true;
                        }
                    }
                }
            }
        }
        if (empty($insertAt)) {
            return $src;
        }
        $positions = array_keys($insertAt);
        rsort($positions);
        $breaksByPos = array();
        foreach ($positions as $pos) {
            $breaks = '';
            for ($i = 0; $i < 2; $i++) {
                $breaks .= $this->wiki->addToken($this->rule, array(), false, "\n");
            }
            $breaksByPos[$pos] = $breaks;
        }
        sort($positions);
        $out = '';
        $last = 0;
        foreach ($positions as $pos) {
            $out .= substr($src, $last, $pos - $last) . $breaksByPos[$pos];
            $last = $pos;
        }
        return $out . substr($src, $last);
    }

    private function _divalignStartHasInlineLead($src, $pos)
    {
        if ($pos <= 0 || $src[$pos - 1] !== "\n") {
            return false;
        }
        $prevEnd = $pos - 1;
        if ($prevEnd <= 0 || $src[$prevEnd - 1] === "\n") {
            return false;
        }
        $lastNl = strrpos($src, "\n", $prevEnd - strlen($src) - 1);
        $lineStart = ($lastNl === false) ? 0 : $lastNl + 1;
        $line = substr($src, $lineStart, $prevEnd - $lineStart);
        $quoted = preg_quote($this->wiki->delim, '/');
        $literal = preg_replace('/' . $quoted . '\d+' . $quoted . '/', '', $line);
        return trim($literal) !== '';
    }

    private function _inlineScopeBlockLeadRule($src, $tokStart, $tokEnd, $tokId, $scopePi)
    {
        if ($scopePi <= 0) {
            return null;
        }
        $scopeStart = $tokStart[$scopePi];
        $scanPos = $scopeStart;
        $insideClosedInline = false;
        for ($pi = $scopePi - 1; $pi >= 0; $pi--) {
            $tStart = $tokStart[$pi];
            $tEnd = $tokEnd[$pi];
            if ($tEnd > $scanPos) {
                continue;
            }
            $between = substr($src, $tEnd, $scanPos - $tEnd);
            if (trim($between) !== '' && !$insideClosedInline) {
                return null;
            }
            $tok = isset($this->wiki->tokens[$tokId[$pi]])
                ? $this->wiki->tokens[$tokId[$pi]] : null;
            if ($tok === null) {
                return null;
            }
            if ($tok[0] === 'Raw' && isset($tok[1]['text']) && $tok[1]['text'] === '') {
                $insideClosedInline = true;
                $scanPos = $tStart;
                continue;
            }
            if ($tok[0] === 'Newline' && trim($between) === '') {
                $scanPos = $tStart;
                continue;
            }
            if (!isset($tok[1]['type'])) {
                return null;
            }
            $type = $tok[1]['type'];
            if (in_array($tok[0], array('Div', 'Divalign', 'Center', 'Horiz', 'Table', 'Tableadv'), true)) {
                if ($type === 'end'
                    && (preg_match('/\A\n[ \t]*\z/', $between) === 1
                        || ($insideClosedInline && preg_match('/\A(?:\n[ \t]*)?\z/', $between) === 1))) {
                    return $tok[0];
                }
                return null;
            }
            if (in_array($tok[0], array('Span', 'Size', 'Anchor'), true)) {
                if ($type === 'end' && preg_match('/\A(?:\n[ \t]*)?\z/', $between) === 1) {
                    $insideClosedInline = true;
                    $scanPos = $tStart;
                    continue;
                }
                if ($type === 'start' && $insideClosedInline) {
                    $insideClosedInline = false;
                    $scanPos = $tStart;
                    continue;
                }
                return null;
            }
            return null;
        }
        return null;
    }

    private function _blockSkipList()
    {
        // L1e: this was a function-static cache, so the first Text_Wiki
        // instance in a process dictated the result for every later
        // instance with a different Paragraph 'skip' conf (proven by
        // conformance/l1e-untested-surfaces/blockskiplist_driver.php).
        // loadParseObj early-returns once loaded, so resolving per call
        // is cheap and always reflects this instance's conf.
        $this->wiki->loadParseObj('Paragraph');
        $skip = array();
        if (isset($this->wiki->parseObj['Paragraph'])
            && is_object($this->wiki->parseObj['Paragraph'])) {
            $skip = $this->wiki->parseObj['Paragraph']->getConf('skip', array());
        }
        return $skip;
    }

    private function _tokenRuleAt($src, $pos, $forward)
    {
        $delim = $this->wiki->delim;
        $n = strlen($src);
        if ($forward) {
            if ($pos >= $n || $src[$pos] !== $delim) {
                return null;
            }
            $end = strpos($src, $delim, $pos + 1);
            if ($end === false) {
                return null;
            }
            $id = substr($src, $pos + 1, $end - $pos - 1);
        } else {
            if ($pos <= 0 || $pos >= $n || $src[$pos] !== $delim) {
                return null;
            }
            $start = strrpos($src, $delim, $pos - $n - 1);
            if ($start === false) {
                return null;
            }
            $id = substr($src, $start + 1, $pos - $start - 1);
        }
        if (!ctype_digit($id)) {
            return null;
        }
        $tok = isset($this->wiki->tokens[(int)$id]) ? $this->wiki->tokens[(int)$id] : null;
        return $tok === null ? null : strtolower($tok[0]);
    }

    /**
     * REFCORR19 F4(b): return the full token whose delimiter begins at or
     * after $pos (skipping only horizontal whitespace), or null. Unlike
     * _tokenRuleAt() this does not require the character immediately before
     * the newline to be a delimiter: in a scored-div body the preceding
     * character is authored text ("7943"), which is exactly the leaking
     * shape.
     */
    private function _nextBlockToken($src, $pos)
    {
        $delim = $this->wiki->delim;
        $n = strlen($src);
        while ($pos < $n && ($src[$pos] === ' ' || $src[$pos] === "\t" || $src[$pos] === "\r")) {
            $pos++;
        }
        if ($pos >= $n || $src[$pos] !== $delim) {
            return null;
        }
        $end = strpos($src, $delim, $pos + 1);
        if ($end === false) {
            return null;
        }
        $id = substr($src, $pos + 1, $end - $pos - 1);
        if (!ctype_digit($id)) {
            return null;
        }
        return isset($this->wiki->tokens[(int)$id]) ? $this->wiki->tokens[(int)$id] : null;
    }

    /**
     * REFCORR19 F4(b): true when the newline is immediately followed (after
     * indentation only) by a div closer. Live emits no break before a div
     * close in a scored-div component body; an authored break between two
     * text runs is not followed by a token and is left served.
     */
    private function _beforeBlockClose($src, $pos)
    {
        $tok = $this->_nextBlockToken($src, $pos);
        if ($tok === null || strtolower($tok[0]) !== 'div') {
            return false;
        }
        $opts = isset($tok[1]) && is_array($tok[1]) ? $tok[1] : array();
        return isset($opts['type']) && $opts['type'] === 'end';
    }

    private function _previousToken($src, $pos)
    {
        $delim = $this->wiki->delim;
        $n = strlen($src);
        if ($pos <= 0 || $pos >= $n || $src[$pos] !== $delim) {
            return null;
        }
        $start = strrpos($src, $delim, $pos - $n - 1);
        if ($start === false) {
            return null;
        }
        $id = substr($src, $start + 1, $pos - $start - 1);
        if (!ctype_digit($id)) {
            return null;
        }
        return isset($this->wiki->tokens[(int)$id]) ? $this->wiki->tokens[(int)$id] : null;
    }

    private function _afterExplicitItemBeforeBlock($src, $off, $len)
    {
        $prev = $this->_previousToken($src, $off);
        if ($prev === null || strtolower($prev[0]) !== 'list'
            || !isset($prev[1]['type']) || $prev[1]['type'] !== 'explicit_item_start') {
            return false;
        }
        $next = $this->_nextBlockToken($src, $off + $len);
        return $next !== null && isset($next[1]['type']) && $next[1]['type'] === 'start'
            && in_array(strtolower($next[0]), array(
                'blockquote', 'center', 'collapsible', 'deflist', 'div', 'divalign',
                'gallery', 'heading', 'list', 'note', 'table', 'tableadv'
            ), true);
    }

    private function _afterBlockBeforeExplicitItemEnd($src, $off, $len)
    {
        $prev = $this->_previousToken($src, $off);
        if ($prev === null || !isset($prev[1]['type']) || $prev[1]['type'] !== 'end'
            || !in_array(strtolower($prev[0]), array(
                'blockquote', 'center', 'collapsible', 'deflist', 'div', 'divalign',
                'gallery', 'heading', 'list', 'note', 'table', 'tableadv'
            ), true)) {
            return false;
        }
        $next = $this->_nextBlockToken($src, $off + $len);
        if ($next === null || strtolower($next[0]) !== 'list'
            || !isset($next[1]['type']) || $next[1]['type'] !== 'explicit_item_end') {
            return false;
        }
        if (!empty($next[1]['omit_close']) && in_array(strtolower($prev[0]), array('collapsible', 'div', 'divalign', 'note'), true)) {
            return false;
        }
        return true;
    }

    private function _betweenBlocks($src, $off, $len)
    {
        $delim = $this->wiki->delim;
        if ($off < 1 || $src[$off] !== $delim) {
            return false;
        }
        // The measured suppression is specific to a following advanced
        // table: a break before a [[table]] block is absorbed, while a
        // break before a line table or a div block is served as <br />
        // (S_local 2014-survey-results; diag d32; holdout h094). The
        // preceding side is any block-level token (div end in h078,
        // table end in h045).
        $nextFull = $this->_nextBlockToken($src, $off + $len);
        $prevFull = $this->_previousToken($src, $off);
        if ($nextFull !== null && $prevFull !== null
            && strtolower($nextFull[0]) === 'divalign'
            && isset($nextFull[1]['type']) && $nextFull[1]['type'] === 'start'
            && strtolower($prevFull[0]) === 'list'
            && isset($prevFull[1]['type']) && $prevFull[1]['type'] === 'explicit_list_end') {
            return true;
        }
        // REFCORR171 (#364): non-empty [[footnoteblock]] with trailing horizontal
        // whitespace before a scored [[a_]] leaves <Footnoteblock:end>\n<ws><Anchor:start,scored>
        // after Anchor strips the blank line; suppress the synthetic <br />.
        if ($nextFull !== null && $prevFull !== null
            && strtolower($prevFull[0]) === 'footnoteblock'
            && isset($prevFull[1]['type']) && $prevFull[1]['type'] === 'end'
            && strtolower($nextFull[0]) === 'anchor'
            && isset($nextFull[1]['type']) && $nextFull[1]['type'] === 'start'
            && !empty($nextFull[1]['scored'])) {
            return true;
        }
        // REFCORR331 (#966): a scored [[div_]] ending with a native markdown
        // list (* / #) followed on the next line by an explicit list ([[ol]]/[[ul]])
        // emits no <br /> between </div> and <ol>/<ul> on live Wikidot.
        if ($nextFull !== null && $prevFull !== null
            && strtolower($prevFull[0]) === 'div'
            && isset($prevFull[1]['type']) && $prevFull[1]['type'] === 'end'
            && !empty($prevFull[1]['scored'])
            && strtolower($nextFull[0]) === 'list'
            && isset($nextFull[1]['type']) && $nextFull[1]['type'] === 'explicit_list_start') {
            $divEndStart = strrpos(substr($src, 0, $off), $delim);
            if ($divEndStart !== false) {
                $scanPos = $divEndStart - 1;
                while ($scanPos >= 0 && ($src[$scanPos] === "
" || $src[$scanPos] === ' ' || $src[$scanPos] === "	")) {
                    $scanPos--;
                }
                if ($scanPos >= 0 && $src[$scanPos] === $delim) {
                    $beforeDivEnd = $this->_previousToken($src, $scanPos);
                    if ($beforeDivEnd !== null && strtolower($beforeDivEnd[0]) === 'list'
                        && isset($beforeDivEnd[1]['type'])
                        && ($beforeDivEnd[1]['type'] === 'bullet_list_end'
                            || $beforeDivEnd[1]['type'] === 'number_list_end')) {
                        return true;
                    }
                }
            }
        }
        $next = $this->_tokenRuleAt($src, $off + $len, true);
        if ($next !== 'tableadv') {
            return false;
        }
        $skip = $this->_blockSkipList();
        $prev = $this->_tokenRuleAt($src, $off, false);
        return $prev !== null && in_array($prev, $skip, true);
    }

    function process($matches)
    {    
        // REFCORR6: the token claims only the LF; $matches[1] is the
        // preceding character and is returned outside the token.
        return $matches[1] .
            $this->wiki->addToken($this->rule, array(), false, "\n")
           ;// . $matches[2];
    }
}

<?php

require_once __DIR__ . '/../../Internal/TokenTraits.php';
require_once __DIR__ . '/../../Internal/TokenStream.php';

/**
 * 
 * Parses for paragraph blocks.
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
 * Parses for paragraph blocks.
 * 
 * This class implements a Text_Wiki rule to find sections of the source
 * text that are paragraphs.  A para is any line not starting with a token
 * delimiter, followed by two newlines.
 *
 * Live Wikidot's scored alias openers (`[[span_]]` and its `[[a_]]` sibling)
 * are owned at the paragraph layer: ftml's `parsing/paragraph` module joins
 * the line-break runs on both sides of a paired scored opener and removes the
 * paragraph wrapper when the joined run is only that span (see its
 * `wikidot_scored_alias_open_joins_previous_line`,
 * `wikidot_scored_close_joins_late_line` and
 * `wikidot_current_ends_with_scored_alias` helpers), and live probe
 * muse-probe-r2contain-span-p20 plus this stage's p08/p11/p17 settle the same
 * shape. Original Wikidot had no handling for the scored form at all. The paragraph
 * rule now builds the Span token pair by reusing the existing Span rule's
 * `process()` (so the attribute grammar is not duplicated here), removes the
 * adjacent break runs, and suppresses its wrapper for a run that is only a
 * scored span. The whitespace-run collapse inside text is deliberately NOT
 * done here: live collapses a tab to one space even inside a scored span with
 * no `<p>` wrapper (probe p02), so that surface belongs to Stage 2
 * purifyHtml, not to paragraph formation.
 *
 * @category Text
 * 
 * @package Text_Wiki
 * 
 * @author Paul M. Jones <pmjones@php.net>
 * @author Michal Frackowiak
 * 
 */

class Text_Wiki_Parse_Paragraph extends Text_Wiki_Parse {
     
    /**
     * 
     * The regular expression used to find source text matching this
     * rule.
     * 
     * @access public
     * 
     * @var string
     * 
     */
     
    public $regex = "/^.*?\n\s*?\n/m";
    
    public $conf = array(
        'skip' => array('blockquote', // are we sure about this one?
 'code', 'clearfloat', 
            'heading', 'horiz', 'separator', 'deflist', 'table', 
            'tableadv', 'list', 'toc', 'center', 
            'tabview', 'div', 'divalign', 'divalignleft', 
            'divalignright', 'divaligncenter', 
            'divalignjustify', 'collapsible', 'note', 
            'math', 'module', 'module654', 
            'footnoteblock', 'footnoteitem', 
            'bibliography', 'bibitem', 'gallery', 
            'image')//,
 //'embed'
        

        , 'clear' => array('div'));

    /**
     * Replacement strings of scored-span token pairs, keyed by the id of
     * their start token. Populated at parse time and read by process() so a
     * run consisting only of a scored span keeps its bare-element shape.
     */
    protected $scoredSpans = array();
    protected $scopedScoredAnchors = array();
    protected $tableadvCellScoredAnchors = array();
    protected $scopedScoredSpans = array();

    protected $skipMap = null;
    protected $blockLeadSkipMap = null;
    protected $emptyLeadExcludedMap = null;
    protected $namedAnchorContainerMap = null;

    protected function initSkipMaps() {
        if ($this->skipMap !== null) {
            return;
        }
        $skip = $this->getConf('skip', array());
        $this->skipMap = array_flip($skip);
        $this->blockLeadSkipMap = array_flip(
            Text_Wiki_Internal_TokenTraits::blockLeadSkipRules($skip)
        );
        $this->emptyLeadExcludedMap = array_flip(
            Text_Wiki_Internal_TokenTraits::EMPTY_LEAD_EXCLUDED_SKIP_RULES
        );
        $this->namedAnchorContainerMap = array_flip(
            Text_Wiki_Internal_TokenTraits::NAMED_ANCHOR_CONTAINER_RULES
        );
    }

    /**
     * Prepare scored spans, then apply the ordinary paragraph regex. The
     * scored form must be handled before the regex runs because its line
     * joins change which source runs exist at all.
     */
    function parse() {
        $this->scoredSpans = array();
        $this->scopedScoredAnchors = array();
        $this->tableadvCellScoredAnchors = array();
        $this->scopedScoredSpans = array();
        $this->wiki->vars['scoped_scored_anchors'] = array();
        $this->initSkipMaps();
        $hasHoriz = false;
        $hasTableadv = false;
        $hasInlineListLead = false;
        $hasScopedAnchorContainer = false;
        $hasFootnoteParabreak = false;
        foreach ($this->wiki->tokens as $tok) {
            $r = isset($tok[0]) ? $tok[0] : '';
            if ($r === 'Horiz') {
                $hasHoriz = true;
            } elseif ($r === 'Tableadv') {
                $hasTableadv = true;
            } elseif ($r === 'List' && !empty($tok[1]['inline_list_lead'])) {
                $hasInlineListLead = true;
            } elseif ($r === 'Tabview' || $r === 'Collapsible' || $r === 'Divalign'
                || ($r === 'Div' && empty($tok[1]['scored']))) {
                $hasScopedAnchorContainer = true;
            } elseif ($r === 'Footnoteitem' && isset($tok[1]['type']) && $tok[1]['type'] === 'parabreak') {
                $hasFootnoteParabreak = true;
            }
        }
        if ($hasHoriz) {
            $this->suppressEmptyRawLinesBeforeHoriz();
        }
        if ($hasTableadv) {
            $this->isolateAdvancedTableBoundaries();
        }
        if (stripos($this->wiki->source, '[[span_') !== false) {
            $this->tokenizeScoredSpans();
        }
        if ($hasScopedAnchorContainer || !empty($this->wiki->vars['scored_anchors'])) {
            $this->collectScopedScoredAnchors();
            $this->wiki->vars['scoped_scored_anchors'] = $this->scopedScoredAnchors;
        }
        parent::parse();
        if ($hasInlineListLead) {
            $this->collapseInlineListLeadSeparators();
        }
        if ($hasFootnoteParabreak) {
            $this->pruneUnwrappedFootnoteParabreaks();
        }
    }

    /**
     * REFCORR186 (#418): Footnoteblock inserts a Footnoteitem(parabreak) token
     * before the first blank line in a footnote body so a following <p> keeps
     * its separating newline after Tighten. When Paragraph leaves the chunk
     * after that blank line unwrapped (e.g. a lead line before a pipe table),
     * keeping the parabreak newline emits a spurious space in Stage 2 libtidy.
     * Drop any parabreak token not followed by a Paragraph start or block-level
     * token.
     */
    protected function pruneUnwrappedFootnoteParabreaks() {
        $delim = $this->wiki->delim;
        $d = preg_quote($delim, '/');
        $pattern = '/(' . $d . '(\d+)' . $d . ')([ \t]*\n[ \t\n]*)(?=' . $d . '(\d+)' . $d . ')?/';
        $self = $this;
        $this->wiki->source = preg_replace_callback($pattern, function ($m) use ($self) {
            $tok = isset($self->wiki->tokens[(int)$m[2]]) ? $self->wiki->tokens[(int)$m[2]] : null;
            if ($tok === null || $tok[0] !== 'Footnoteitem'
                || !isset($tok[1]['type']) || $tok[1]['type'] !== 'parabreak') {
                return $m[0];
            }
            if (isset($m[4]) && $m[4] !== '') {
                $nextTok = isset($self->wiki->tokens[(int)$m[4]]) ? $self->wiki->tokens[(int)$m[4]] : null;
                if ($nextTok !== null) {
                    $nextRule = strtolower($nextTok[0]);
                    $nextType = Text_Wiki_Internal_TokenTraits::tokenType($nextTok);
                    if (($nextRule === 'paragraph' && $nextType === 'start')
                        || (isset($self->skipMap[$nextRule])
                            && $nextRule !== 'image'
                            && ($nextRule === 'math' || Text_Wiki_Internal_TokenTraits::isStandaloneOrStartType($nextType)))) {
                        return $m[0];
                    }
                }
            }
            return $m[3];
        }, $this->wiki->source);
    }

    /**
     * REFCORR138 (#246) + REFCORR142 (#256): Tabview::_handleTab() and
     * Collapsible::process() wrap their bodies in fresh `\n\n` delimiters
     * after Anchor has already run, so live Wikidot wraps scored
     * `[[a_ ...]]...[[/a]]` inside `[[tab]]` and `[[collapsible]]` in `<p>...</p>`.
     * Record scored-anchor end tokens inside those bodies so process() does not
     * suppress their paragraph wrapper.
     */
    protected function collectScopedScoredAnchors() {
        $delim = $this->wiki->delim;
        $scoredAnchors = (!empty($this->wiki->vars['scored_anchors']) && is_array($this->wiki->vars['scored_anchors']))
            ? $this->wiki->vars['scored_anchors'] : array();
        if (!preg_match_all('/' . preg_quote($delim, '/') . '(\d+)' . preg_quote($delim, '/') . '/', $this->wiki->source, $matches)) {
            return;
        }
        // REFCORR219 (#534): if an earlier block opener (e.g. an unscored [[div]]'s
        // DOTALL attribute scan) swallowed a scored [[a_]] start token, its orphaned
        // end token must not suppress <p>...</p> wrapping inside that block.
        $presentTokens = array();
        foreach ($matches[1] as $tidStr) {
            $presentTokens[$delim . $tidStr . $delim] = true;
        }
        // REFCORR225 (#564) + REFCORR228 (#575) + REFCORR231 (#595): when a scored
        // [[a_]] closing token inside an unscored [[div]] (whether orphaned by an
        // unscored [[div]] opener or intact after inline text) is immediately followed
        // by a block element (Horiz, Clearfloat, Heading, Code, Math), live keeps the
        // preceding inline run bare.
        $delimQ = preg_quote($delim, '/');
        $scoredBeforeBlock = array();
        $bareFollowingBlocks = array('Horiz' => true, 'Clearfloat' => true, 'Heading' => true, 'Code' => true, 'Math' => true, 'Note' => true, 'Toc' => true, 'Div' => true, 'Blockquote' => true, 'Collapsible' => true, 'List' => true);
        foreach ($scoredAnchors as $endTok => $startTok) {
            $followedByBareBlock = false;
            if (preg_match('/' . preg_quote($endTok, '/') . '\n+' . $delimQ . '(\d+)' . $delimQ . '/', $this->wiki->source, $hm)
                && isset($this->wiki->tokens[(int)$hm[1]])) {
                $nextTok = $this->wiki->tokens[(int)$hm[1]];
                $nextRule = $nextTok[0];
                if (isset($bareFollowingBlocks[$nextRule])) {
                    if ($nextRule === 'Heading') {
                        $followedByBareBlock = isset($nextTok[1]['type'])
                            && ($nextTok[1]['type'] === 'start' || $nextTok[1]['type'] === 'start-notoc');
                    } elseif ($nextRule === 'Note' || $nextRule === 'Div' || $nextRule === 'Blockquote' || $nextRule === 'Collapsible') {
                        $followedByBareBlock = isset($nextTok[1]['type']) && $nextTok[1]['type'] === 'start';
                    } elseif ($nextRule === 'List') {
                        // REFCORR259 (#705): scored [[a_]] followed across a blank line by an
                        // explicit [[ul]]/[[ol]] stays bare (no <p> wrapper) on live Wikidot.
                        $followedByBareBlock = isset($nextTok[1]['type']) && $nextTok[1]['type'] === 'explicit_list_start';
                    } else {
                        $followedByBareBlock = true;
                    }
                }
            }
            $precededByTableEnd = false;
            if (!$followedByBareBlock && !isset($presentTokens[$startTok])
                && ((preg_match('/' . $delimQ . '(\d+)' . $delimQ . '\n\n(?:(?!\n\n).)*?' . preg_quote($endTok, '/') . '/s', $this->wiki->source, $tm)
                    && isset($this->wiki->tokens[(int)$tm[1]])
                    && $this->wiki->tokens[(int)$tm[1]][0] === 'Table'
                    && isset($this->wiki->tokens[(int)$tm[1]][1]['type'])
                    && $this->wiki->tokens[(int)$tm[1]][1]['type'] === 'table_end')
                || (preg_match('/' . $delimQ . '(\d+)' . $delimQ . '\n+' . preg_quote($endTok, '/') . '/s', $this->wiki->source, $bm)
                    && isset($this->wiki->tokens[(int)$bm[1]])
                    && $this->wiki->tokens[(int)$bm[1]][0] === 'Blockquote'
                    && isset($this->wiki->tokens[(int)$bm[1]][1]['type'])
                    && $this->wiki->tokens[(int)$bm[1]][1]['type'] === 'end'))) {
                // REFCORR298 (#863) + REFCORR315 (#923): when Table swallowed a multiline
                // scored [[a_]]'s start token (alone or glued to <Blockquote:start>) on a
                // pipe-table line, live Wikidot leaves the orphaned scored </a> run bare.
                $precededByTableEnd = true;
            }
            if ($followedByBareBlock) {
                $scoredBeforeBlock[$endTok] = true;
            } elseif (!isset($presentTokens[$startTok]) && !$precededByTableEnd) {
                $this->scopedScoredAnchors[$endTok] = true;
            }
        }
        $tabDepth = 0;
        $collapsibleDepth = 0;
        $unscoredDivDepth = 0;
        $divalignDepth = 0;
        $noteDepth = 0;
        $bqDepth = 0;
        $tableadvCellDepth = 0;
        // REFCORR301 (#874): track innermost container kind ('scoped' vs 'bq')
        // so [[collapsible]]/[[tab]]/[[div]] nested *inside* `>` still scopes
        // scored `[[a_]]` to `<p>`, while `>` nested *inside* them stays bare.
        $containerStack = array();
        $containerHasBlock = array();
        foreach ($matches[1] as $tidStr) {
            $tid = (int)$tidStr;
            if (!isset($this->wiki->tokens[$tid])) {
                continue;
            }
            $tok = $this->wiki->tokens[$tid];
            if ($tok[0] === 'Tabview' && isset($tok[1]['type'])) {
                if ($tok[1]['type'] === 'tabStart') {
                    $tabDepth++;
                    $containerStack[] = 'scoped';
                    $containerHasBlock[] = false;
                } elseif ($tok[1]['type'] === 'tabEnd' && $tabDepth > 0) {
                    $tabDepth--;
                    array_pop($containerStack);
                    array_pop($containerHasBlock);
                }
            } elseif ($tok[0] === 'Collapsible' && isset($tok[1]['type'])) {
                if ($tok[1]['type'] === 'start') {
                    $collapsibleDepth++;
                    $containerStack[] = 'scoped';
                    $containerHasBlock[] = false;
                } elseif ($tok[1]['type'] === 'end' && $collapsibleDepth > 0) {
                    $collapsibleDepth--;
                    array_pop($containerStack);
                    array_pop($containerHasBlock);
                }
            } elseif ($tok[0] === 'Div' && empty($tok[1]['scored']) && isset($tok[1]['type'])) {
                if ($tok[1]['type'] === 'start') {
                    $unscoredDivDepth++;
                    $containerStack[] = 'scoped';
                    $containerHasBlock[] = false;
                } elseif ($tok[1]['type'] === 'end' && $unscoredDivDepth > 0) {
                    $unscoredDivDepth--;
                    array_pop($containerStack);
                    array_pop($containerHasBlock);
                }
            } elseif ($tok[0] === 'Divalign' && isset($tok[1]['type'])) {
                if ($tok[1]['type'] === 'start') {
                    $divalignDepth++;
                    $containerStack[] = 'scoped';
                    $containerHasBlock[] = false;
                } elseif ($tok[1]['type'] === 'end' && $divalignDepth > 0) {
                    $divalignDepth--;
                    array_pop($containerStack);
                    array_pop($containerHasBlock);
                }
            } elseif ($tok[0] === 'Note' && isset($tok[1]['type'])) {
                if ($tok[1]['type'] === 'start') {
                    $noteDepth++;
                    $containerStack[] = 'scoped';
                    $containerHasBlock[] = false;
                } elseif ($tok[1]['type'] === 'end' && $noteDepth > 0) {
                    $noteDepth--;
                    array_pop($containerStack);
                    array_pop($containerHasBlock);
                }
            } elseif ($tok[0] === 'Blockquote' && isset($tok[1]['type'])) {
                if ($tok[1]['type'] === 'start') {
                    $bqDepth++;
                    $containerStack[] = 'bq';
                    $containerHasBlock[] = false;
                } elseif ($tok[1]['type'] === 'end' && $bqDepth > 0) {
                    $bqDepth--;
                    array_pop($containerStack);
                    array_pop($containerHasBlock);
                    if (!empty($containerHasBlock)) {
                        $containerHasBlock[count($containerHasBlock) - 1] = true;
                    }
                }
            } elseif ($tok[0] === 'Tableadv' && isset($tok[1]['type'])
                && ($tok[1]['type'] === 'cellStart' || $tok[1]['type'] === 'cellEnd')) {
                if ($tok[1]['type'] === 'cellStart') {
                    $tableadvCellDepth++;
                    $containerStack[] = 'cell';
                    $containerHasBlock[] = false;
                } elseif ($tableadvCellDepth > 0) {
                    $tableadvCellDepth--;
                    array_pop($containerStack);
                    array_pop($containerHasBlock);
                }
            } elseif ($tabDepth > 0 || $collapsibleDepth > 0 || $unscoredDivDepth > 0 || $divalignDepth > 0 || $noteDepth > 0 || $tableadvCellDepth > 0) {
                $lit = $delim . $tidStr . $delim;
                $innermost = !empty($containerStack) ? $containerStack[count($containerStack) - 1] : '';
                if ($tok[0] === 'Horiz' || $tok[0] === 'Clearfloat'
                    || ($tok[0] === 'Heading' && isset($tok[1]['type']) && $tok[1]['type'] === 'end')) {
                    if (!empty($containerHasBlock)) {
                        $containerHasBlock[count($containerHasBlock) - 1] = true;
                    }
                } elseif (isset($scoredAnchors[$lit])) {
                    if (empty($scoredBeforeBlock[$lit])) {
                        if ($innermost === 'cell') {
                            $this->tableadvCellScoredAnchors[$lit] = true;
                        } elseif ($innermost !== 'bq') {
                            // REFCORR322 (#940): when a scored [[a_]] follows a sibling
                            // block (----, ~~~~, + Heading, > Blockquote) inside a scoped
                            // container, keep scored_after_block active so it stays bare.
                            $hasSibBlock = !empty($containerHasBlock) && $containerHasBlock[count($containerHasBlock) - 1];
                            $startId = Text_Wiki_Internal_TokenStream::leadingPlaceholderId($scoredAnchors[$lit], $delim);
                            $isAfterSibBlock = $hasSibBlock && $startId !== null
                                && !empty($this->wiki->tokens[$startId][1]['scored_after_block']);
                            if (!$isAfterSibBlock) {
                                $this->scopedScoredAnchors[$lit] = true;
                            }
                        }
                    }
                } elseif ($innermost !== 'cell' && $tok[0] === 'Span' && !empty($tok[1]['scored'])
                    && isset($tok[1]['type']) && $tok[1]['type'] === 'start') {
                    // REFCORR162 (#328): Tabview::_handleTab() and Collapsible::process()
                    // wrap their bodies in fresh \n\n delimiters after Span has run, so
                    // standalone scored [[span_ ...]] inside [[tab]]/[[collapsible]] keeps
                    // its <p>...</p> wrapper on live Wikidot.
                    $this->scopedScoredSpans[$tid] = true;
                }
            }
        }
    }

    /**
     * REFCORR142 (#255): whether $rtrimmedRun (the paragraph run with only
     * trailing CR/LF stripped, preserving any trailing horizontal whitespace)
     * consists solely of a single balanced early-tokenized scored Span pair.
     */
    // REFCORR265 (#724): check whether a run starts with a balanced scored
    // [[span_]] pair immediately followed by List:explicit_list_start.
    protected function runIsScoredSpanBeforeExplicitList(array $segments) {
        $depth = 0;
        foreach ($segments as $i => $seg) {
            if (isset($seg['token'])) {
                $tok = isset($this->wiki->tokens[$seg['token']])
                    ? $this->wiki->tokens[$seg['token']] : null;
                if ($tok !== null && $tok[0] === 'Span' && isset($tok[1]['type'])) {
                    if ($tok[1]['type'] === 'start') {
                        if ($i === 0) {
                            if (empty($tok[1]['scored'])) {
                                return false;
                            }
                            $depth = 1;
                        } elseif ($depth > 0) {
                            $depth++;
                        } else {
                            return false;
                        }
                    } elseif ($tok[1]['type'] === 'end') {
                        if ($depth <= 0) {
                            return false;
                        }
                        $depth--;
                        if ($depth === 0) {
                            $next = isset($segments[$i + 1]) ? $segments[$i + 1] : null;
                            if ($next !== null && isset($next['token'])
                                && isset($this->wiki->tokens[$next['token']])
                                && $this->wiki->tokens[$next['token']][0] === 'List'
                                && Text_Wiki_Internal_TokenTraits::tokenType($this->wiki->tokens[$next['token']]) === 'explicit_list_start') {
                                return true;
                            }
                            return false;
                        }
                    }
                } elseif ($depth === 0) {
                    return false;
                }
            } elseif ($depth === 0 && trim($seg['text']) !== '') {
                return false;
            }
        }
        return false;
    }

    protected function runIsStandaloneScoredSpan($rtrimmedRun, $delim) {
        $len = strlen($rtrimmedRun);
        if ($len === 0 || $rtrimmedRun[0] !== $delim || $rtrimmedRun[$len - 1] !== $delim) {
            return false;
        }
        $segs = $this->splitRunSegments($rtrimmedRun, $delim);
        $lastIdx = count($segs) - 1;
        $depth = 0;
        foreach ($segs as $i => $seg) {
            if (isset($seg['token'])) {
                $tok = isset($this->wiki->tokens[$seg['token']])
                    ? $this->wiki->tokens[$seg['token']] : null;
                if ($tok !== null && $tok[0] === 'Span' && isset($tok[1]['type'])) {
                    $t = $tok[1]['type'];
                    if ($t === 'start') {
                        if ($i === 0) {
                            if (empty($tok[1]['scored'])) {
                                return false;
                            }
                            $depth = 1;
                        } else {
                            if ($depth === 0) {
                                return false;
                            }
                            $depth++;
                        }
                        continue;
                    } elseif ($t === 'end') {
                        $depth--;
                        if ($depth < 0) {
                            return false;
                        }
                        if ($depth === 0) {
                            return ($i === $lastIdx && !empty($tok[1]['scored']));
                        }
                        continue;
                    }
                }
            }
            if ($depth === 0) {
                return false;
            }
        }
        return false;
    }

    /**
     * REFCORR94 (#2454): List.php injects a synthetic `\n\n` after a
     * prose line preceding an explicit [[ul]]/[[ol]] so Paragraph wraps the
     * lead line in <p>...</p>. Once Paragraph finishes, replace that synthetic
     * `\n\n` with an explicit_raw_nl token so downstream inline rules
     * (Underline `__`, Strikethrough `--`) can pair across the list.
     */
    protected function collapseInlineListLeadSeparators() {
        $delim = $this->wiki->delim;
        $d = preg_quote($delim, '/');
        $pattern = '/(' . $d . '(\d+)' . $d . ')(' . $d . '(\d+)' . $d . ')\n\n(?=' . $d . '(\d+)' . $d . ')/';
        $self = $this;
        $this->wiki->source = preg_replace_callback($pattern, function ($m) use ($self) {
            $brTok = isset($self->wiki->tokens[(int)$m[2]]) ? $self->wiki->tokens[(int)$m[2]] : null;
            $pEndTok = isset($self->wiki->tokens[(int)$m[4]]) ? $self->wiki->tokens[(int)$m[4]] : null;
            $listTok = isset($self->wiki->tokens[(int)$m[5]]) ? $self->wiki->tokens[(int)$m[5]] : null;
            if ($brTok !== null && $brTok[0] === 'List' && !empty($brTok[1]['inline_list_lead'])
                && $pEndTok !== null && $pEndTok[0] === 'Paragraph'
                && isset($pEndTok[1]['type']) && $pEndTok[1]['type'] === 'end'
                && $listTok !== null && $listTok[0] === 'List'
                && isset($listTok[1]['type']) && $listTok[1]['type'] === 'explicit_list_start') {
                return $m[1] . $m[3];
            }
            return $m[0];
        }, $this->wiki->source);
    }

    /**
     * Empty-Raw-only line residue immediately ahead of a horizontal rule
     * is layout on live, not an empty paragraph. The Horiz rule has
     * already isolated its token behind a blank line when Paragraph runs,
     * so the ordinary empty-lead/block-lead logic cannot see the rule inside
     * this run. Remove only the invisible empty-Raw placeholders; their token
     * numbers remain allocated, while the newline framing and the Horiz token
     * stay in place.
     */
    protected function suppressEmptyRawLinesBeforeHoriz() {
        // Scan line positions instead of using one whole-document nested
        // regex: very large real pages can otherwise exceed PCRE's backtrack
        // or JIT limits, in which case preg_replace_callback returns null
        // and would wipe the parse stream.
        $lines = explode("\n", $this->wiki->source);
        $count = count($lines);
        $remove = array();
        for ($i = 2; $i < $count; $i++) {
            if ($lines[$i - 1] !== '') {
                continue;
            }
            $horizId = $this->singlePlaceholderLineId($lines[$i]);
            if ($horizId === null) {
                continue;
            }
            $horiz = isset($this->wiki->tokens[$horizId])
                ? $this->wiki->tokens[$horizId] : null;
            if ($horiz === null || $horiz[0] !== 'Horiz') {
                continue;
            }
            $j = $i - 2;
            while ($j >= 0 && $this->isEmptyRawPlaceholderLine($lines[$j])) {
                $remove[$j] = true;
                $j--;
            }
        }
        if (empty($remove)) {
            return;
        }
        $kept = array();
        foreach ($lines as $i => $line) {
            if (!isset($remove[$i])) {
                $kept[] = $line;
            }
        }
        $this->wiki->source = implode("\n", $kept);
    }

    /**
     * Return the token id when a line consists of exactly one placeholder,
     * or null otherwise.
     */
    protected function singlePlaceholderLineId($line) {
        return Text_Wiki_Internal_TokenStream::singlePlaceholderId($line, $this->wiki->delim);
    }

    /**
     * Whether a line consists only of empty Raw placeholders, each followed
     * by optional ASCII horizontal whitespace.
     */
    protected function isEmptyRawPlaceholderLine($line) {
        $pos = 0;
        $len = strlen($line);
        $seen = false;
        while ($pos < $len) {
            $parsed = Text_Wiki_Internal_TokenStream::placeholderAt($line, $pos, $this->wiki->delim);
            if ($parsed === null) {
                return false;
            }
            $tok = isset($this->wiki->tokens[$parsed[0]])
                ? $this->wiki->tokens[$parsed[0]] : null;
            if (!Text_Wiki_Internal_TokenTraits::isEmptyRawToken($tok)) {
                return false;
            }
            $pos += $parsed[1];
            while ($pos < $len && ($line[$pos] === ' ' || $line[$pos] === "\t")) {
                $pos++;
            }
            $seen = true;
        }
        return $seen;
    }

    /**
     * Parse one token placeholder at a byte offset. Returns
     * array(token-id, byte-length), or null when no placeholder starts there.
     */
    protected function placeholderAt($text, $offset) {
        return Text_Wiki_Internal_TokenStream::placeholderAt($text, $offset, $this->wiki->delim);
    }

    /**
     * Advanced-table tokens are hard paragraph boundaries on live even when
     * inline bytes are glued to the token. Newline has already run, so raw
     * blank lines inserted here are paragraph layout only: they cannot become
     * break atoms. Insert just enough raw newlines to make the existing
     * paragraph regex close and reopen runs around the table token.
     */
    protected function isolateAdvancedTableBoundaries() {
        $tableadvTypes = array();
        foreach ($this->wiki->tokens as $id => $tok) {
            if ($tok[0] === 'Tableadv' && isset($tok[1]['type'])) {
                $t = $tok[1]['type'];
                if ($t === 'start' || $t === 'end') {
                    $tableadvTypes[$id] = $t;
                }
            }
        }
        if (empty($tableadvTypes)) {
            return;
        }
        $delim = $this->wiki->delim;
        $src = $this->wiki->source;
        if (strpos($src, $delim) === false) {
            return;
        }
        $d = preg_quote($delim, '/');
        $pattern = '/' . $d . '(\d+)' . $d . '/';
        if (!preg_match_all($pattern, $src, $ms, PREG_OFFSET_CAPTURE)) {
            return;
        }
        $out = '';
        $cursor = 0;
        $matched = false;
        foreach ($ms[0] as $idx => $wholem) {
            $id = (int)$ms[1][$idx][0];
            if (!isset($tableadvTypes[$id])) {
                continue;
            }
            $matched = true;
            $pos = $wholem[1];
            $whole = $wholem[0];
            $type = $tableadvTypes[$id];
            $out .= substr($src, $cursor, $pos - $cursor);
            if ($type === 'start') {
                $lineStart = strrpos($out, "\n");
                $sameLine = substr($out, $lineStart === false ? 0 : $lineStart + 1);
                if (trim($sameLine) !== '') {
                    $leadSpanId = Text_Wiki_Internal_TokenStream::leadingPlaceholderId($sameLine, $delim);
                    if ($leadSpanId !== null
                        && isset($this->wiki->tokens[$leadSpanId])
                        && $this->wiki->tokens[$leadSpanId][0] === 'Span'
                        && !empty($this->wiki->tokens[$leadSpanId][1]['scored'])) {
                        $this->scopedScoredSpans[$leadSpanId] = true;
                    }
                    $out .= "\n\n";
                }
                $out .= $whole;
            } else {
                $out .= $whole;
                $after = substr($src, $pos + strlen($whole), 512);
                $lineEnd = strpos($after, "\n");
                $sameLine = substr($after, 0, $lineEnd === false ? strlen($after) : $lineEnd);
                if (trim($sameLine) !== '') {
                    $out .= "\n\n";
                }
            }
            $cursor = $pos + strlen($whole);
        }
        if (!$matched) {
            return;
        }
        $out .= substr($src, $cursor);
        $this->wiki->source = $out;
    }

    /**
     * Replace paired scored span openers with Span tokens and remove the
     * line-break runs adjacent to them. Horizontal spaces on the same line
     * are kept, so `lead [[span_]]X[[/span]] tail` stays one paragraph with
     * its surrounding spaces. An unpaired opener is left literal, exactly as
     * ftml leaves it. The existing Span rule constructs the tokens, so this
     * rule owns only the paragraph-side behavior.
     */
    protected function tokenizeScoredSpans() {
        $delim = preg_quote($this->wiki->delim, '/');
        $unit = '(?:[ \t\r\n]|' . $delim . '[0-9]+' . $delim . ')';
        // REFCORR90 (#2299, #2300): require either `]]` or ASCII whitespace
        // immediately after `[[span_` (rejecting non-space/Unicode suffixes),
        // and match innermost-first in a loop so nested `[[span_]]` pairs
        // cleanly into nested <span> elements.
        // REFCORR273 (#761): require at least one char after whitespace in scored
        // [[span_...]] (matching Span.php), so single-space [[span_ ]] stays literal.
        $pattern = '/(' . $unit . '*)\[\[span_((?:\s.[^\]]*)?)\]\]((?:(?!\[\[span_(?:\s.[^\]]*)?\]\]).)*?)\[\[\/span\]\]('
            . $unit . '*)/is';
        do {
            $oldSource = $this->wiki->source;
            $this->wiki->source = preg_replace_callback(
                $pattern, array(&$this, 'replaceScoredSpan'), $oldSource);
        } while ($oldSource !== $this->wiki->source);
    }

    /**
     * Whether an adjacent run contains a line boundary, literal or already
     * tokenized by the Newline rule (which runs just before Paragraph).
     */
    protected function runHasBreak($run) {
        if (strpos($run, "\n") !== false || strpos($run, "\r") !== false) {
            return true;
        }
        return Text_Wiki_Internal_TokenStream::anyToken(
            $run,
            $this->wiki->tokens,
            function ($tok) {
                return $tok[0] === 'Newline';
            },
            $this->wiki->delim
        );
    }

    /**
     * Keep the non-break tokens of an adjacent run. A run that also holds a
     * block or inline token (for example a `[[div]]` opener immediately
     * above a scored span) must keep that token: only the whitespace and the
     * Newline rule's break tokens are dropped.
     */
    protected function filterBreakRun($run) {
        $kept = '';
        foreach (Text_Wiki_Internal_TokenStream::findAll($run, $this->wiki->delim) as $m) {
            $type = isset($this->wiki->tokens[$m['id']])
                ? $this->wiki->tokens[$m['id']][0] : '';
            if ($type !== 'Newline') {
                $kept .= $m['raw'];
            }
        }
        return $kept;
    }

    /**
     * In an unscored anchor, line breaks inside the anchor join into the
     * scored span, but blank lines outside the anchor still own paragraph
     * separation. The regex capture cannot tell those positions apart once
     * Anchor has become a token, so preserve the outside side of the anchor
     * boundary and filter only the inside side.
     */
    protected function filterScoredLeadRun($run) {
        $lastStart = null;
        foreach (Text_Wiki_Internal_TokenStream::findAll($run, $this->wiki->delim) as $m) {
            $tok = isset($this->wiki->tokens[$m['id']]) ? $this->wiki->tokens[$m['id']] : null;
            if ($tok !== null && $tok[0] === 'Anchor' && Text_Wiki_Internal_TokenTraits::tokenType($tok) === 'start') {
                $lastStart = $m['offset'] + $m['length'];
            }
        }
        if ($lastStart !== null) {
            return substr($run, 0, $lastStart) . $this->filterBreakRun(substr($run, $lastStart));
        }
        return $this->filterBreakRun($run);
    }

    protected function filterScoredTrailRun($run) {
        foreach (Text_Wiki_Internal_TokenStream::findAll($run, $this->wiki->delim) as $m) {
            $tok = isset($this->wiki->tokens[$m['id']]) ? $this->wiki->tokens[$m['id']] : null;
            if ($tok !== null && $tok[0] === 'Anchor' && Text_Wiki_Internal_TokenTraits::tokenType($tok) === 'end') {
                $split = $m['offset'] + $m['length'];
                return $this->filterBreakRun(substr($run, 0, $split)) . substr($run, $split);
            }
        }
        return $this->filterBreakRun($run);
    }

    /**
     * Callback for tokenizeScoredSpans(): the break-bearing lead/trail runs
     * are reduced to their non-break tokens and the Span token pair is
     * inserted in their place.
     */
    protected function replaceScoredSpan($matches) {
        if (! isset($this->wiki->parseObj['Span'])
            || ! is_object($this->wiki->parseObj['Span'])) {
            return $matches[0];
        }
        $lead = $this->runHasBreak($matches[1])
            ? $this->filterScoredLeadRun($matches[1]) : $matches[1];
        $trail = $this->runHasBreak($matches[4])
            ? $this->filterScoredTrailRun($matches[4]) : $matches[4];
        // Span::process expects the attribute capture with its leading
        // whitespace; the scored underscore is not part of that grammar.
        // Live joins leading/trailing line-break runs inside scored spans too,
        // so strip leading/trailing CR/LF and Newline tokens from the body.
        $inner = $matches[3];
        $delimQ = preg_quote($this->wiki->delim, '/');
        while (preg_match('/^(' . $delimQ . '([0-9]+)' . $delimQ . '|[\r\n])/', $inner, $em)) {
            if (isset($em[2]) && $em[2] !== '') {
                $id = (int)$em[2];
                if (!isset($this->wiki->tokens[$id]) || $this->wiki->tokens[$id][0] !== 'Newline') {
                    break;
                }
            }
            $inner = substr($inner, strlen($em[0]));
        }
        while (preg_match('/(' . $delimQ . '([0-9]+)' . $delimQ . '|[\r\n])$/', $inner, $em)) {
            if (isset($em[2]) && $em[2] !== '') {
                $id = (int)$em[2];
                if (!isset($this->wiki->tokens[$id]) || $this->wiki->tokens[$id][0] !== 'Newline') {
                    break;
                }
            }
            $inner = substr($inner, 0, -strlen($em[0]));
        }
        $pair = $this->wiki->parseObj['Span']->process(
            array('', ' ' . $matches[2], $inner));
        $leadId = Text_Wiki_Internal_TokenStream::leadingPlaceholderId($pair, $this->wiki->delim);
        if ($leadId !== null) {
            $this->scoredSpans[$leadId] = $pair;
        }
        return $lead . $pair . $trail;
    }
     
    /**
     * 
     * Generates a token entry for the matched text.  Token options are:
     * 
     * 'start' => The starting point of the paragraph.
     * 
     * 'end' => The ending point of the paragraph.
     * 
     * @access public
     *
     * @param array &$matches The array of matches from parse().
     *
     * @return A delimited token number to be used as a placeholder in
     * the source text.
     *
     */
     
    /**
     * R11-CONCAT: whether a paragraph run holds a div opener token.
     * Combined with the recorded continued-div lead, this identifies the
     * one run whose preceding text must stay bare on live.
     */
    protected function runHasBlockStart($run) {
        return Text_Wiki_Internal_TokenStream::anyToken(
            $run,
            $this->wiki->tokens,
            function ($tok) {
                return $tok[0] === 'Div';
            },
            $this->wiki->delim
        );
    }

    protected function runHasExplicitQuoteListLead($run) {
        $hasQuoteListLead = Text_Wiki_Internal_TokenStream::anyToken(
            $run,
            $this->wiki->tokens,
            function ($qtok) {
                return strtolower($qtok[0]) === 'list'
                    && Text_Wiki_Internal_TokenTraits::tokenType($qtok) === 'explicit_br_no_nl'
                    && !empty($qtok[1]['quote_list_lead']);
            },
            $this->wiki->delim
        );
        if ($hasQuoteListLead) {
            return true;
        }
        return $this->runHasExplicitQuoteListLeadSegments(
            $this->splitRunSegments($run, $this->wiki->delim)
        );
    }

    protected function splitRunSegments($run, $delim) {
        $parts = explode($delim, $run);
        $count = count($parts);
        $segments = array();
        $buf = $parts[0];
        $p = 1;
        $limit = $count - 1;
        while ($p < $limit) {
            $seg = $parts[$p];
            if ($seg !== '' && ctype_digit($seg)) {
                if ($buf !== '') {
                    $segments[] = array('text' => $buf);
                    $buf = '';
                }
                $segments[] = array('token' => (int)$seg);
                $buf = $parts[$p + 1];
                $p += 2;
            } else {
                $buf .= $delim . $seg;
                $p += 1;
            }
        }
        if ($p === $limit) {
            $buf .= $delim . $parts[$limit];
        }
        if ($buf !== '') {
            $segments[] = array('text' => $buf);
        }
        return $segments;
    }

    protected function runHasExplicitQuoteListLeadSegments(array $segments) {
        $seenLead = false;
        $inList = false;
        $sawQuote = false;
        foreach ($segments as $seg) {
            if (isset($seg['text'])) {
                if (!$inList && trim($seg['text']) !== '') {
                    $seenLead = true;
                }
                continue;
            }
            $tok = isset($this->wiki->tokens[$seg['token']])
                ? $this->wiki->tokens[$seg['token']] : null;
            if ($tok === null) {
                continue;
            }
            $type = Text_Wiki_Internal_TokenTraits::tokenType($tok);
            if (!$inList && strtolower($tok[0]) === 'list' && $type === 'explicit_list_start') {
                $inList = true;
                continue;
            }
            if ($inList && $tok[0] === 'Blockquote' && $type === 'start') {
                $sawQuote = true;
                continue;
            }
            if ($inList && strtolower($tok[0]) === 'list' && $type === 'explicit_list_end') {
                return $seenLead && $sawQuote;
            }
        }
        return $seenLead && $sawQuote;
    }

    /**
     * Whether a paragraph run is a block lead-in: it holds at least one
     * token of a skipped block rule, and no literal text segment sits
     * at block depth zero after the first such token.
     */
    protected function runIsBlockLead($run) {
        return $this->runIsBlockLeadSegments(
            $this->splitRunSegments($run, $this->wiki->delim)
        );
    }

    protected function runIsBlockLeadSegments(array $segments) {
        // The divalign family is excepted: a lead before an alignment
        // block wraps on live (diag d31 and d43, holdout h019 and
        // h101), unlike the div, table, collapsible and list lead-ins
        // measured bare. Alignment blocks keep the original Wikidot wrap.
        if ($this->blockLeadSkipMap === null) {
            $this->initSkipMaps();
        }
        $skipMap = $this->blockLeadSkipMap;
        $seenBlock = false;
        $seenLead = false;
        $seenFootnoteLead = false;
        $firstBlockRule = null;
        $firstBlockIsExplicitList = false;
        $seenNewlineBeforeBlock = false;
        $seenCodeInsideExplicitList = false;
        $seenTextInsideExplicitList = false;
        $seenScoredListLead = false;
        $seenExplicitListEndBeforeBlock = false;
        $seenSplitLeadInsideExplicitList = false;
        $seenStandaloneBlock = false;
        $seenTextBetweenNativeLists = false;
        $seenTextAfterHeading = false;
        $depth = 0;
        foreach ($segments as $seg) {
            if (isset($seg['token'])) {
                $tok = isset($this->wiki->tokens[$seg['token']])
                    ? $this->wiki->tokens[$seg['token']] : null;
                if ($tok === null) {
                    continue;
                }
                $ruleLower = strtolower($tok[0]);
                if (!$seenBlock && $ruleLower === 'newline') {
                    $seenNewlineBeforeBlock = true;
                }
                if (!$seenBlock && $ruleLower === 'list' && !empty($tok[1]['scored_list_lead'])) {
                    $seenScoredListLead = true;
                }
                if ($firstBlockIsExplicitList && $depth > 0 && $ruleLower === 'code') {
                    $seenCodeInsideExplicitList = true;
                }
                if (!isset($skipMap[$ruleLower])) {
                    // REFCORR78: a footnote reference is visible inline
                    // content even though it is not one of Paragraph's
                    // skipped block rules. Token-only reference leads are
                    // recognized below only when the block they run into is
                    // the fallback footnote footer; other block lead-ins keep
                    // the established literal-text test unchanged.
                    if (!$seenBlock && $ruleLower === 'footnote') {
                        $seenFootnoteLead = true;
                    }
                    // REFCORR112 (ak-052): a Freelink token leading directly
                    // into a block opener (e.g. `[[[page]]][[collapsible]]`)
                    // stays bare on live Wikidot rather than wrapping in <p>.
                    if (!$seenBlock && $ruleLower === 'freelink') {
                        $seenLead = true;
                    }
                    // REFCORR305 (#889): non-whitespace Raw (@<...>@ / @@...@@),
                    // Date ([[date ...]]), and Button ([[button ...]]) are visible
                    // inline content tokenized before Paragraph; when a scored
                    // [[span_]] (or inline run) holds only these tokens before a
                    // block, it stays bare on live Wikidot rather than wrapping in <p>.
                    // REFCORR306 (#891): also recognize Iframe ([[iframe ...]]) as a visible
                    // pre-Paragraph inline lead token (e.g. via \ continuation or [[span_]]).
                    if (!$seenBlock && ($ruleLower === 'date' || $ruleLower === 'button' || $ruleLower === 'iframe'
                        || ($ruleLower === 'raw' && !Text_Wiki_Internal_TokenTraits::isWhitespaceRawToken($tok)))) {
                        $seenLead = true;
                    }
                    continue;
                }
                $type = Text_Wiki_Internal_TokenTraits::tokenType($tok);
                if (Text_Wiki_Internal_TokenTraits::isStartType($type)
                    || ($ruleLower === 'tabview' && $type === 'tabStart')) {
                    $depth++;
                    // Only a block-opening token can be the block a
                    // lead runs into: the measured bare runs lead
                    // into a div, table, collapsible or list start.
                    // A skip-listed inline token (an image inside a
                    // prose run) opens no span and does not qualify.
                    if (!$seenBlock) {
                        $firstBlockRule = $ruleLower;
                        // REFCORR94 (#2456): inline prose before an explicit [[ul]]/[[ol]]
                        // (e.g. `before [[ul]][[li]]a[[/li]][[/ul]]`) wraps in <p>before</p>
                        // on live Wikidot rather than staying bare.
                        // REFCORR95 (#2505): only when the explicit list closes within
                        // this run (`depth === 0`); lists split by an inner [[code]] block
                        // leave the leading prose bare.
                        if ($firstBlockRule === 'list' && $type === 'explicit_list_start') {
                            $firstBlockIsExplicitList = true;
                        }
                        // REFCORR182 (#406): when a preceding loose-prose run leads into
                        // an explicit [[li]] whose body had a blank-line split after a
                        // literal lead segment (e.g. `c\n----\nd`), live Wikidot's
                        // Paragraph pass splits inside the item and wraps the lead prose
                        // in <p>, rather than leaving it bare.
                        if ($firstBlockRule === 'list' && $type === 'explicit_item_start'
                            && !empty($tok[1]['split_lead'])) {
                            return false;
                        }
                    } elseif ($firstBlockIsExplicitList && $depth === 2
                        && $ruleLower === 'list' && $type === 'explicit_item_start'
                        && !empty($tok[1]['split_lead'])) {
                        // REFCORR196 (#453): record split-lead opening [[li]] inside an
                        // adjacent explicit list so trailing loose prose after [[/ul]]
                        // wraps in <p> unless a [[code]] block splits the list.
                        $seenSplitLeadInsideExplicitList = true;
                    } elseif ($seenTextBetweenNativeLists && $depth === 1
                        && $ruleLower === 'list'
                        && ($type === 'bullet_list_start' || $type === 'number_list_start')) {
                        // REFCORR233 (#589): depth-0 inline text between chained native
                        // lists is the lead-in for the next native list, not trailing prose.
                        $seenTextBetweenNativeLists = false;
                    } elseif ($seenTextAfterHeading && $depth === 1) {
                        // REFCORR311 (#908): depth-0 inline text after a Heading that leads
                        // into a subsequent block (e.g. scored [[span_]] before Heading and
                        // another block) is a block lead-in, not trailing prose.
                        $seenTextAfterHeading = false;
                    }
                    $seenBlock = true;
                } elseif (Text_Wiki_Internal_TokenTraits::isEndType($type)
                    || ($ruleLower === 'tabview' && $type === 'tabEnd')) {
                    if (!$seenBlock && $ruleLower === 'list' && $type === 'explicit_list_end') {
                        $seenExplicitListEndBeforeBlock = true;
                    }
                    if ($depth > 0) {
                        $depth--;
                    }
                } elseif ($depth === 0
                    && ($ruleLower === 'math'
                        || $ruleLower === 'code'
                        || $ruleLower === 'clearfloat'
                        || $ruleLower === 'horiz'
                        || $ruleLower === 'toc'
                        || $ruleLower === 'gallery'
                        || $ruleLower === 'module'
                        || $ruleLower === 'module654')) {
                    // REFCORR198 (#451): standalone skip-listed block tokens
                    // (whose `type` is absent or holds a non-structural value
                    // such as Math's environment or Code's language) qualify
                    // as block-lead targets at depth 0.
                    if (!$seenBlock) {
                        $firstBlockRule = $ruleLower;
                        $seenBlock = true;
                        $seenStandaloneBlock = true;
                    } elseif ($seenTextAfterHeading) {
                        $seenTextAfterHeading = false;
                        $seenStandaloneBlock = true;
                    }
                }
                continue;
            }
            $part = $seg['text'];
            if (trim($part) === '') {
                continue;
            }
            if ($seenBlock && $depth === 0) {
                if ($seenCodeInsideExplicitList || $seenStandaloneBlock) {
                    continue;
                }
                if ($firstBlockRule === 'list' && !$firstBlockIsExplicitList) {
                    $seenTextBetweenNativeLists = true;
                    continue;
                }
                if ($firstBlockRule === 'heading') {
                    $seenTextAfterHeading = true;
                    continue;
                }
                return false;
            }
            if (! $seenBlock) {
                $seenLead = true;
                if (strpos($part, "\n") !== false) {
                    $seenNewlineBeforeBlock = true;
                }
            } elseif ($firstBlockIsExplicitList && $depth === 1) {
                $seenTextInsideExplicitList = true;
            }
        }
        if ($firstBlockIsExplicitList
            && (($depth === 0 && !$seenExplicitListEndBeforeBlock)
                || $seenTextInsideExplicitList
                || $seenScoredListLead
                || ($seenExplicitListEndBeforeBlock && $seenSplitLeadInsideExplicitList))
            && !$seenNewlineBeforeBlock && !$seenCodeInsideExplicitList) {
            return false;
        }
        if ($seenTextBetweenNativeLists || $seenTextAfterHeading) {
            return false;
        }
        return $seenBlock && ($seenLead
            || ($seenFootnoteLead && $firstBlockRule === 'footnoteblock'));
    }

    /**
     * Live Wikidot unwraps any paragraph run containing an unaligned
     * [[image ...]] token (see ftml wikidot_element_contains_unaligned_image).
     * Aligned images carry an 'align' option and keep block separation.
     */
    protected function runHasUnalignedImage($run) {
        return Text_Wiki_Internal_TokenStream::anyToken(
            $run,
            $this->wiki->tokens,
            function ($tok) {
                return strtolower($tok[0]) === 'image' && empty($tok[1]['align']);
            },
            $this->wiki->delim
        );
    }

    /**
     * R-BR-BLOCK: a run with no literal text at depth zero before a
     * non-divalign skipped block opener is layout (empty @@@@ Raw tokens and
     * Newline break tokens leading into [[tabview]]/[[div]] etc.), not a <p>.
     * REFCORR17: explicit Break tokens (` _` lines) are layout in the lead
     * too. A run whose only depth-zero content ahead of the block opener is
     * break lines is left bare by live Wikidot (fresh holdout h257, a break
     * line between an opening [[div]] and a nested [[div]]; h273, break
     * lines running into the footnoteblock at page end), where the original Wikidot
     * wrapped the breaks in a paragraph. A break-only run with no block
     * opener inside the run still wraps (corpus page file-scp-9224-194b,
     * whose blank-line-bounded break live serves as <p><br /></p>), so the
     * block-opener requirement stands; only the lead's token class widens.
     * The qualifying block token is any non-divalign skipped token that is
     * not end-typed and not an image: a start-typed opener, or a standalone
     * block token such as a horizontal rule (probe V3, where live serves
     * the breaks bare ahead of the rule) or a module. A break run ahead of
     * a bare block end still wraps (probe V1).
     * REFCORR18: the type-absent standalone class was enumerated over the
     * whole skip list after the REFCORR17 adjudication found the Separator
     * token unmeasured. Among run-joining tokens (whose replacement does
     * not isolate them behind a blank line) exactly two are type-absent:
     * the horizontal rule and the separator. Live bares a break lead ahead
     * of a horizontal rule (probe V3) but WRAPS it ahead of a separator:
     * the raw live capture of muse-probe-refcorr17-sep serves
     * <p><br /><br /><br /></p> ahead of the content-separator div, where
     * snapshot-42 left the breaks bare. The separator is therefore
     * excluded by name beside the image exclusion below. Every other skip
     * kind is either start-typed (the measured opener class), isolated
     * behind "\n\n" by its own process() replacement so it can never
     * share a run with a break lead (code, math, module, module654,
     * clearfloat, toc, gallery, center), or not yet tokenized when the
     * Paragraph rule runs (plain tables, definition lists, bullet lists),
     * so no other kind can reach this test in the lead position.
     */
    protected function runIsEmptyLeadBlockLead($run) {
        return $this->runIsEmptyLeadBlockLeadSegments(
            $this->splitRunSegments($run, $this->wiki->delim)
        );
    }

    protected function runIsEmptyLeadBlockLeadSegments(array $segments) {
        if ($this->blockLeadSkipMap === null) {
            $this->initSkipMaps();
        }
        $skipMap = $this->blockLeadSkipMap;
        $excludedMap = $this->emptyLeadExcludedMap;
        $seenBlockStart = false;
        $seenAnchorOrSizeStart = false;
        $depth = 0;
        foreach ($segments as $seg) {
            if (isset($seg['token'])) {
                $tok = isset($this->wiki->tokens[$seg['token']])
                    ? $this->wiki->tokens[$seg['token']] : null;
                if ($tok === null) {
                    continue;
                }
                $rule = strtolower($tok[0]);
                if (! $seenBlockStart) {
                    // REFCORR116: indented-only comment lines emit a Comment
                    // token that renders to the empty string. Treat it like a
                    // break or empty Raw in an empty-lead run so a break line
                    // between two <table> or <dl> blocks stays bare (<br />)
                    // on live instead of wrapping in <p><br /></p>.
                    if ($rule === 'newline' || $rule === 'break' || $rule === 'comment') {
                        continue;
                    }
                    // REFCORR36: a Size pair suppressed by Collapsible's
                    // size-to-label transfer renders nothing. Treat it as
                    // layout like a break or empty Raw, so a break-only lead
                    // into a block inside such a collapsible stays bare on
                    // live instead of being wrapped in a paragraph.
                    if ($rule === 'size' && isset($tok[1]['type'])
                        && $tok[1]['type'] === 'suppressed') {
                        continue;
                    }
                    if (Text_Wiki_Internal_TokenTraits::isWhitespaceRawToken($tok)) {
                        continue;
                    }
                    $sub = Text_Wiki_Internal_TokenTraits::tokenType($tok);
                    // REFCORR123 (#182, #187): include Size start/end alongside
                    // Anchor/Span so [[size]] wrapping [[div]] or native table
                    // stays bare rather than wrapping a stray <p> around the lead.
                    // REFCORR172 (#365): also allow named [[# anchor]] ($sub === '')
                    // ahead of a block start (e.g. [[# mark1]]\n[[size]]\n[[tabview]])
                    // while still marking $seenAnchorOrSizeStart so [[# mark1]]\n[[ul]]
                    // keeps its <p> wrapper.
                    if ($rule === 'anchor' && $sub === '') {
                        $seenAnchorOrSizeStart = true;
                        continue;
                    }
                    if (($rule === 'anchor' || $rule === 'span' || $rule === 'size')
                        && ($sub === 'start' || $sub === 'end' || ($rule === 'span' && $sub === 'empty'))) {
                        if (($rule === 'anchor' || $rule === 'size') && $sub === 'start') {
                            $seenAnchorOrSizeStart = true;
                        }
                        continue;
                    }
                    if (isset($skipMap[$rule])
                        && !isset($excludedMap[$rule])
                        && (Text_Wiki_Internal_TokenTraits::isStandaloneOrStartType($sub)
                            || $rule === 'math'
                            || $rule === 'code')) {
                        // REFCORR123 (#181) / REFCORR124 (#192): [[a]] or [[size]]
                        // leading into [[ul]]/[[ol]] wraps its lead in <p> on live Wikidot.
                        if ($seenAnchorOrSizeStart && $rule === 'list' && $sub === 'explicit_list_start') {
                            return false;
                        }
                        // A start-typed token opens a span (depth 1); a
                        // standalone block token (a horizontal rule, a
                        // module) opens none but still ends the lead:
                        // live leaves break lines bare ahead of it too
                        // (REFCORR17 probe V3). An end-typed token does
                        // not qualify (probe V1: a break run ahead of a
                        // bare [[/div]] still wraps).
                        $seenBlockStart = true;
                        if ($sub !== '') {
                            $depth = 1;
                        }
                        continue;
                    }
                    return false;
                }
                if (isset($skipMap[$rule])) {
                    $sub = Text_Wiki_Internal_TokenTraits::tokenType($tok);
                    if (Text_Wiki_Internal_TokenTraits::isStartType($sub)) {
                        $depth++;
                    } elseif (Text_Wiki_Internal_TokenTraits::isEndType($sub)) {
                        if ($depth > 0) {
                            $depth--;
                        }
                    }
                }
                continue;
            }
            if (trim($seg['text']) === '') {
                continue;
            }
            if (! $seenBlockStart || $depth === 0) {
                return false;
            }
        }
        return $seenBlockStart;
    }




    protected function runHasTextBreakHorizLead($run) {
        return $this->runHasTextBreakHorizLeadSegments(
            $this->splitRunSegments($run, $this->wiki->delim)
        );
    }

    protected function runHasTextBreakHorizLeadSegments(array $segments) {
        $seenText = false;
        $seenBreak = false;
        foreach ($segments as $seg) {
            if (isset($seg['token'])) {
                $tok = isset($this->wiki->tokens[$seg['token']])
                    ? $this->wiki->tokens[$seg['token']] : null;
                if ($tok === null) {
                    continue;
                }
                $rule = strtolower($tok[0]);
                if ($rule === 'horiz') {
                    return $seenText && $seenBreak;
                }
                if ($rule === 'break') {
                    $seenBreak = true;
                    continue;
                }
                if ($rule === 'newline' || Text_Wiki_Internal_TokenTraits::isWhitespaceRawToken($tok)) {
                    continue;
                }
                return false;
            }
            if (trim($seg['text']) !== '') {
                $seenText = true;
            }
        }
        return false;
    }

    protected function runHasDirectNamedAnchorContainerLead($run) {
        return $this->runHasDirectNamedAnchorContainerLeadSegments(
            $this->splitRunSegments($run, $this->wiki->delim)
        );
    }

    protected function runHasDirectNamedAnchorContainerLeadSegments(array $segments) {
        if ($this->namedAnchorContainerMap === null) {
            $this->initSkipMaps();
        }
        $containerMap = $this->namedAnchorContainerMap;
        $sawAnchor = false;
        foreach ($segments as $seg) {
            if (isset($seg['token'])) {
                $tok = isset($this->wiki->tokens[$seg['token']])
                    ? $this->wiki->tokens[$seg['token']] : null;
                if ($tok === null) {
                    return false;
                }
                $rule = strtolower($tok[0]);
                $type = Text_Wiki_Internal_TokenTraits::tokenType($tok);
                if (isset($containerMap[$rule])
                    && Text_Wiki_Internal_TokenTraits::isStartType($type)) {
                    return $sawAnchor;
                }
                if ($rule === 'anchor' && $type === '') {
                    $sawAnchor = true;
                    continue;
                }
                return false;
            }
            if (preg_match('/\A[ \t]*\z/', $seg['text']) === 1) {
                continue;
            }
            return false;
        }
        return false;
    }

    protected function runHasCollapsibleHeadingEnd($run) {
        return Text_Wiki_Internal_TokenStream::anyToken(
            $run,
            $this->wiki->tokens,
            function ($tok) {
                return $tok[0] === 'Heading'
                    && Text_Wiki_Internal_TokenTraits::tokenType($tok) === 'end'
                    && !empty($tok[1]['collapsible_crossing']);
            },
            $this->wiki->delim
        );
    }

    protected function runHasScoredDivEnd($run) {
        return Text_Wiki_Internal_TokenStream::anyToken(
            $run,
            $this->wiki->tokens,
            function ($tok) {
                return $tok[0] === 'Div'
                    && Text_Wiki_Internal_TokenTraits::tokenType($tok) === 'end'
                    && !empty($tok[1]['scored']);
            },
            $this->wiki->delim
        );
    }

    // REFCORR85: when a trailing ` _` break consumes the newline before a
    // Blockquote end token, the run includes that end token; do not wrap it
    // in <p>...</p>.
    protected function runHasBlockquoteEnd($run) {
        return Text_Wiki_Internal_TokenStream::anyToken(
            $run,
            $this->wiki->tokens,
            function ($tok) {
                return $tok[0] === 'Blockquote'
                    && Text_Wiki_Internal_TokenTraits::tokenType($tok) === 'end';
            },
            $this->wiki->delim
        );
    }

    // REFCORR91 (#2343): whether a paragraph run contains a Span end token.
    protected function runHasSpanEnd($run) {
        return Text_Wiki_Internal_TokenStream::anyToken(
            $run,
            $this->wiki->tokens,
            function ($tok) {
                return $tok[0] === 'Span'
                    && Text_Wiki_Internal_TokenTraits::tokenType($tok) === 'end';
            },
            $this->wiki->delim
        );
    }

    // REFCORR87 (#2184): a final blank-line-separated run inside a no-[[li]]
    // explicit list (ending at explicit_none_item_end) stays bare at page root
    // on saved live pages rather than wrapping in <p>.
    // REFCORR179 (#399): when a blank-line-split run crosses an explicit list
    // closer (explicit_none_item_end / no_li_root explicit_list_end) and has
    // trailing literal text after the closer on the same run (e.g. `t5\n[[/ul]]t6`),
    // live Wikidot wraps the run in <p>...</p> rather than leaving it bare.
    protected function runHasTrailingTextAfterListEnd(array $segments) {
        $seenClose = false;
        foreach ($segments as $seg) {
            if (isset($seg['token'])) {
                $tid = $seg['token'];
                if (isset($this->wiki->tokens[$tid]) && strtolower($this->wiki->tokens[$tid][0]) === 'list') {
                    $ty = Text_Wiki_Internal_TokenTraits::tokenType($this->wiki->tokens[$tid]);
                    if ($ty === 'explicit_list_end') {
                        $seenClose = true;
                    }
                }
                continue;
            }
            if ($seenClose && isset($seg['text']) && trim($seg['text']) !== '') {
                return true;
            }
        }
        return false;
    }

    // REFCORR209 (#493): check whether a scored Anchor token follows an
    // explicit_list_end in the same run (e.g. `[[/ol]]\n[[a_ ...]]a2[[/a]]\ntail`).
    protected function runHasScoredAnchorAfterListEnd(array $segments) {
        $seenClose = false;
        foreach ($segments as $seg) {
            if (!isset($seg['token'])) {
                continue;
            }
            $tid = $seg['token'];
            if (!isset($this->wiki->tokens[$tid])) {
                continue;
            }
            $tok = $this->wiki->tokens[$tid];
            $ruleLower = strtolower($tok[0]);
            if ($ruleLower === 'list' && Text_Wiki_Internal_TokenTraits::tokenType($tok) === 'explicit_list_end') {
                $seenClose = true;
            } elseif ($seenClose && $ruleLower === 'anchor' && !empty($tok[1]['scored'])) {
                return true;
            }
        }
        return false;
    }

    // REFCORR263 (#717): check whether a run has any non-whitespace text or
    // non-closing token after a native list item closer (bullet_item_end /
    // number_item_end). When an aligned/floated [[image]] splits the final
    // native list item into its own trailing run (`text<item_end><list_end>`),
    // live Wikidot keeps the trailing text bare inside <li> rather than
    // wrapping it in <p>.
    protected function runHasNonCloseAfterNativeListItemEnd(array $segments) {
        $seenItemEnd = false;
        foreach ($segments as $seg) {
            if (isset($seg['token'])) {
                $tid = $seg['token'];
                if (!isset($this->wiki->tokens[$tid])) {
                    if ($seenItemEnd) {
                        return true;
                    }
                    continue;
                }
                $tok = $this->wiki->tokens[$tid];
                $ruleLower = strtolower($tok[0]);
                $ty = Text_Wiki_Internal_TokenTraits::tokenType($tok);
                $isNativeClose = ($ruleLower === 'list'
                    && ($ty === 'bullet_item_end' || $ty === 'number_item_end'
                        || $ty === 'bullet_list_end' || $ty === 'number_list_end'));
                if (!$seenItemEnd) {
                    if ($ruleLower === 'list'
                        && ($ty === 'bullet_item_end' || $ty === 'number_item_end')) {
                        $seenItemEnd = true;
                    }
                    continue;
                }
                if (!$isNativeClose) {
                    return true;
                }
                continue;
            }
            if ($seenItemEnd && isset($seg['text']) && trim($seg['text']) !== '') {
                return true;
            }
        }
        return !$seenItemEnd;
    }

    protected function runHasExplicitNoneItemEnd($run) {
        return Text_Wiki_Internal_TokenStream::anyToken(
            $run,
            $this->wiki->tokens,
            function ($tok) {
                return $tok[0] === 'List'
                    && Text_Wiki_Internal_TokenTraits::tokenType($tok) === 'explicit_none_item_end';
            },
            $this->wiki->delim
        );
    }

    function process($matches) {
        $run = $matches[0];
        $delim = $this->wiki->delim;

        // Fast path: a paragraph run with no token delimiter cannot contain
        // any block/anchor/image/scored-span token, so skip all token scans.
        if (strpos($run, $delim) === false) {
            $trimmed = trim($run);
            if ($trimmed == '') {
                return '';
            }
            $start = $this->wiki->addToken($this->rule, array(
                'type' => 'start'));
            $end = $this->wiki->addToken($this->rule, array(
                'type' => 'end'));
            return $start . $trimmed . $end . "\n\n";
        }

        if ($this->skipMap === null) {
            $this->initSkipMaps();
        }

        $segments = $this->splitRunSegments($run, $delim);
        $blockLeadSkipMap = $this->blockLeadSkipMap;
        $hasDiv = false;
        $hasExplicitListStart = false;
        $hasBlockquoteStart = false;
        $hasSkippedBlock = false;
        $hasAnchor = false;
        $hasHoriz = false;
        $hasSpanEnd = false;

        foreach ($segments as $seg) {
            if (!isset($seg['token'])) {
                continue;
            }
            $tid = $seg['token'];
            if (!isset($this->wiki->tokens[$tid])) {
                continue;
            }
            $tok = $this->wiki->tokens[$tid];
            $rule = $tok[0];
            $ruleLower = strtolower($rule);
            $type = isset($tok[1]['type']) ? $tok[1]['type'] : '';

            if ($rule === 'Heading' && $type === 'end' && !empty($tok[1]['collapsible_crossing'])) {
                return $run;
            }
            if ($rule === 'Div') {
                $hasDiv = true;
                if ($type === 'end' && !empty($tok[1]['scored'])) {
                    return $run;
                }
            } elseif ($rule === 'Blockquote') {
                if ($type === 'end') {
                    return $run;
                }
                if ($type === 'start') {
                    $hasBlockquoteStart = true;
                }
            } elseif ($ruleLower === 'list') {
                if ($type === 'explicit_none_item_end'
                    && !$this->runHasTrailingTextAfterListEnd($segments)) {
                    return $run;
                }
                if ($type === 'explicit_list_end' && !empty($tok[1]['no_li_root'])
                    && (($hasExplicitListStart && !$this->runHasScoredAnchorAfterListEnd($segments))
                        || !$this->runHasTrailingTextAfterListEnd($segments))) {
                    return $run;
                }
                if (($type === 'bullet_item_end' || $type === 'number_item_end')
                    && !$this->runHasNonCloseAfterNativeListItemEnd($segments)) {
                    return $run;
                }
                if ($type === 'explicit_br_no_nl'
                    && (!empty($tok[1]['quote_list_lead']) || !empty($tok[1]['bare_list_lead']))) {
                    return $run;
                }
                if ($type === 'explicit_list_start') {
                    $hasExplicitListStart = true;
                }
            } elseif ($rule === 'Tableadv'
                && ($type === 'rowStart' || $type === 'rowEnd'
                    || $type === 'cellStart' || $type === 'cellEnd'
                    || $type === 'end')) {
                // REFCORR166 (#339): a blank-line-split run inside an advanced
                // table (e.g. hoisted [[hcell_]]/[[cell_]] text, inter-cell or
                // inter-row text, or a trailing invalid [[row]]) that reaches a
                // Tableadv structural token (rowStart/rowEnd/cellStart/cellEnd/end)
                // stays bare on live Wikidot so Tighten collapses the blank line
                // instead of wrapping the tail in <p>.
                return $run;
            } elseif ($ruleLower === 'image' && empty($tok[1]['align'])) {
                return $run;
            } elseif ($rule === 'Span' && $type === 'end') {
                $hasSpanEnd = true;
            } elseif ($ruleLower === 'anchor') {
                $hasAnchor = true;
            } elseif ($ruleLower === 'horiz') {
                $hasHoriz = true;
            }

            if (isset($blockLeadSkipMap[$ruleLower])) {
                $hasSkippedBlock = true;
            }
        }

        // R11-CONCAT: a continued block boundary keeps the leading text bare
        // (no <p> wrapper). Narrowed to a run that both holds a div opener
        // and whose plain text was recorded by Concatlines, so authored
        // same-line openers keep their pinned paragraph wrapper.
        $leads = isset($this->wiki->vars['continued_div_leads'])
            ? $this->wiki->vars['continued_div_leads'] : array();
        if (! empty($leads) && $hasDiv) {
            $plain = '';
            foreach ($segments as $seg) {
                if (isset($seg['text'])) {
                    $plain .= $seg['text'];
                }
            }
            if (in_array(trim($plain, " \t\n\r"), $leads, true)) {
                return $run;
            }
        }

        // REFCORR16: a run that leads into a block stays bare. When a
        // run holds a token of a paragraph-skipped block rule and every
        // literal text segment is either ahead of the first such token
        // (the lead) or inside a block span, live serves the run
        // unwrapped: the lead line of a [[table]] block (h132), of a
        // || table (h155), of a same-line collapsible (h146), and the
        // stray-closer lead glued to a div opener (d42) are all bare on
        // live, where original Wikidot wrapped any run not starting with a
        // delimiter.
        if ($hasExplicitListStart && $hasBlockquoteStart
            && $this->runHasExplicitQuoteListLeadSegments($segments)) {
            return $run;
        }
        if ($hasSkippedBlock && $this->runIsBlockLeadSegments($segments)) {
            return $run;
        }
        if ($hasAnchor && $this->runHasDirectNamedAnchorContainerLeadSegments($segments)) {
            return $run;
        }
        if ($hasSkippedBlock && $this->runIsEmptyLeadBlockLeadSegments($segments)) {
            return $run;
        }
        if ($hasHoriz && $this->runHasTextBreakHorizLeadSegments($segments)) {
            return $run;
        }

        // was anything there?
        $trimmedRun = trim($run);
        if ($trimmedRun == '') {
            return '';
        }

        // Scored anchor ([[a_ ...]]...[[/a]]) paragraph-wrapper suppression (PG-F1):
        // when a run ends with a scored anchor closing token (either standalone
        // [[a_]]X[[/a]] or a line ending with a scored anchor), keep it bare.
        // REFCORR142 (#256): preserve trailing horizontal whitespace via
        // rtrim($run, "\r\n") so `[[a_]]x[[/a]] \n\n` still wraps in <p>,
        // and skip suppression inside [[tab]] / [[collapsible]] bodies.
        // REFCORR147 (#270): also keep the closing paragraph segment of a
        // multi-paragraph scored [[a_]] bare when $startTok was in an earlier run.
        $rtrimmedRun = rtrim($run, "\r\n");
        if (!empty($this->wiki->vars['scored_anchor_starts']) && is_array($this->wiki->vars['scored_anchor_starts'])) {
            $ltrimmedRun = ltrim($run, "\r\n");
            $leadScoredAnchor = false;
            $leadId = Text_Wiki_Internal_TokenStream::leadingPlaceholderId($ltrimmedRun, $delim);
            if ($leadId !== null
                && isset($this->wiki->tokens[$leadId])
                && $this->wiki->tokens[$leadId][0] === 'Anchor'
                && isset($this->wiki->tokens[$leadId][1]['type'])
                && $this->wiki->tokens[$leadId][1]['type'] === 'start'
                && !empty($this->wiki->tokens[$leadId][1]['scored'])) {
                $leadScoredAnchor = true;
            }
            foreach ($this->wiki->vars['scored_anchor_starts'] as $startTok => $_flag) {
                $sLen = strlen($startTok);
                if ($sLen > 0 && (substr($ltrimmedRun, 0, $sLen) === $startTok
                    || ($leadScoredAnchor && strpos($ltrimmedRun, $startTok) !== false))) {
                    return $run;
                }
            }
        }
        if (!empty($this->wiki->vars['scored_anchors']) && is_array($this->wiki->vars['scored_anchors'])) {
            foreach ($this->wiki->vars['scored_anchors'] as $endTok => $startTok) {
                $endLen = strlen($endTok);
                // REFCORR181 (#404) + REFCORR317 (#929): when a scored [[a_ ...]] wraps a
                // block (> blockquote, + heading, ----, ~~~~), keep the standalone opener
                // run and any trailing run starting at the scored closer bare even inside
                // scoped containers ([[>]]/[[=]]/[[<]]/[[==]]/[[div]]/[[note]]/[[collapsible]]).
                $endId = Text_Wiki_Internal_TokenStream::leadingPlaceholderId($endTok, $delim);
                $startLen = strlen($startTok);
                if ($endId !== null && !empty($this->wiki->tokens[$endId][1]['spans_pre_block'])) {
                    if ($rtrimmedRun === $startTok
                        || ($startLen > 0 && substr($rtrimmedRun, -$startLen) === $startTok)
                        || ($endLen > 0 && substr($rtrimmedRun, 0, $endLen) === $endTok)) {
                        return $run;
                    }
                    if ($startLen > 0 && ($sPos = strpos($rtrimmedRun, $startTok)) !== false) {
                        $afterS = substr($rtrimmedRun, $sPos + $startLen);
                        $nextSId = Text_Wiki_Internal_TokenStream::leadingPlaceholderId($afterS, $delim);
                        if ($nextSId !== null && isset($this->wiki->tokens[$nextSId])
                            && in_array($this->wiki->tokens[$nextSId][0], array('Heading', 'Toc', 'Horiz', 'Clearfloat', 'Blockquote'), true)) {
                            return $run;
                        }
                    }
                }
                if (!empty($this->scopedScoredAnchors[$endTok])) {
                    continue;
                }
                if ($endLen > 0 && substr($rtrimmedRun, -$endLen) === $endTok) {
                    // REFCORR321 (#938): inside a [[cell]]/[[hcell]] with a preceding
                    // block element, a trailing inline line with leading text before
                    // scored [[a_]] gets wrapped in <p>...</p> on live Wikidot (whereas
                    // a standalone [[a_]] right after a block stays bare).
                    if (!empty($this->tableadvCellScoredAnchors[$endTok])
                        && $startLen > 0 && substr(ltrim($rtrimmedRun, "\r\n"), 0, $startLen) !== $startTok) {
                        continue;
                    }
                    return $run;
                }
                // REFCORR259 (#705): when Anchor collapsed the blank line between a
                // scored [[a_]] and an immediately following explicit [[ul]]/[[ol]],
                // keep the combined run bare so live's `<a ...></a>\n<ul>` shape
                // is not wrapped in `<p>`.
                if ($endLen > 0 && ($aPos = strpos($rtrimmedRun, $endTok)) !== false) {
                    $afterAnchor = substr($rtrimmedRun, $aPos + $endLen);
                    $nextTid = Text_Wiki_Internal_TokenStream::leadingPlaceholderId($afterAnchor, $delim);
                    if ($nextTid !== null && isset($this->wiki->tokens[$nextTid])
                        && $this->wiki->tokens[$nextTid][0] === 'List'
                        && Text_Wiki_Internal_TokenTraits::tokenType($this->wiki->tokens[$nextTid]) === 'explicit_list_start'
                        && !$this->runHasTrailingTextAfterListEnd($segments)) {
                        return $run;
                    }
                }
                // REFCORR207 (#480): when a scored [[a_ ...]] follows a block rule
                // (----, ~~~~, + Heading, > Blockquote) that runs after Anchor,
                // live Wikidot glues [[a_]] onto that block so Paragraph leaves the
                // entire run starting at Anchor:start (including trailing text) bare.
                if ($startLen > 0 && substr($rtrimmedRun, 0, $startLen) === $startTok) {
                    $startId = Text_Wiki_Internal_TokenStream::leadingPlaceholderId($startTok, $delim);
                    if ($startId !== null && !empty($this->wiki->tokens[$startId][1]['scored_after_block'])) {
                        return $run;
                    }
                }
            }
        }
        
        // does the match start with a delimiter?
        if ($run[0] !== $delim) {
            // no.
             

            $start = $this->wiki->addToken($this->rule, array(
                'type' => 'start'));
            
            $end = $this->wiki->addToken($this->rule, array(
                'type' => 'end'));
            
            return $start . $trimmedRun . $end . "\n\n";
        }
        
        // the line starts with a delimiter.  read in the delimited
        // token number, check the token, and see if we should
        // skip it.
        $key = isset($segments[0]['token']) ? $segments[0]['token'] : null;
        if ($key === null) {
            $start = $this->wiki->addToken($this->rule, array(
                'type' => 'start'));
            $end = $this->wiki->addToken($this->rule, array(
                'type' => 'end'));
            return $start . $trimmedRun . $end . "\n\n";
        }
        
        // A run that is exactly one scored span keeps the bare <span> that
        // live emits: the scored opener owns the root paragraph. A plain
        // span still gets its wrapper, so only the recorded scored pair is
        // excepted here.
        if (isset($this->scoredSpans[$key])
            && $trimmedRun === trim($this->scoredSpans[$key])) {
            return $run;
        }
        if ($this->wiki->tokens[$key][0] === 'Span'
            && !empty($this->wiki->tokens[$key][1]['scored'])
            && empty($this->scopedScoredSpans[$key])) {
            if ($this->runIsStandaloneScoredSpan($rtrimmedRun, $delim)) {
                return $run;
            }
            if ($hasExplicitListStart
                && !$this->runHasTrailingTextAfterListEnd($segments)
                && $this->runIsScoredSpanBeforeExplicitList($segments)) {
                return $run;
            }
        }

        // look at the token and see if it's skippable (if we skip,
        // it will not be marked as a paragraph)
        $token_type = strtolower($this->wiki->tokens[$key][0]);
        
        if (isset($this->skipMap[$token_type])) {
            if ($token_type === 'divalign') {
                if ($trimmedRun === $delim . $key . $delim) {
                    $start = $this->wiki->addToken($this->rule, array(
                        'type' => 'start', 'divalign_shell' => true));
                    $end = $this->wiki->addToken($this->rule, array(
                        'type' => 'end', 'divalign_shell' => true));
                    return $start . $trimmedRun . $end . "\n\n";
                }
                // REFCORR91 (#2343) / REFCORR180 (#400): when a Divalign end
                // token shares a run with a closing Span token (e.g.
                // `</div><br /></span>`) or was cross-paired out of a
                // Blockquote (`> [[>]]` closed by `[[/>]]` outside blockquote),
                // live wraps the run in <p>...</p> so Stage 2 libtidy preserves
                // the trailing `<p><br />\nC</p>` after discarding the orphan
                // `</div>`.
                if (isset($this->wiki->tokens[$key][1]['type'])
                    && $this->wiki->tokens[$key][1]['type'] === 'end'
                    && ($hasSpanEnd || !empty($this->wiki->tokens[$key][1]['crossed_blockquote']))) {
                    $start = $this->wiki->addToken($this->rule, array(
                        'type' => 'start'));
                    $end = $this->wiki->addToken($this->rule, array(
                        'type' => 'end'));
                    return $start . $trimmedRun . $end . "\n\n";
                }
            }
            // this type of token should not have paragraphs applied to it.
            // return the entire matched text.
            return $run;
        } else {
            
            $start = $this->wiki->addToken($this->rule, array(
                'type' => 'start'));
            
            $end = $this->wiki->addToken($this->rule, array(
                'type' => 'end'));
            
            return $start . $trimmedRun . $end . "\n\n";
        }
    }
}

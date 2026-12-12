<?php

/**
 * 
 * @category Text
 * 
 * @package Text_Wiki
 * 
 * @author Michal Frackowiak
 * 
 * @license LGPL
 * 
 * @version $Id$
 * 
 */

/**
 * 
 * Parses alignmnent blocks.
 *
 * @category Text
 * 
 * @package Text_Wiki
 * 
 * @author Michal Frackowiak
 * 
 */

class Text_Wiki_Parse_Divalign extends Text_Wiki_Parse {
    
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
    
    public $regex = '/^\[\[(=|<|>|==)\]\]\n((?:(?R)|.)*?)\[\[\/\\1\]\]$/msi';

    /**
     * 
     * Generates a token entry for the matched text.  Token options are:
     * 
     * 'text' => The full matched text, not including the <code></code> tags.
     * 
     * @access public
     *
     * @param array &$matches The array of matches from parse().
     *
     * @return A delimited token number to be used as a placeholder in
     * the source text.
     *
     */
    
    function process($matches, $inSize = false, $endMode = 'none') {
        $align = $matches[1];
        $content = $matches[2];
        
        $options = array('type' => 'start');
        
        $aligns = array('=' => 'center', '<' => 'left', 
            '>' => 'right', '==' => 'justify');
        
        $align = $aligns[$align];
        
        if (!$align) {
            return;
        }
        
        $options['align'] = $align;
        
        $start = $this->wiki->addToken($this->rule, $options);
        
        // REFCORR180 (#400): detect when this Divalign block was opened inside
        // a Blockquote and closed outside it (unmatched Blockquote:end in body).
        $endOpts = array('type' => 'end');
        $delim = $this->wiki->delim;
        if (strpos($content, $delim) !== false
            && preg_match_all('/' . preg_quote($delim, '/') . '(\d+)' . preg_quote($delim, '/') . '/', $content, $tms)) {
            $bqDepth = 0;
            foreach ($tms[1] as $tidStr) {
                $tok = isset($this->wiki->tokens[(int)$tidStr]) ? $this->wiki->tokens[(int)$tidStr] : null;
                if ($tok !== null && $tok[0] === 'Blockquote' && isset($tok[1]['type'])) {
                    if ($tok[1]['type'] === 'start') {
                        $bqDepth++;
                    } elseif ($tok[1]['type'] === 'end') {
                        $bqDepth--;
                        if ($bqDepth < 0) {
                            $endOpts['crossed_blockquote'] = true;
                            break;
                        }
                    }
                }
            }
        }
        $end = $this->wiki->addToken($this->rule, $endOpts);
        
        // REFCORR227 (#581): when Divalign sits inside an open [[size]] span,
        // live Wikidot wraps standalone Divalign:start in real <p>...</p> rather
        // than silent divalign_shell, so Stage 2 libtidy emits
        // <span style="font-size:...;"><br />\n<br /></span> inside the div.
        // Prepending an empty-rendering Size atom prevents Paragraph's
        // divalign_shell suppression without altering rendered Stage 1 HTML.
        $leadAtom = $inSize
            ? $this->wiki->addToken('Size', array('type' => 'empty'))
            : '';
        // REFCORR232 (#599): when Divalign:end inside an open [[size]]/[[span]]
        // sits in a standalone paragraph run (followed by blank line \n\n) or
        // immediately precedes a consecutive alignment block (single \n),
        // Stage 1 HTML wraps the run starting at </div> in <p>...</p> so Stage 2
        // Tidy places <p><span id="u-..."></span></p> inside the closing <div>.
        // When the following block is a segmented center [[=]] (where Newline's
        // _insertDivalignSegmentBreaks() already supplies the two <br />s),
        // emit an empty <p></p> before Divalign:end so Paragraph does not also
        // wrap the following Divalign:start in an orphan </p>.
        $endAtom = '';
        if ($endMode === 'size_atom') {
            $endAtom = $this->wiki->addToken('Size', array('type' => 'empty'));
        } elseif ($endMode === 'empty_p') {
            $endAtom = $this->wiki->addToken('Span', array('type' => 'start', 'args' => array()))
                . $this->wiki->addToken('Span', array('type' => 'end'))
                . "\n\n";
        }
        return $leadAtom . $start . "\n\n" . $content . "\n\n" . $endAtom . $end;
    
    }

    function parse() {
        do {
            $oldSource = $this->wiki->source;
            $this->wiki->source = $this->_scanDivalign($oldSource);
        } while ($oldSource != $this->wiki->source);
    }

    /**
     * REFCORR16: linear-time scan replacing the whole-document recursive (?R) preg_replace_callback, whose PCRE JIT stack exhaustion silently wiped large documents (measured on real pages in the package 2.1 holdout). The public $regex remains the definitional pattern; the scanner reproduces the pattern's pairing semantics exactly, including PCRE's preference order at each body position (closer first, then a complete nested block, then one character) and its demotion backtrack: a nested block that leaves the enclosing block unclosable is demoted to literal text so the enclosing block can close at the nested block's closer.
     */
    /**
     * REFCORR227 (#581): determine whether an open [[size]] span at $offset
     * requires a real <p>...</p> wrapper around Divalign:start (matching live
     * Wikidot's Stage 1 HTML so Stage 2 libtidy emits the <br /><br /> span).
     * Mirrors Newline::_insertDivalignSegmentBreaks() exclusions:
     *  - Ignore [[size]] spans that leaked out of an enclosing block
     *    (Div, Footnoteitem, Footnoteblock, or literal [[collapsible]]).
     *  - For center alignment (`=`), defer to Newline::_insertDivalignSegmentBreaks()
     *    when an earlier center Divalign already segmented the open [[size]] span.
     */
    private function _needsSizeLeadAtom($src, $offset, $marker) {
        $delim = $this->wiki->delim;
        if ($offset <= 0 || strpos($src, $delim) === false) {
            return false;
        }
        $prefix = substr($src, 0, $offset);
        $q = preg_quote($delim, '/');
        $pattern = '/' . $q . '(\d+)' . $q . '|\[\[(\/)?collapsible(?:\s[^\]]*)?\]\]|\[\[\/\=\]\]/i';
        if (!preg_match_all($pattern, $prefix, $ms, PREG_OFFSET_CAPTURE)) {
            return false;
        }
        static $enclosingBlockRules = array(
            'Div' => true, 'Collapsible' => true,
            'Footnoteitem' => true, 'Footnoteblock' => true,
        );
        $blockBalance = 0;
        $openSizes = array();
        foreach ($ms[0] as $i => $wholem) {
            $text = $wholem[0];
            if ($text[0] === $delim) {
                $tid = (int)$ms[1][$i][0];
                $tok = isset($this->wiki->tokens[$tid]) ? $this->wiki->tokens[$tid] : null;
                if ($tok === null || !isset($tok[1]['type'])) {
                    continue;
                }
                $rule = $tok[0];
                $type = $tok[1]['type'];
                if (isset($enclosingBlockRules[$rule])) {
                    if ($type === 'start') {
                        $blockBalance++;
                    } elseif ($type === 'end') {
                        $blockBalance--;
                        foreach ($openSizes as $k => $st) {
                            if ($blockBalance < $st['block_balance0']) {
                                $openSizes[$k]['crossed'] = true;
                            }
                        }
                    }
                } elseif ($rule === 'Size' || $rule === 'Span') {
                    // REFCORR230 (#587): track both Size and Span inline scopes.
                    if ($type === 'start') {
                        $openSizes[] = array(
                            'rule' => $rule,
                            'block_balance0' => $blockBalance,
                            'crossed' => false,
                            'segmented' => false,
                        );
                    } elseif ($type === 'end') {
                        for ($k = count($openSizes) - 1; $k >= 0; $k--) {
                            if ($openSizes[$k]['rule'] === $rule) {
                                array_splice($openSizes, $k, 1);
                                break;
                            }
                        }
                    }
                } elseif ($rule === 'Divalign' && $type === 'end') {
                    // Already-processed center Divalign:end segments open sizes.
                    $prevTok = isset($this->wiki->tokens[$tid - 1]) ? $this->wiki->tokens[$tid - 1] : null;
                    if ($prevTok && $prevTok[0] === 'Divalign'
                        && isset($prevTok[1]['align']) && $prevTok[1]['align'] === 'center') {
                        foreach ($openSizes as $k => $st) {
                            if (!$st['crossed']) {
                                $openSizes[$k]['segmented'] = true;
                            }
                        }
                    }
                }
            } elseif (strncasecmp($text, '[[/collapsible', 14) === 0) {
                $blockBalance--;
                foreach ($openSizes as $k => $st) {
                    if ($blockBalance < $st['block_balance0']) {
                        $openSizes[$k]['crossed'] = true;
                    }
                }
            } elseif (strncasecmp($text, '[[collapsible', 13) === 0) {
                $blockBalance++;
            } elseif ($text === '[[/=]]') {
                foreach ($openSizes as $k => $st) {
                    if (!$st['crossed']) {
                        $openSizes[$k]['segmented'] = true;
                    }
                }
            }
        }
        $isCenter = ($marker === '=');
        foreach ($openSizes as $st) {
            if ($st['crossed']) {
                continue;
            }
            if ($isCenter && $st['segmented']) {
                return false;
            }
            return true;
        }
        return false;
    }

    /**
     * REFCORR237 (#622): return true when $offset lies inside an already-tokenized
     * enclosing Divalign:start...Divalign:end block (i.e. Pass 2+ nested alignment).
     */
    private function _inEnclosingDivalign($src, $offset) {
        $delim = $this->wiki->delim;
        if ($offset <= 0 || strpos($src, $delim) === false) {
            return false;
        }
        $prefix = substr($src, 0, $offset);
        $q = preg_quote($delim, '/');
        if (!preg_match_all('/' . $q . '(\d+)' . $q . '/', $prefix, $ms)) {
            return false;
        }
        $depth = 0;
        foreach ($ms[1] as $tidStr) {
            $tok = isset($this->wiki->tokens[(int)$tidStr]) ? $this->wiki->tokens[(int)$tidStr] : null;
            if ($tok !== null && $tok[0] === 'Divalign' && isset($tok[1]['type'])) {
                if ($tok[1]['type'] === 'start') {
                    $depth++;
                } elseif ($tok[1]['type'] === 'end' && $depth > 0) {
                    $depth--;
                }
            }
        }
        return $depth > 0;
    }

    /**
     * REFCORR243 (#645): return true when $offset lies inside an already-tokenized
     * open Anchor:start...Anchor:end block.
     */
    private function _inOpenAnchor($src, $offset) {
        $delim = $this->wiki->delim;
        if ($offset <= 0 || strpos($src, $delim) === false) {
            return false;
        }
        $prefix = substr($src, 0, $offset);
        $q = preg_quote($delim, '/');
        if (!preg_match_all('/' . $q . '(\d+)' . $q . '/', $prefix, $ms)) {
            return false;
        }
        $depth = 0;
        foreach ($ms[1] as $tidStr) {
            $tok = isset($this->wiki->tokens[(int)$tidStr]) ? $this->wiki->tokens[(int)$tidStr] : null;
            if ($tok !== null && $tok[0] === 'Anchor' && isset($tok[1]['type'])) {
                if ($tok[1]['type'] === 'start') {
                    $depth++;
                } elseif ($tok[1]['type'] === 'end' && $depth > 0) {
                    $depth--;
                }
            }
        }
        return $depth > 0;
    }

    /**
     * REFCORR241 (#636): return true when an alignment block's body contains an
     * unclosed alignment opener whose matching closer appears after $afterEnd
     * (interleaved/crossed alignment closers such as [[=]]..[[>]]..[[/=]]..[[/>]]).
     */
    private function _hasInterleavedDivalign($body, $src, $afterEnd) {
        if (!preg_match_all('/(?:^|\n)\[\[(=|<|>|==)\]\]\n/', $body, $om)) {
            return false;
        }
        $tail = substr($src, $afterEnd);
        foreach ($om[1] as $marker) {
            $close = '[[/' . $marker . ']]';
            if (strpos($body, $close) === false && strpos($tail, $close) !== false) {
                return true;
            }
        }
        return false;
    }

    private function _scanDivalign($src) {
        $n = strlen($src);
        $out = '';
        $last = 0;
        $pos = 0;
        $memo = array();
        while ($pos < $n) {
            $cand = stripos($src, '[[', $pos);
            if ($cand === false) {
                break;
            }
            if ($cand > 0 && $src[$cand - 1] !== "\n") {
                $pos = $cand + 1;
                continue;
            }
            $m = $this->_divalignBlock($src, $cand, $memo);
            if ($m === false) {
                $pos = $cand + 1;
                continue;
            }
            $inSize = $this->_needsSizeLeadAtom($src, $cand, $m[1][1]);
            $inInlineScope = $inSize || $this->_needsSizeLeadAtom($src, $cand, '>');
            $out .= substr($src, $last, $cand - $last);
            $afterEnd = $m[0];
            $endMode = 'none';
            if ($inInlineScope && $afterEnd < $n && $src[$afterEnd] === "\n") {
                if ($afterEnd + 1 < $n && $src[$afterEnd + 1] === "\n") {
                    $endMode = 'size_atom';
                } elseif (preg_match('/\G\[\[(=|<|>|==)\]\]\n/', $src, $nextM, 0, $afterEnd + 1)) {
                    $nextMarker = $nextM[1];
                    $nextSegmentedCenter = ($nextMarker === '=' && ($m[1][1] === '=' || !$inSize));
                    $endMode = $nextSegmentedCenter ? 'empty_p' : 'size_atom';
                } elseif ($this->_inEnclosingDivalign($src, $cand)
                    || $this->_hasInterleavedDivalign($m[1][2], $src, $afterEnd)) {
                    // REFCORR237 (#622): a nested alignment block inside an open
                    // [[span]]/[[size]] followed by tail text before the outer
                    // alignment closer needs <p>...</p> around Divalign:end + tail
                    // so Stage 2 Tidy preserves the trailing <br /><br /> before </div>.
                    // REFCORR241 (#636): same when alignment closers are interleaved.
                    $endMode = 'size_atom';
                }
            } elseif ($afterEnd < $n && $src[$afterEnd] === "\n"
                && $this->_inEnclosingDivalign($src, $cand)
                && $this->_inOpenAnchor($src, $cand)) {
                // REFCORR243 (#645): nested Divalign inside an open [[a]] whose
                // closing </div> is followed by a scored [[a_]] before the outer
                // Divalign:end needs <p>...</p> so Stage 2 Tidy preserves <br /><br />.
                $endMode = 'size_atom';
            }
            $out .= $this->process($m[1], $inSize, $endMode);
            $last = $m[0];
            $pos = $m[0];
        }
        return $out . substr($src, $last);
    }

    private function _divalignBlock($src, $p, &$memo) {
        $bk = 'b' . $p;
        if (array_key_exists($bk, $memo)) {
            return $memo[$bk];
        }
        if (!preg_match('/\G\[\[(=|<|>|==)\]\]\n/', $src, $om, 0, $p)) {
            return $memo[$bk] = false;
        }
        $marker = $om[1];
        $bodyStart = $p + strlen($om[0]);
        if (strpos($src, '[[/' . $marker . ']]', $bodyStart) === false) {
            return $memo[$bk] = false;
        }
        $c = $this->_divalignBody($src, $bodyStart, $marker, $memo);
        if ($c === false) {
            return $memo[$bk] = false;
        }
        $matches = array(
            substr($src, $p, $c[1] - $p),
            $marker,
            substr($src, $bodyStart, $c[0] - $bodyStart));
        return $memo[$bk] = array($c[1], $matches);
    }

    private function _divalignBody($src, $pos, $marker, &$memo) {
        $sk = 's' . $pos . '|' . $marker;
        if (array_key_exists($sk, $memo)) {
            return $memo[$sk];
        }
        $closer = '[[/' . $marker . ']]';
        $clen = strlen($closer);
        if ($pos + $clen <= strlen($src)
            && substr_compare($src, $closer, $pos, $clen) === 0) {
            $after = $pos + $clen;
            if ($after === strlen($src) || $src[$after] === "\n") {
                // REFCORR123 (#180): scored [[div_]] retains a synthetic trailing
                // newline before its Div end token; on live Wikidot [[/=]] before
                // [[/div]] is not line-terminated and stays literal.
                $beforeScoredDivEnd = false;
                if ($after < strlen($src) && $src[$after] === "\n") {
                    $delim = $this->wiki->delim;
                    $dPos = $after + 1;
                    if ($dPos < strlen($src) && $src[$dPos] === $delim) {
                        $dEnd = strpos($src, $delim, $dPos + 1);
                        if ($dEnd !== false) {
                            $tid = substr($src, $dPos + 1, $dEnd - $dPos - 1);
                            if (ctype_digit($tid) && isset($this->wiki->tokens[(int)$tid])) {
                                $tok = $this->wiki->tokens[(int)$tid];
                                if ($tok[0] === 'Div'
                                    && isset($tok[1]['type']) && $tok[1]['type'] === 'end'
                                    && !empty($tok[1]['scored'])) {
                                    $beforeScoredDivEnd = true;
                                }
                            }
                        }
                    }
                }
                if (!$beforeScoredDivEnd) {
                    return $memo[$sk] = array($pos, $after);
                }
            }
        }
        if ($pos === 0 || $src[$pos - 1] === "\n") {
            $sub = $this->_divalignBlock($src, $pos, $memo);
            if ($sub !== false) {
                $rest = $this->_divalignBody($src, $sub[0], $marker, $memo);
                if ($rest !== false) {
                    return $memo[$sk] = $rest;
                }
            }
        }
        $next = strpos($src, '[[', $pos + 1);
        if ($next === false) {
            return $memo[$sk] = false;
        }
        return $memo[$sk] = $this->_divalignBody($src, $next, $marker, $memo);
    }

}

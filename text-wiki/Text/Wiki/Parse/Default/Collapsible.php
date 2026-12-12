<?php

/**
 * 
 * Creates a collapsible content block.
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
 * Creates a collapsible content block.
 *
 * @category Text
 * 
 * @package Text_Wiki
 * 
 * @author Michal Frackowiak
 * 
 */

class Text_Wiki_Parse_Collapsible extends Text_Wiki_Parse {

    private $collapsibleCount = 0;
    private $sizeDepthPoints = array();
    private $currentMatchOffset = 0;

    function parse()
    {
        $this->collapsibleCount = 0;
        $this->sizeDepthPoints = array();
        $this->currentMatchOffset = 0;

        $delim = $this->wiki->delim;
        $q = preg_quote($delim, '/');
        if ($this->wiki->source !== '' && strpos($this->wiki->source, $delim) !== false
            && preg_match_all('/' . $q . '(\d+)' . $q . '/', $this->wiki->source, $allToks, PREG_OFFSET_CAPTURE)) {
            $depth = 0;
            foreach ($allToks[1] as $idx => $tokMatch) {
                $tid = (int)$tokMatch[0];
                $tok = isset($this->wiki->tokens[$tid]) ? $this->wiki->tokens[$tid] : null;
                if ($tok && $tok[0] === 'Size' && isset($tok[1]['type'])) {
                    if ($tok[1]['type'] === 'start') {
                        $depth++;
                        $this->sizeDepthPoints[] = array($allToks[0][$idx][1], $depth);
                    } elseif ($tok[1]['type'] === 'end') {
                        if ($depth > 0) {
                            $depth--;
                        }
                        $this->sizeDepthPoints[] = array($allToks[0][$idx][1], $depth);
                    }
                }
            }
        }

        $this->wiki->source = preg_replace_callback(
            $this->regex,
            function ($matches) {
                $this->currentMatchOffset = $matches[0][1];
                $plain = array();
                foreach ($matches as $k => $v) {
                    $plain[$k] = is_array($v) ? $v[0] : $v;
                }
                return $this->process($plain);
            },
            $this->wiki->source,
            -1,
            $count,
            PREG_OFFSET_CAPTURE
        );
    }

    private function _outerSizeDepthBefore($offset)
    {
        $depth = 0;
        foreach ($this->sizeDepthPoints as $pt) {
            if ($pt[0] >= $offset) {
                break;
            }
            $depth = $pt[1];
        }
        return $depth;
    }
    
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
    
    public $regex = '/((?:\xFF\d+\xFF)+)?(\n)?\[\[collapsible(\s.*?)?\]\](.*?)\[\[\/collapsible\]\]((?:\xFF\d+\xFF)+)? */msi';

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
    
    function process($matches) {
        
        $content = $matches[4];

        // When a Size span begins immediately at the collapsible opener,
        // transfer font-size to Collapsible's fold labels and re-open any
        // visible-body or trailing part inside valid block boundaries.
        // Unrelated size spans inside a collapsible body must be left alone
        // (news-03-2017 regression guard).
        $labelSize = null;
        $bottomLabelSize = null;
        $delim = $this->wiki->delim;
        $q = preg_quote($delim, '/');
        $sid = null;
        $outerStart = '';
        $removedSuppressedEnd = false;
        // REFCORR221 (#540) & REFCORR224 (#560): inspect trailing run of
        // Size:start tokens in $matches[1] and any already-open outer Size
        // tokens before this match. Transfer font-size only when exactly one
        // Size:start wraps [[collapsible]] with no outer Size already open;
        // when 2+ nested Size:start tokens wrap [[collapsible]] (adjacent or
        // separated by newlines/content), leave $sid = null so Stage 2 libtidy
        // applies live Wikidot's native outer-Size repair.
        $leadSizeIds = array();
        if ($matches[1] !== ''
            && preg_match_all('/' . $q . '(\d+)' . $q . '/', $matches[1], $smAll)) {
            for ($li = count($smAll[1]) - 1; $li >= 0; $li--) {
                $cid = (int)$smAll[1][$li];
                $st = isset($this->wiki->tokens[$cid]) ? $this->wiki->tokens[$cid] : null;
                if ($st && $st[0] === 'Size' && isset($st[1]['type']) && $st[1]['type'] === 'start') {
                    $leadSizeIds[] = $cid;
                } else {
                    break;
                }
            }
        }
        if (count($leadSizeIds) === 1
            && $this->_outerSizeDepthBefore($this->currentMatchOffset) === 0) {
            $sid = $leadSizeIds[0];
        }
        $trailingSizeEnd = '';
        $trailingRest = '';
        $dropTrailingSizeEnd = false;
        if ($sid !== null && isset($matches[5]) && $matches[5] !== ''
            && preg_match('/^(' . $q . '(\d+)' . $q . ')(.*)$/s', $matches[5], $tm)) {
            $trailTok = isset($this->wiki->tokens[(int)$tm[2]])
                ? $this->wiki->tokens[(int)$tm[2]] : null;
            if ($trailTok && $trailTok[0] === 'Size' && isset($trailTok[1]['type'])
                && $trailTok[1]['type'] === 'end') {
                $trailingSizeEnd = $tm[1];
                $trailingRest = $tm[3];
            }
        }
        if ($sid !== null && trim($content) === '' && $trailingSizeEnd !== '') {
            $labelSize = $this->wiki->tokens[$sid][1]['size'];
            $bottomLabelSize = $labelSize;
            $this->wiki->tokens[$sid][1]['type'] = 'suppressed';
            if (preg_match('/^' . $q . '(\d+)' . $q . '$/', $trailingSizeEnd, $tm)) {
                $this->wiki->tokens[(int)$tm[1]][1]['type'] = 'suppressed';
            }
            $trailingSizeEnd = '';
            $dropTrailingSizeEnd = true;
        }
        if ($sid !== null && $labelSize === null) {
            $endPos = null;
            $endId = null;
            $hasNestedSpanOrSize = false;
            if (preg_match_all('/' . $q . '(\d+)' . $q . '/', $content, $ms, PREG_OFFSET_CAPTURE)) {
                $sizeDepth = 1;
                foreach ($ms[1] as $mi => $candidate) {
                    $eid = (int)$candidate[0];
                    $pos = $ms[0][$mi][1];
                    $et = isset($this->wiki->tokens[$eid]) ? $this->wiki->tokens[$eid] : null;
                    if (!$et || !isset($et[1]['type'])) {
                        continue;
                    }
                    if ($et[0] === 'Span' && $et[1]['type'] === 'end') {
                        $hasNestedSpanOrSize = true;
                        continue;
                    }
                    if ($et[0] !== 'Size') {
                        continue;
                    }
                    if ($et[1]['type'] === 'start') {
                        $sizeDepth++;
                        $hasNestedSpanOrSize = true;
                        continue;
                    }
                    if ($et[1]['type'] !== 'end') {
                        continue;
                    }
                    $sizeDepth--;
                    if ($sizeDepth === 0) {
                        $endPos = $pos;
                        $endId = $eid;
                        break;
                    }
                }
            }

            $trimmedContent = trim($content);
            // REFCORR227 (#582): do not rescope Size:start into a single-line
            // body that begins with a downstream line-start block construct
            // (Deflist, List, Table, Center, Tabview, Note, Gallery); inserting
            // a Size token at column 0 prevents those rules from matching.
            $simpleBody = $trimmedContent !== ''
                && strpos($trimmedContent, "\n") === false
                && strpos($trimmedContent, "\r") === false
                && preg_match('/\A(?:: |[*#]+ |= |\|\||\[\[(?:tabview|tabs|note|table|ul_?|ol_?|gallery)\b)/i', $trimmedContent) !== 1;
            $openerOnly = false;
            $rescopeBody = false;
            if ($endPos !== null) {
                $beforeEnd = substr($content, 0, $endPos);
                if (trim($beforeEnd) === '') {
                    $openerOnly = true;
                } elseif ($simpleBody) {
                    $rescopeBody = true;
                }
            } elseif ($simpleBody && !$hasNestedSpanOrSize) {
                // REFCORR242 (#641): when a single-line collapsible body
                // contains a nested [[size]] or [[span]] closer while the outer
                // [[size]] stays open past [[/collapsible]], do not manually
                // rescope or re-open $outerStart after [[/collapsible]]; leave
                // the original outer Size:start intact so Stage 2 libtidy
                // terminates outer-span propagation at the inner </span>.
                $rescopeBody = true;
            }

            if ($openerOnly || $rescopeBody) {
                $labelSize = $this->wiki->tokens[$sid][1]['size'];
                $bottomLabelSize = $endPos === null ? $labelSize : null;
                $this->wiki->tokens[$sid][1]['type'] = 'suppressed';
                if ($openerOnly) {
                    $this->wiki->tokens[$endId][1]['type'] = 'suppressed';
                    $afterEnd = substr($content, $endPos + strlen($delim . $endId . $delim));
                    $nextVisible = ltrim($afterEnd);
                    $ordinaryLead = $nextVisible === ''
                        || preg_match('/\A[|=>+#*:\-]/', $nextVisible) !== 1;
                    $blankSeparated = preg_match('/\A[ \t]*\n[ \t]*\n/', $afterEnd) === 1;
                    if ($ordinaryLead && ($blankSeparated || $afterEnd === '')) {
                        $endPlaceholder = $delim . $endId . $delim;
                        $content = substr($content, 0, $endPos)
                            . substr($content, $endPos + strlen($endPlaceholder));
                        $removedSuppressedEnd = true;
                    }
                } elseif ($endPos !== null) {
                    $beforeEnd = substr($content, 0, $endPos);
                    if (preg_match('/\S/', $beforeEnd, $first, PREG_OFFSET_CAPTURE)) {
                        $insertAt = $first[0][1];
                        // REFCORR172 (#367): when [[collapsible ...]] has trailing
                        // horizontal whitespace before \n, keep the resulting <br />
                        // inside the rescoped Size span.
                        if (preg_match('/\A[ \t]+\r?\n/', $beforeEnd)) {
                            $insertAt = 0;
                        }
                        $innerStart = $this->wiki->addToken('Size', array(
                            'size' => $labelSize,
                            'type' => 'start'
                        ));
                        $content = substr($content, 0, $insertAt)
                            . $innerStart
                            . substr($content, $insertAt);
                    }
                } elseif (preg_match('/\S/', $content, $first, PREG_OFFSET_CAPTURE)) {
                    $innerStart = $this->wiki->addToken('Size', array(
                        'size' => $labelSize,
                        'type' => 'start'
                    ));
                    $innerEnd = $this->wiki->addToken('Size', array('type' => 'end'));
                    $insertStart = $first[0][1];
                    // REFCORR172 (#367): when [[collapsible ...]] has trailing
                    // horizontal whitespace before \n, keep the resulting <br />
                    // inside the rescoped Size span.
                    if (preg_match('/\A[ \t]+\r?\n/', $content)) {
                        $insertStart = 0;
                    }
                    $lastPos = null;
                    if (preg_match_all('/\S/', $content, $visible, PREG_OFFSET_CAPTURE)) {
                        $lastPos = $visible[0][count($visible[0]) - 1][1] + 1;
                    }
                    $content = substr($content, 0, $insertStart)
                        . $innerStart
                        . substr($content, $insertStart, $lastPos - $insertStart)
                        . $innerEnd
                        . substr($content, $lastPos);
                    $outerStart = $this->wiki->addToken('Size', array(
                        'size' => $labelSize,
                        'type' => 'start'
                    ));
                }
            }
        }

        $firstLine = preg_split('/\r\n|\r|\n/', $content, 2)[0];
        if (preg_match_all('/' . $q . '(\d+)' . $q . '/', $firstLine, $htokens)) {
            $firstLineIds = array_flip($htokens[1]);
            foreach ($htokens[1] as $hid) {
                $htok = isset($this->wiki->tokens[(int)$hid])
                    ? $this->wiki->tokens[(int)$hid] : null;
                if ($htok && $htok[0] === 'Heading'
                    && isset($htok[1]['type']) && $htok[1]['type'] === 'end'
                    && !isset($firstLineIds[(string)((int)$hid - 1)])) {
                    $this->wiki->tokens[(int)$hid][1]['collapsible_crossing'] = true;
                }
            }
        }

        $attr = $this->getAttrs(trim($matches[3]));

        $options = array('args' => $attr, 'type' => 'start',
            'count' => $this->collapsibleCount, 'label_size' => $labelSize);

        if ($sid !== null && $matches[2] !== ''
            && $this->wiki->tokens[$sid][1]['type'] !== 'suppressed') {
            $options['leading_size_newline'] = $this->wiki->tokens[$sid][1]['size'];
        }
        $start = $this->wiki->addToken($this->rule, $options);

        $end = $this->wiki->addToken($this->rule, array(
            'args' => $attr, 'type' => 'end',
            'count' => $this->collapsibleCount, 'label_size' => $bottomLabelSize));
        $this->collapsibleCount++;
        $trailing = $dropTrailingSizeEnd ? $trailingRest : (isset($matches[5]) ? $matches[5] : '');
        if ($removedSuppressedEnd) {
            $content = ltrim($content, "\n");
        }
        return $matches[1] . $matches[2] . $matches[2] . $start . "\n\n" . $content . "\n\n" . $end . $outerStart . $trailing;
    
    }

}

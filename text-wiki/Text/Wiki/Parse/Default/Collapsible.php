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
    
    public $regex = '/(\xFF\d+\xFF)?(\n)?\[\[collapsible(\s.*?)?\]\](.*?)\[\[\/collapsible\]\](\xFF\d+\xFF)? *(?:(?=(\n{3}[*#] )))?/msi';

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
        $listFollowerContext = isset($matches[6]) ? $matches[6] : '';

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
        if ($matches[1] !== ''
            && preg_match('/^' . $q . '(\d+)' . $q . '$/', $matches[1], $sm)) {
            $candidateSid = (int)$sm[1];
            $st = isset($this->wiki->tokens[$candidateSid])
                ? $this->wiki->tokens[$candidateSid] : null;
            if ($st && $st[0] === 'Size' && isset($st[1]['type'])
                && $st[1]['type'] === 'start') {
                $sid = $candidateSid;
            }
        }
        $trailingSizeEnd = '';
        $dropTrailingSizeEnd = false;
        if ($sid !== null && isset($matches[5]) && $matches[5] !== ''
            && preg_match('/^' . $q . '(\d+)' . $q . '$/', $matches[5], $tm)) {
            $trailTok = isset($this->wiki->tokens[(int)$tm[1]])
                ? $this->wiki->tokens[(int)$tm[1]] : null;
            if ($trailTok && $trailTok[0] === 'Size' && isset($trailTok[1]['type'])
                && $trailTok[1]['type'] === 'end') {
                $trailingSizeEnd = $matches[5];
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
            if (preg_match_all('/' . $q . '(\d+)' . $q . '/', $content, $ms, PREG_OFFSET_CAPTURE)) {
                $sizeDepth = 1;
                foreach ($ms[1] as $mi => $candidate) {
                    $eid = (int)$candidate[0];
                    $pos = $ms[0][$mi][1];
                    $et = isset($this->wiki->tokens[$eid]) ? $this->wiki->tokens[$eid] : null;
                    if (!$et || $et[0] !== 'Size' || !isset($et[1]['type'])) {
                        continue;
                    }
                    if ($et[1]['type'] === 'start') {
                        $sizeDepth++;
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
            $simpleBody = $trimmedContent !== ''
                && strpos($trimmedContent, "\n") === false
                && strpos($trimmedContent, "\r") === false;
            $openerOnly = false;
            $rescopeBody = false;
            if ($endPos !== null) {
                $beforeEnd = substr($content, 0, $endPos);
                if (trim($beforeEnd) === '') {
                    $openerOnly = true;
                } elseif ($simpleBody) {
                    $rescopeBody = true;
                }
            } elseif ($simpleBody) {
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

        $headingEndInsideContent = '';
        $moveHeadingEndInside = false;
        if ($matches[1] !== ''
            && preg_match('/^' . $q . '(\d+)' . $q . '$/', $matches[1], $lm)) {
            $leadTok = isset($this->wiki->tokens[(int)$lm[1]])
                ? $this->wiki->tokens[(int)$lm[1]] : null;
            if ($leadTok && $leadTok[0] === 'Heading'
                && isset($leadTok[1]['type'])
                && ($leadTok[1]['type'] === 'start' || $leadTok[1]['type'] === 'start-notoc')) {
                $firstLine = preg_split('/\r\n|\r|\n/', $content, 2)[0];
                if (preg_match_all('/' . $q . '(\d+)' . $q . '/', $firstLine, $htokens)) {
                    foreach ($htokens[1] as $hid) {
                        $htok = isset($this->wiki->tokens[(int)$hid])
                            ? $this->wiki->tokens[(int)$hid] : null;
                        if ($htok && $htok[0] === 'Heading'
                            && isset($htok[1]['type']) && $htok[1]['type'] === 'end') {
                            $this->wiki->tokens[(int)$hid][1]['collapsible_crossing'] = true;
                        }
                    }
                }
                if ($listFollowerContext !== '' && trim($content) !== ''
                    && strpos($content, "\n") === false && strpos($content, "\r") === false
                    && isset($matches[5]) && preg_match('/^' . $q . '(\d+)' . $q . '$/', $matches[5], $hm)) {
                    $htok = isset($this->wiki->tokens[(int)$hm[1]])
                        ? $this->wiki->tokens[(int)$hm[1]] : null;
                    if ($htok && $htok[0] === 'Heading'
                        && isset($htok[1]['type']) && $htok[1]['type'] === 'end') {
                        $this->wiki->tokens[(int)$hm[1]][1]['collapsible_crossing'] = true;
                        $headingEndInsideContent = $matches[5];
                        $moveHeadingEndInside = true;
                    }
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
        $trailing = (!$dropTrailingSizeEnd && isset($matches[5])) ? $matches[5] : '';
        if ($moveHeadingEndInside) {
            $trailing = '';
        }
        if ($removedSuppressedEnd) {
            $content = ltrim($content, "\n");
        }
        return $matches[1] . $matches[2] . $matches[2] . $start . "\n\n" . $content . $headingEndInsideContent . "\n\n" . $end . $outerStart . $trailing;
    
    }

}

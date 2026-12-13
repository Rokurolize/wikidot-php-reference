<?php

/**
* 
* Parses for table markup.
* 
* @category Text
* 
* @package Text_Wiki
* 
* @author Paul M. Jones <pmjones@php.net>
* 
* @license LGPL
* 
* @version $Id$
* 
*/

/**
* 
* Parses for table markup.
* 
* This class implements a Text_Wiki_Parse to find source text marked as a
* set of table rows, where a line start and ends with double-pipes (||)
* and uses double-pipes to separate table cells.  The rows must be on
* sequential lines (no blank lines between them) -- a blank line
* indicates the beginning of a new table.
*
* @category Text
* 
* @package Text_Wiki
* 
* @author Paul M. Jones <pmjones@php.net>
* 
*/

class Text_Wiki_Parse_Table extends Text_Wiki_Parse {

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
    
    public $regex = '/\n((\|\|).*)(\n)(?!(\|\|))/Us';

    protected $insideExplicitLi = false;

    /**
     * Track whether each matched pipe table sits inside an open explicit [[li]]
     * so trailing text on the next line inside the same [[li]] is not split into
     * a separate <p> by a synthetic blank line (REFCORR161 #325).
     */
    function parse()
    {
        $source = $this->wiki->source;
        if (strpos($source, '||') === false) {
            return;
        }
        $delim = $this->wiki->delim;
        $d = preg_quote($delim, '/');
        if (strpos($source, $delim) !== false) {
            $self = $this;
            // REFCORR316 (#926) + REFCORR318 (#931) + REFCORR319 (#933) + REFCORR320 (#936):
            // iteratively collapse both void-block (----/~~~~) and Heading token pairs
            // wrapped inside consecutive or interleaved scored [[a_]] blocks after a
            // pipe-table row (preserving trailing newlines before ----/~~~~/etc., and
            // restoring the space before the first heading when the collapsed chain ends
            // at EOF so literal `|| ... || <a ...></a>` matches live Wikidot).
            $collapsedAtEof = false;
            for ($iter = 0; $iter < 32; $iter++) {
                $prevSrc = $source;
                $source = preg_replace_callback(
                    '/^([ \t]*\|\|[^\n]*' . $d . '(\d+)' . $d . ')\n+(' . $d . '(\d+)' . $d . ')(?:\n+(' . $d . '(\d+)' . $d . ')(\n*\z)?)?/m',
                    function ($m) use ($self) {
                        $aId = (int)$m[2];
                        $bId = (int)$m[4];
                        $aTok = isset($self->wiki->tokens[$aId]) ? $self->wiki->tokens[$aId] : null;
                        $bTok = isset($self->wiki->tokens[$bId]) ? $self->wiki->tokens[$bId] : null;
                        if ($aTok === null || $bTok === null
                            || $aTok[0] !== 'Anchor'
                            || !isset($aTok[1]['type']) || ($aTok[1]['type'] !== 'end' && $aTok[1]['type'] !== 'scored_tail_end')
                            || empty($aTok[1]['scored'])
                            || !empty($aTok[1]['scored_bq_wrap'])
                            || !in_array($bTok[0], array('Clearfloat', 'Horiz'), true)) {
                            return $m[0];
                        }
                        if (isset($m[5]) && $m[5] !== '') {
                            $cId = (int)$m[6];
                            $cTok = isset($self->wiki->tokens[$cId]) ? $self->wiki->tokens[$cId] : null;
                            if ($cTok !== null
                                && $cTok[0] === 'Anchor'
                                && isset($cTok[1]['type']) && $cTok[1]['type'] === 'literal'
                                && !empty($cTok[1]['scored'])
                                && !empty($cTok[1]['scored_bq_wrap'])) {
                                return $m[1] . $m[3] . $m[5];
                            }
                        }
                        return $m[0];
                    },
                    $source
                );
                if ($source !== $prevSrc) {
                    continue;
                }
                $source = preg_replace_callback(
                    '/^([ \t]*\|\|[^\n]*' . $d . '(\d+)' . $d . ')\n+(' . $d . '(\d+)' . $d . '[^\n]*' . $d . '(\d+)' . $d . ')(?:\n+(' . $d . '(\d+)' . $d . ')(\n*\z)?)?/m',
                    function ($m) use ($self, $iter, &$collapsedAtEof) {
                        $sTok = isset($self->wiki->tokens[(int)$m[2]]) ? $self->wiki->tokens[(int)$m[2]] : null;
                        $hStart = isset($self->wiki->tokens[(int)$m[4]]) ? $self->wiki->tokens[(int)$m[4]] : null;
                        $hEnd = isset($self->wiki->tokens[(int)$m[5]]) ? $self->wiki->tokens[(int)$m[5]] : null;
                        if ($sTok === null || $hStart === null || $hEnd === null) {
                            return $m[0];
                        }
                        if ($sTok[0] !== 'Anchor' || empty($sTok[1]['scored']) || empty($sTok[1]['scored_bq_wrap'])
                            || !isset($sTok[1]['type']) || $sTok[1]['type'] !== 'start') {
                            return $m[0];
                        }
                        if ($hStart[0] !== 'Heading' || !isset($hStart[1]['type'])
                            || ($hStart[1]['type'] !== 'start' && $hStart[1]['type'] !== 'start-notoc')) {
                            return $m[0];
                        }
                        if ($hEnd[0] !== 'Heading' || !isset($hEnd[1]['type']) || $hEnd[1]['type'] !== 'end') {
                            return $m[0];
                        }
                        if (isset($m[6]) && $m[6] !== '') {
                            $eTok = isset($self->wiki->tokens[(int)$m[7]]) ? $self->wiki->tokens[(int)$m[7]] : null;
                            if ($eTok !== null && $eTok[0] === 'Anchor' && !empty($eTok[1]['scored'])
                                && !empty($eTok[1]['scored_bq_wrap'])
                                && isset($eTok[1]['type']) && $eTok[1]['type'] === 'end') {
                                if (!empty($m[8])) {
                                    $collapsedAtEof = true;
                                }
                                $sep = ($iter === 0 && !empty($m[8])) ? ' ' : '';
                                return $m[1] . $sep . $m[3] . $m[6];
                            }
                            $tail = substr($m[0], strlen($m[1]) + strspn(substr($m[0], strlen($m[1])), "\n") + strlen($m[3]));
                            return $m[1] . $m[3] . $tail;
                        }
                        return $m[1] . $m[3];
                    },
                    $source
                );
                if ($source === $prevSrc) {
                    break;
                }
            }
            if ($collapsedAtEof) {
                $source = preg_replace_callback(
                    '/^([ \t]*\|\|[^\n]*?' . $d . '(\d+)' . $d . ')(' . $d . '(\d+)' . $d . '[^\n]*\z)/m',
                    function ($m) use ($self) {
                        $sTok = isset($self->wiki->tokens[(int)$m[2]]) ? $self->wiki->tokens[(int)$m[2]] : null;
                        $hStart = isset($self->wiki->tokens[(int)$m[4]]) ? $self->wiki->tokens[(int)$m[4]] : null;
                        if ($sTok !== null && $hStart !== null
                            && $sTok[0] === 'Anchor' && !empty($sTok[1]['scored']) && !empty($sTok[1]['scored_bq_wrap'])
                            && isset($sTok[1]['type']) && $sTok[1]['type'] === 'start'
                            && $hStart[0] === 'Heading' && isset($hStart[1]['type'])
                            && ($hStart[1]['type'] === 'start' || $hStart[1]['type'] === 'start-notoc')) {
                            return $m[1] . ' ' . $m[3];
                        }
                        return $m[0];
                    },
                    $source
                );
            }
        }
        $offset = 0;
        $out = '';
        $liDepth = 0;
        $listDepth = 0;
        while (preg_match($this->regex, $source, $matches, PREG_OFFSET_CAPTURE, $offset)) {
            $matchPos = $matches[0][1];
            $matchStr = $matches[0][0];
            $gap = substr($source, $offset, $matchPos - $offset);
            if (strpos($gap, $delim) !== false && preg_match_all('/' . $d . '(\d+)' . $d . '/', $gap, $tm)) {
                foreach ($tm[1] as $tid) {
                    $tok = isset($this->wiki->tokens[(int)$tid]) ? $this->wiki->tokens[(int)$tid] : null;
                    if ($tok !== null && $tok[0] === 'List' && isset($tok[1]['type'])) {
                        if ($tok[1]['type'] === 'explicit_item_start') {
                            $liDepth++;
                        } elseif ($tok[1]['type'] === 'explicit_item_end' && $liDepth > 0) {
                            $liDepth--;
                        } elseif ($tok[1]['type'] === 'explicit_list_start') {
                            $listDepth++;
                        } elseif ($tok[1]['type'] === 'explicit_list_end' && $listDepth > 0) {
                            $listDepth--;
                        }
                    }
                }
            }
            $liDepthBefore = $liDepth;
            $listDepthBefore = $listDepth;
            $matchClosesLi = false;
            $matchClosesList = false;
            if (strpos($matchStr, $delim) !== false && preg_match_all('/' . $d . '(\d+)' . $d . '/', $matchStr, $tm2)) {
                foreach ($tm2[1] as $tid) {
                    $tok = isset($this->wiki->tokens[(int)$tid]) ? $this->wiki->tokens[(int)$tid] : null;
                    if ($tok !== null && $tok[0] === 'List' && isset($tok[1]['type'])) {
                        if ($tok[1]['type'] === 'explicit_item_start') {
                            $liDepth++;
                        } elseif ($tok[1]['type'] === 'explicit_item_end') {
                            $matchClosesLi = true;
                            if ($liDepth > 0) {
                                $liDepth--;
                            }
                        } elseif ($tok[1]['type'] === 'explicit_list_start') {
                            $listDepth++;
                        } elseif ($tok[1]['type'] === 'explicit_list_end') {
                            $matchClosesList = true;
                            if ($listDepth > 0) {
                                $listDepth--;
                            }
                        }
                    }
                }
            }
            $this->insideExplicitLi = (!$matchClosesLi && !$matchClosesList
                && ($liDepthBefore > 0 || $listDepthBefore > 0)
                && !$this->explicitListHasTrailingContent(
                    $source,
                    $matchPos + strlen($matchStr),
                    $listDepth,
                    $delim,
                    $d
                ));
            $plainMatches = array();
            foreach ($matches as $k => $v) {
                $plainMatches[$k] = $v[0];
            }
            $out .= $gap . $this->process($plainMatches);
            $offset = $matchPos + strlen($matchStr);
            // REFCORR177 (#390): inside an explicit list, Table::process() omits
            // trailing newlines; consume any immediately following blank-line
            // newlines (unless leading into Blockquote:end, REFCORR170 #361) so
            // Newline does not emit a spurious <br /> after </table>.
            if ($this->insideExplicitLi && $offset < strlen($source) && $source[$offset] === "\n") {
                $afterNlPos = $offset;
                while ($afterNlPos < strlen($source) && $source[$afterNlPos] === "\n") {
                    $afterNlPos++;
                }
                $nextIsBqEnd = (preg_match('/\G' . $d . '(\d+)' . $d . '/', $source, $bqm, 0, $afterNlPos) === 1
                    && isset($this->wiki->tokens[(int)$bqm[1]])
                    && $this->wiki->tokens[(int)$bqm[1]][0] === 'Blockquote'
                    && isset($this->wiki->tokens[(int)$bqm[1]][1]['type'])
                    && $this->wiki->tokens[(int)$bqm[1]][1]['type'] === 'end');
                if (!$nextIsBqEnd) {
                    $offset = $afterNlPos;
                }
            }
        }
        $this->insideExplicitLi = false;
        $this->wiki->source = $out . substr($source, $offset);
    }

    /**
     * REFCORR179 (#397): check whether the enclosing explicit list's closing
     * explicit_list_end is immediately followed on the same line by non-whitespace
     * trailing content (e.g. spliced prose after [[/ul]]). When trailing content
     * follows, live Wikidot's Table::process() trailing \n\n splits the post-table
     * tail into a <p>-wrapped run instead of leaving it bare.
     */
    protected function explicitListHasTrailingContent($source, $startOffset, $listDepth, $delim, $d)
    {
        if ($listDepth <= 0) {
            return false;
        }
        $pos = $startOffset;
        $len = strlen($source);
        $depth = $listDepth;
        $endPos = null;
        while ($pos < $len) {
            $nextDelim = strpos($source, $delim, $pos);
            if ($nextDelim === false) {
                return false;
            }
            $closeDelim = strpos($source, $delim, $nextDelim + 1);
            if ($closeDelim === false) {
                return false;
            }
            $idStr = substr($source, $nextDelim + 1, $closeDelim - $nextDelim - 1);
            $pos = $closeDelim + 1;
            if (!ctype_digit($idStr) || !isset($this->wiki->tokens[(int)$idStr])) {
                continue;
            }
            $tok = $this->wiki->tokens[(int)$idStr];
            if ($tok[0] === 'List' && isset($tok[1]['type'])) {
                if ($tok[1]['type'] === 'explicit_list_start') {
                    $depth++;
                } elseif ($tok[1]['type'] === 'explicit_list_end') {
                    $depth--;
                    if ($depth <= 0) {
                        $endPos = $pos;
                        break;
                    }
                }
            }
        }
        if ($endPos === null || $endPos >= $len) {
            return false;
        }
        $nlPos = strpos($source, "
", $endPos);
        $lineTail = ($nlPos === false) ? substr($source, $endPos) : substr($source, $endPos, $nlPos - $endPos);
        $stripped = preg_replace('/' . $d . '\d+' . $d . '/', '', $lineTail);
        return (trim($stripped) !== '');
    }

    /**
    * 
    * Generates a replacement for the matched text.
    * 
    * Token options are:
    * 
    * 'type' =>
    *     'table_start' : the start of a bullet list
    *     'table_end'   : the end of a bullet list
    *     'row_start' : the start of a number list
    *     'row_end'   : the end of a number list
    *     'cell_start'   : the start of item text (bullet or number)
    *     'cell_end'     : the end of item text (bullet or number)
    * 
    * 'cols' => the number of columns in the table (for 'table_start')
    * 
    * 'rows' => the number of rows in the table (for 'table_start')
    * 
    * 'span' => column span (for 'cell_start')
    * 
    * 'attr' => column attribute flag (for 'cell_start')
    * 
    * @access public
    *
    * @param array &$matches The array of matches from parse().
    *
    * @return A series of text and delimited tokens marking the different
    * table elements and cell text.
    *
    */
    
    function process($matches)
    {
        // our eventual return value
        $return = '';
        
        // the number of columns in the table
        $num_cols = 0;
        
        // the number of rows in the table
        $num_rows = 0;

        // R2-Table correction C2: a row that produces no content cell still
        // owns one empty cell. Live probe p03 shows that this empty cell has
        // span one even when the row is made of several bare pipe pairs, so
        // the span accumulated from those pairs is deliberately not carried
        // into the empty cell. Spans from empty cells are still carried into
        // a following content cell, which pins such as simple and
        // simple-aligned-colspan require.
        
        // rows are separated by newlines in the matched text
        $rows = explode("\n", $matches[1]);
        $trailingClosers = '';
        
        // loop through each row
        foreach ($rows as $rowIdx => $row) {
            
            // increase the row count
            $num_rows ++;
            
            // start a new row
            $return .= $this->wiki->addToken(
                $this->rule,
                array('type' => 'row_start')
            );
            
            // cells are separated by double-pipes
            $cell = explode("||", $row);
            
            // get the number of cells (columns) in this row
            $last = count($cell) - 1;
            // REFCORR95 (#2500 p13) / REFCORR131 (#221) / REFCORR144 (#261):
            // when a simple table ends an explicit [[li]], List has already placed
            // explicit_item_end / explicit_list_end tokens after the final `||` on
            // the last row. ExplicitListParser may also append post-list tokens
            // (Newline, explicit_br_no_nl, explicit_raw_nl) or spliced following
            // prose directly after explicit_list_end on that same line. Preserve
            // the leading list closers when nothing non-whitespace follows, and
            // preserve both the closers and the post-list tail when the leading
            // closer run terminates with explicit_list_end; when a following
            // [[li]]...[[/li]] is swallowed after explicit_item_end (#221), live
            // Wikidot drops the entire tail including the trailing closers.
            if ($rowIdx === count($rows) - 1 && $last >= 1 && $cell[$last] !== ''
                && strpos($cell[$last], $this->wiki->delim) !== false) {
                $d = preg_quote($this->wiki->delim, '/');
                $candidateClosers = '';
                $lastCloserType = null;
                $pos = 0;
                $len = strlen($cell[$last]);
                while ($pos < $len) {
                    if (preg_match('/\G[ \t]*' . $d . '(\d+)' . $d . '/', $cell[$last], $m, 0, $pos)) {
                        $tid = $m[1];
                        $tok = isset($this->wiki->tokens[(int)$tid]) ? $this->wiki->tokens[(int)$tid] : null;
                        if ($tok !== null && $tok[0] === 'List' && isset($tok[1]['type'])
                            && ($tok[1]['type'] === 'explicit_item_end' || $tok[1]['type'] === 'explicit_list_end')) {
                            $candidateClosers .= $this->wiki->delim . $tid . $this->wiki->delim;
                            $lastCloserType = $tok[1]['type'];
                            $pos += strlen($m[0]);
                            continue;
                        }
                    }
                    break;
                }
                $remainder = substr($cell[$last], $pos);
                if ($candidateClosers !== '') {
                    if (trim($remainder) === '') {
                        $trailingClosers .= $candidateClosers;
                    } elseif ($lastCloserType === 'explicit_list_end') {
                        $trailingClosers .= $candidateClosers . $remainder;
                    }
                }
            }
            
            // is this more than the current column count?
            // (we decrease by 1 because we never use cell zero)
            if ($last - 1 > $num_cols) {
                // increase the column count
                $num_cols = $last - 1;
            }
            
            // by default, cells span only one column (their own)
            $span = 1;

            // ignore cell zero, and ignore the "last" cell; cell zero
            // is before the first double-pipe, and the "last" cell is
            // after the last double-pipe. both are always empty.
            for ($i = 1; $i < $last; $i ++) {
                
                // if there is no content at all, then it's an instance
                // of two sets of || next to each other, indicating a
                // span.
                if ($cell[$i] == '') {
                    
                    // add to the span and loop to the next cell
                    $span += 1;
                    continue;
                    
                } else {
                    
                    // this cell has content.

                    // find any special "attr"ibute cell markers
                    if (substr($cell[$i], 0, 2) == '> ') {
                        // right-align
                        $attr = 'right';
                        $cell[$i] = substr($cell[$i], 2);
                    } elseif (substr($cell[$i], 0, 2) == '= ') {
                        // center-align
                        $attr = 'center';
                        $cell[$i] = substr($cell[$i], 2);
                    } elseif (substr($cell[$i], 0, 2) == '< ') {
                        // left-align
                        $attr = 'left';
                        $cell[$i] = substr($cell[$i], 2);
                    } elseif (substr($cell[$i], 0, 2) == '~ ') {
                        $attr = 'header';
                        $cell[$i] = substr($cell[$i], 2);
                    } else {
                        $attr = null;
                    }
                    
                    $edgeLead = preg_match('/^[ \t]/', $cell[$i]) === 1;
                    $edgeTrail = preg_match('/[ \t]$/', $cell[$i]) === 1;

                    // start a new cell...
                    $return .= $this->wiki->addToken(
                        $this->rule, 
                        array (
                            'type' => 'cell_start',
                            'attr' => $attr,
                            'span' => $span,
                            'edge_lead' => $edgeLead,
                            'edge_trail' => $edgeTrail
                        )
                    );
                    
                    // ...add the content.
                    $return .= trim($cell[$i]);
                    
                    // ...and end the cell.
                    $return .= $this->wiki->addToken(
                        $this->rule, 
                        array (
                            'type' => 'cell_end',
                            'attr' => $attr,
                            'span' => $span,
                            'edge_trail' => $edgeTrail
                        )
                    );
                    
                    // reset the span.
                    $span = 1;
                }
                    
            }

            
            // end the row
            $return .= $this->wiki->addToken(
                $this->rule,
                array('type' => 'row_end')
            );
            
        }
        
        // wrap the return value in start and end tokens 
        $return =
            $this->wiki->addToken(
                $this->rule,
                array(
                    'type' => 'table_start',
                    'rows' => $num_rows,
                    'cols' => $num_cols
                )
            )
            . $return .
            $this->wiki->addToken(
                $this->rule,
                array(
                    'type' => 'table_end'
                )
            );
        
        // we're done!
        if ($trailingClosers !== '') {
            return "\n$return" . $trailingClosers . "\n";
        }
        if ($this->insideExplicitLi) {
            return "\n$return";
        }
        return "\n$return\n\n";
    }
}

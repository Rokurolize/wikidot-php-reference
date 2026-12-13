<?php

/**
* 
* Parses for definition lists.
* 
* @category Text
* 
* @package Text_Wiki
* 
* @author Paul M. Jones <pmjones@php.net>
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
* Parses for definition lists.
* 
* This class implements a Text_Wiki_Parse to find source text marked as a
* definition list.  In short, if a line starts with ':' then it is a
* definition list item; another ':' on the same line indicates the end
* of the definition term and the beginning of the definition narrative.
* The list items must be on sequential lines (no blank lines between
* them) -- a blank line indicates the beginning of a new list.
*
* @category Text
* 
* @package Text_Wiki
* 
* @author Paul M. Jones <pmjones@php.net>
* 
* @author Michal Frackowiak
* 
*/

class Text_Wiki_Parse_Deflist extends Text_Wiki_Parse {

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
    
    public $regex = '/\n((: ).*\n)(?!(: |\n))/Us';

    /**
    *
    * Collapses newlines between a `: ` deflist line ending in a scored
    * [[a_]] closer and an immediately following Div/Collapsible/Note start
    * token before matching deflists (REFCORR306 / #892).
    *
    */
    function parse()
    {
        $delim = $this->wiki->delim;
        if (strpos($this->wiki->source, $delim) !== false) {
            $delimQ = preg_quote($delim, '/');
            $self = $this;
            // REFCORR316 (#926) + REFCORR318 (#931) + REFCORR319 (#933) + REFCORR320 (#936):
            // iteratively collapse both void-block/container and Heading token pairs wrapped
            // inside consecutive or interleaved scored [[a_]] blocks after `: `.
            for ($iter = 0; $iter < 32; $iter++) {
                $prevSrc = $this->wiki->source;
                $this->wiki->source = preg_replace_callback(
                    '/^([ \t]*: [^\n]*' . $delimQ . '(\d+)' . $delimQ . ')\n+(' . $delimQ . '(\d+)' . $delimQ . ')(?:\n+(' . $delimQ . '(\d+)' . $delimQ . ')(\n*\z)?)?/m',
                    function ($m) use ($self) {
                        $aId = (int)$m[2];
                        $bId = (int)$m[4];
                        $aTok = isset($self->wiki->tokens[$aId]) ? $self->wiki->tokens[$aId] : null;
                        $bTok = isset($self->wiki->tokens[$bId]) ? $self->wiki->tokens[$bId] : null;
                        if ($aTok === null || $bTok === null
                            || ($aTok[0] !== 'Anchor' && $aTok[0] !== 'Span')
                            || !isset($aTok[1]['type']) || ($aTok[1]['type'] !== 'end' && $aTok[1]['type'] !== 'scored_tail_end')
                            || empty($aTok[1]['scored'])
                            || !empty($aTok[1]['scored_bq_wrap'])) {
                            return $m[0];
                        }
                        $isVoidBlock = in_array($bTok[0], array('Clearfloat', 'Horiz'), true);
                        $isContainer = in_array($bTok[0], array('Collapsible', 'Div', 'Note'), true)
                            && isset($bTok[1]['type']) && $bTok[1]['type'] === 'start';
                        if (!$isVoidBlock && !$isContainer) {
                            return $m[0];
                        }
                        // REFCORR314 (#920): when a scored [[a_]] wraps a void block
                        // (---- / ~~~~) after a `: ` deflist line, Anchor emits a
                        // scored_bq_wrap literal sentinel after the void block.
                        // Collapse the newlines between the void block and sentinel too
                        // so Deflist absorbs any following text on the sentinel line
                        // into <dd>, and strip trailing EOF newlines when the sentinel
                        // sits at EOF so Deflist leaves the line literal (matching live).
                        if ($isVoidBlock && isset($m[5]) && $m[5] !== '') {
                            $cId = (int)$m[6];
                            $cTok = isset($self->wiki->tokens[$cId]) ? $self->wiki->tokens[$cId] : null;
                            if ($cTok !== null
                                && $cTok[0] === 'Anchor'
                                && isset($cTok[1]['type']) && $cTok[1]['type'] === 'literal'
                                && !empty($cTok[1]['scored'])
                                && !empty($cTok[1]['scored_bq_wrap'])) {
                                return $m[1] . $m[3] . $m[5];
                            }
                            $tail = substr($m[0], strlen($m[1]) + strspn(substr($m[0], strlen($m[1])), "\n") + strlen($m[3]));
                            return $m[1] . $m[3] . $tail;
                        }
                        $tail = substr($m[0], strlen($m[1]) + strspn(substr($m[0], strlen($m[1])), "\n") + strlen($m[3]));
                        return $m[1] . $m[3] . $tail;
                    },
                    $this->wiki->source
                );
                if ($this->wiki->source !== $prevSrc) {
                    continue;
                }
                $this->wiki->source = preg_replace_callback(
                    '/^([ \t]*: [^\n]*' . $delimQ . '(\d+)' . $delimQ . ')\n+(' . $delimQ . '(\d+)' . $delimQ . '[^\n]*' . $delimQ . '(\d+)' . $delimQ . ')(?:\n+(' . $delimQ . '(\d+)' . $delimQ . ')(\n*\z)?)?/m',
                    function ($m) use ($self, $iter, $delim) {
                        $sTok = isset($self->wiki->tokens[(int)$m[2]]) ? $self->wiki->tokens[(int)$m[2]] : null;
                        $hStart = isset($self->wiki->tokens[(int)$m[4]]) ? $self->wiki->tokens[(int)$m[4]] : null;
                        $hEnd = isset($self->wiki->tokens[(int)$m[5]]) ? $self->wiki->tokens[(int)$m[5]] : null;
                        if ($sTok === null || $hStart === null || $hEnd === null) {
                            return $m[0];
                        }
                        $isScoredWrapStart = ($sTok[0] === 'Anchor' && !empty($sTok[1]['scored'])
                            && !empty($sTok[1]['scored_bq_wrap'])
                            && isset($sTok[1]['type']) && $sTok[1]['type'] === 'start');
                        $isScoredPlainEnd = ((($sTok[0] === 'Anchor' && !empty($sTok[1]['scored'])
                            && empty($sTok[1]['scored_bq_wrap'])
                            && isset($sTok[1]['type']) && $sTok[1]['type'] === 'end'
                            && isset($self->wiki->vars['scored_anchors'][$delim . $m[2] . $delim]))
                            || ($sTok[0] === 'Span' && !empty($sTok[1]['scored'])
                                && isset($sTok[1]['type']) && $sTok[1]['type'] === 'end')));
                        if (!$isScoredWrapStart && !$isScoredPlainEnd) {
                            return $m[0];
                        }
                        if ($hStart[0] !== 'Heading' || !isset($hStart[1]['type'])
                            || ($hStart[1]['type'] !== 'start' && $hStart[1]['type'] !== 'start-notoc')) {
                            return $m[0];
                        }
                        if ($hEnd[0] !== 'Heading' || !isset($hEnd[1]['type']) || $hEnd[1]['type'] !== 'end') {
                            return $m[0];
                        }
                        $sep = ($isScoredWrapStart && $iter === 0) ? ' ' : '';
                        if (isset($m[6]) && $m[6] !== '') {
                            $eTok = isset($self->wiki->tokens[(int)$m[7]]) ? $self->wiki->tokens[(int)$m[7]] : null;
                            if ($eTok !== null && $eTok[0] === 'Anchor' && !empty($eTok[1]['scored'])
                                && !empty($eTok[1]['scored_bq_wrap'])
                                && isset($eTok[1]['type']) && $eTok[1]['type'] === 'end') {
                                return $m[1] . $sep . $m[3] . $m[6];
                            }
                            $tail = substr($m[0], strlen($m[1]) + strspn(substr($m[0], strlen($m[1])), "\n") + strlen($m[3]));
                            return $m[1] . $sep . $m[3] . $tail;
                        }
                        return $m[1] . $sep . $m[3];
                    },
                    $this->wiki->source
                );
                if ($this->wiki->source === $prevSrc) {
                    break;
                }
            }
        }

        parent::parse();
    }

    /**
    * 
    * Generates a replacement for the matched text.  Token options are:
    * 
    * 'type' =>
    *     'list_start'    : the start of a definition list
    *     'list_end'      : the end of a definition list
    *     'term_start'    : the start of a definition term
    *     'term_end'      : the end of a definition term
    *     'narr_start'    : the start of definition narrative
    *     'narr_end'      : the end of definition narrative
    *     'unknown'       : unknown type of definition portion
    *
    * @access public
    *
    * @param array &$matches The array of matches from parse().
    *
    * @return A series of text and delimited tokens marking the different
    * list text and list elements.
    *
    */
    
    function process($matches)
    {
        // REFCORR193 (#432): when a scored explicit list ([[ul_]]/[[ol_]]) glued a
        // preceding `: ` line onto its opener, leave the line literal instead of
        // swallowing the list into <dd>.
        $delim = $this->wiki->delim;
        $d = preg_quote($delim, '/');
        if (strpos($matches[1], $delim) !== false
            && preg_match_all('/' . $d . '(\d+)' . $d . $d . '(\d+)' . $d . '/', $matches[1], $tm, PREG_SET_ORDER)) {
            foreach ($tm as $pair) {
                $t1 = isset($this->wiki->tokens[(int)$pair[1]]) ? $this->wiki->tokens[(int)$pair[1]] : null;
                $t2 = isset($this->wiki->tokens[(int)$pair[2]]) ? $this->wiki->tokens[(int)$pair[2]] : null;
                if ($t1 !== null && $t1[0] === 'List'
                    && isset($t1[1]['type']) && $t1[1]['type'] === 'explicit_raw_nl'
                    && $t2 !== null && $t2[0] === 'List'
                    && isset($t2[1]['type']) && $t2[1]['type'] === 'explicit_list_start') {
                    // REFCORR208 (#492): only leave literal when nothing follows the
                    // closing explicit_list_end on the same line (REFCORR193 #432);
                    // when trailing content follows (e.g. `: c : d`), live Wikidot
                    // parses the whole glued span into <dl>.
                    $lastListEndPos = null;
                    if (preg_match_all('/' . $d . '(\d+)' . $d . '/', $matches[1], $endMatches, PREG_OFFSET_CAPTURE)) {
                        foreach ($endMatches[0] as $idx => $em) {
                            $etid = (int)$endMatches[1][$idx][0];
                            $etok = isset($this->wiki->tokens[$etid]) ? $this->wiki->tokens[$etid] : null;
                            if ($etok !== null && $etok[0] === 'List'
                                && isset($etok[1]['type']) && $etok[1]['type'] === 'explicit_list_end') {
                                $lastListEndPos = $em[1] + strlen($em[0]);
                            }
                        }
                    }
                    if ($lastListEndPos === null || trim(substr($matches[1], $lastListEndPos)) === '') {
                        return $matches[0];
                    }
                }
            }
        }

        // REFCORR221 (#541) & REFCORR224 (#559): plain (unscored) [[span]] and
        // [[size]] hoist inner horizontal edge spaces outside their tokens at
        // parse time, which can hide a literal ` : ` separator inside
        // `[[span ...]] : [[/span]]` or `[[size ...]] : [[/size]]` from
        // Deflist. Restore hoisted edge spaces adjacent to `:` back inside
        // unscored Span and Size tokens before matching ` : `.
        $block = $matches[1];
        if (strpos($block, $delim) !== false && strpos($block, ':') !== false) {
            $self = $this;
            $restored = array();
            do {
                $prev = $block;
                $block = preg_replace_callback(
                    '/([ \t]+)(' . $d . '(\d+)' . $d . ')(?=(?:' . $d . '\d+' . $d . ')*:)/',
                    function ($m) use ($self, &$restored) {
                        $tid = (int)$m[3];
                        if (isset($restored['L' . $tid])) {
                            return $m[0];
                        }
                        $tok = isset($self->wiki->tokens[$tid]) ? $self->wiki->tokens[$tid] : null;
                        if ($tok !== null
                            && (($tok[0] === 'Span' && empty($tok[1]['scored'])) || $tok[0] === 'Size')
                            && isset($tok[1]['type']) && $tok[1]['type'] === 'start'
                            && !empty($tok[1]['edge_lead'])) {
                            $lead = $tok[1]['edge_lead'];
                            $len = strlen($lead);
                            if (strlen($m[1]) >= $len && substr($m[1], -$len) === $lead) {
                                $restored['L' . $tid] = true;
                                return substr($m[1], 0, -$len) . $m[2] . $lead;
                            }
                        }
                        return $m[0];
                    },
                    $block
                );
                $block = preg_replace_callback(
                    '/(:(?:' . $d . '\d+' . $d . ')*)(' . $d . '(\d+)' . $d . ')([ \t]+)/',
                    function ($m) use ($self, &$restored) {
                        $tid = (int)$m[3];
                        if (isset($restored['R' . $tid])) {
                            return $m[0];
                        }
                        $tok = isset($self->wiki->tokens[$tid]) ? $self->wiki->tokens[$tid] : null;
                        if ($tok !== null
                            && (($tok[0] === 'Span' && empty($tok[1]['scored'])) || $tok[0] === 'Size')
                            && isset($tok[1]['type']) && $tok[1]['type'] === 'end'
                            && !empty($tok[1]['edge_trail'])) {
                            $trail = $tok[1]['edge_trail'];
                            $len = strlen($trail);
                            if (strlen($m[4]) >= $len && substr($m[4], 0, $len) === $trail) {
                                $restored['R' . $tid] = true;
                                return $m[1] . $trail . $m[2] . substr($m[4], $len);
                            }
                        }
                        return $m[0];
                    },
                    $block
                );
            } while ($block !== $prev);
        }

        // create an array called $list that contains a new set of
        // matches for the various definition-list elements.
        $list = array();
        preg_match_all(
            '/^(: )(.*)?( : )(.*)?$/Ums',
            $block,
            $list,
            PREG_SET_ORDER
        );

        // Live drops a colon-led run that never formed a definition
        // (a missing separator or an empty value with no trailing
        // space) because its empty <dl> is removed by the serving repair,
        // not because the line vanishes at parse time. Keeping the empty
        // token pair preserves the block boundary it owns in the source.
        if (count($list) === 0) {
            return "\n"
                . $this->wiki->addToken($this->rule, array('type' => 'list_start'))
                . $this->wiki->addToken($this->rule, array('type' => 'list_end'))
                . "\n\n";
        }

        // the replacement text we will return to parse()
        $return = '';

        // start the deflist
        $options = array('type' => 'list_start');
        $return .= $this->wiki->addToken($this->rule, $options);

        // add each term and narrative
        foreach ($list as $key => $val) {
            $term = trim($val[2]);
            $return .= $this->wiki->addToken($this->rule, array('type' => 'term_start')) .
                $term .
                $this->wiki->addToken($this->rule, array('type' => 'term_end'));
            $return .= $this->wiki->addToken($this->rule, array('type' => 'narr_start')) .
                trim($val[4] ?? '') .
                $this->wiki->addToken($this->rule, array('type' => 'narr_end'));
        }

        // end the deflist
        $options = array('type' => 'list_end');
        $return .= $this->wiki->addToken($this->rule, $options);

        // done!
        return "\n" . $return . "\n\n";
    }
}

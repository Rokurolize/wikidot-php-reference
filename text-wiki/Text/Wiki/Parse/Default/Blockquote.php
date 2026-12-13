<?php

/**
* 
* Parse for block-quoted text.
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
* Parse for block-quoted text.
* 
* Find source text marked as a blockquote, identified by any number of
* greater-than signs '>' at the start of the line, followed by a space,
* and then the quote text; each '>' indicates an additional level of
* quoting.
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

class Text_Wiki_Parse_Blockquote extends Text_Wiki_Parse {

    /**
    * 
    * Regex for parsing the source text.
    * 
    * @access public
    * 
    * @var string
    * 
    * @see parse()
    * 
    */
    
    public $regex = '/\n((\>).*\n)(?!(\>))/Us';

    /**
    *
    * Parses blockquotes, then collapses newlines between a native list line
    * ending with a scored [[a_]] closer and an immediately following
    * Blockquote start token (REFCORR195 / #445).
    *
    */
    function parse()
    {
        parent::parse();

        $delim = $this->wiki->delim;
        if (strpos($this->wiki->source, $delim) === false) {
            return;
        }
        $delimQ = preg_quote($delim, '/');
        $self = $this;
        $src = $this->wiki->source;
        $this->wiki->source = preg_replace_callback(
            '/^([^\n]*' . $delimQ . '(\d+)' . $delimQ . ')\n+(' . $delimQ . '(\d+)' . $delimQ . ')/m',
            function ($m) use ($self, $src) {
                $offset = $m[0][1];
                $line = $m[1][0];
                $aId = (int)$m[2][0];
                $bTokStr = $m[3][0];
                $bId = (int)$m[4][0];
                $aTok = isset($self->wiki->tokens[$aId]) ? $self->wiki->tokens[$aId] : null;
                $bTok = isset($self->wiki->tokens[$bId]) ? $self->wiki->tokens[$bId] : null;
                if ($aTok === null || $bTok === null
                    || $aTok[0] !== 'Anchor'
                    || empty($aTok[1]['scored'])
                    || $bTok[0] !== 'Blockquote'
                    || !isset($bTok[1]['type']) || $bTok[1]['type'] !== 'start') {
                    return $m[0][0];
                }
                $aType = isset($aTok[1]['type']) ? $aTok[1]['type'] : '';
                if ($aType === 'start' && !empty($aTok[1]['scored_bq_wrap'])
                    && preg_match('/^[ \t]*(?:[*#]+ |: |\|\|)/', $line) === 1) {
                    // REFCORR314 (#920) + REFCORR315 (#922, #923): scored [[a_]] wrapping
                    // a `> ` blockquote after a `: ` deflist, `* `/`# ` list, or `||`
                    // pipe-table line glues <Blockquote:start> onto that line on live Wikidot.
                    return $line . $bTokStr;
                }
                // REFCORR334 (#977): allow Anchor:end even when scored_bq_wrap is set
                // (e.g. scored [[a_]] spanning `> ` into `* `/`# `/`: ` and closing there
                // before a following `> ` blockquote); lineBelongsToListOrDeflist gates it.
                if ($aType !== 'end') {
                    return $m[0][0];
                }
                // REFCORR195 (#445) + REFCORR283 (#802): collapse newlines before
                // Blockquote start when the scored [[a_]] line is a native List
                // (* / #) or Deflist (: ) item, or will be joined onto one by an
                // intervening scored [[span_]] (which runs after Blockquote).
                if ($self->lineBelongsToListOrDeflist($src, $offset, $line)
                    || preg_match('/^[ \t]*\|\|/', $line) === 1) {
                    return $line . $bTokStr;
                }
                return $m[0][0];
            },
            $src,
            -1,
            $count,
            PREG_OFFSET_CAPTURE
        );
    }


    /**
    *
    * Checks whether the line starting at $offset is a native List (* / #) or
    * Deflist (: ) line, or will be joined onto one by intervening scored
    * [[span_...]]...[[/span]] tags (REFCORR283 / #802).
    *
    */
    function lineBelongsToListOrDeflist($src, $offset, $line)
    {
        if (preg_match('/^[ \t]*(?:[*#]+ |: )/', $line) === 1) {
            return true;
        }
        $prefix = substr($src, 0, $offset);
        $combined = $prefix . $line;
        if (stripos($combined, '[[span_') === false) {
            return false;
        }
        // Strip scored [[span_...]]...[[/span]] blocks along with their
        // immediately adjacent single/double newlines (mirroring Span::parse())
        // in the prefix+line slice to see whether this line joins onto a List
        // or Deflist item.
        $joined = preg_replace(
            '/\n{1,2}\[\[span_(?:\s.[^\]]*)?\]\].*?\[\[\/span\]\]\n{1,2}/si',
            '',
            $combined
        );
        $joined = preg_replace(
            '/\[\[span_(?:\s.[^\]]*)?\]\].*?\[\[\/span\]\]\n{1,2}/si',
            '',
            $joined
        );
        $joined = preg_replace(
            '/\n{1,2}\[\[span_(?:\s.[^\]]*)?\]\].*?\[\[\/span\]\]/si',
            '',
            $joined
        );
        $lastNl = strrpos($joined, "\n");
        $effectiveLine = ($lastNl === false) ? $joined : substr($joined, $lastNl + 1);
        return preg_match('/^[ \t]*(?:[*#]+ |: )/', $effectiveLine) === 1;
    }

    /**
    * 
    * Generates a replacement for the matched text.
    * 
    * Token options are:
    * 
    * 'type' =>
    *     'start' : the start of a blockquote
    *     'end'   : the end of a blockquote
    *
    * 'level' => the indent level (0 for the first level, 1 for the
    * second, etc)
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
        // the replacement text we will return to parse()
        $return = '';
        
        // the list of post-processing matches
        $list = array();
        
        // create an array called $list that contains a new set of
        // matches for the various list-item elements.
        preg_match_all(
            '=^(\>+) (.*\n)=Ums',
            $matches[1],
            $list,
            PREG_SET_ORDER
        );
        
        // a stack of starts and ends; we keep this so that we know what
        // indent level we're at.
        $stack = array();
        
        // loop through each list-item element.
        foreach ($list as $key => $val) {
            
            // $val[0] is the full matched list-item line
            // $val[1] is the number of initial '>' chars (indent level)
            // $val[2] is the quote text
            
            // we number levels starting at 1, not zero
            $level = strlen($val[1]);
            
            // get the text of the line
            $text = $val[2];
            
            // add a level to the list?
            while ($level > count($stack)) {
                
                // the current indent level is greater than the number
                // of stack elements, so we must be starting a new
                // level.  push the new level onto the stack with a 
                // dummy value (boolean true)...
                array_push($stack, true);
                
                // REFCORR298 (#861): if the preceding line is a pipe-table line
                // ending in a scored [[a_]] end token, omit the newline before the
                // nested <Blockquote:start> so Table swallows it (matching [[span_]] & live).
                $delimQStart = preg_quote($this->wiki->delim, '/');
                $swallowStepStart = false;
                if (preg_match('/(?:\A|\n)\|\|[^\n]*(?:\n\[\[span_[^\n]*(?:\n[^\n]*)?)*' . $delimQStart . '(\d+)' . $delimQStart . '(\n*)\z/i', $return, $sm)) {
                    $stok = isset($this->wiki->tokens[(int)$sm[1]]) ? $this->wiki->tokens[(int)$sm[1]] : null;
                    if ($stok !== null && $stok[0] === 'Anchor' && isset($stok[1]['type']) && $stok[1]['type'] === 'end' && !empty($stok[1]['scored'])) {
                        if ($sm[2] !== '') {
                            $return = substr($return, 0, -strlen($sm[2]));
                        }
                        $swallowStepStart = true;
                    }
                }
                if (!$swallowStepStart) {
                    $return .= "\n";
                }
                
                // ...and add a start token to the return.
                $return .= $this->wiki->addToken(
                    $this->rule, 
                    array(
                        'type' => 'start',
                        'level' => $level - 1
                    )
                );
                
                $return .= "\n\n";
            }
            
            // remove a level?
            while (count($stack) > $level) {
                
                // as long as the stack count is greater than the
                // current indent level, we need to end list types.
                // continue adding end-list tokens until the stack count
                // and the indent level are the same.
                array_pop($stack);
                
                // REFCORR297 (#859): if the closing level's last line is a pipe-table
                // line ending in a scored [[a_]] end token, omit the intervening newline
                // before <Blockquote:end> so Table swallows it (matching [[span_]] & live).
                $delimQEnd = preg_quote($this->wiki->delim, '/');
                $swallowStepEnd = false;
                if (preg_match('/(?:\A|\n)\|\|[^\n]*(?:\n\[\[span_[^\n]*(?:\n[^\n]*)?)*' . $delimQEnd . '(\d+)' . $delimQEnd . '(\n*)\z/i', $return, $em)) {
                    $etok = isset($this->wiki->tokens[(int)$em[1]]) ? $this->wiki->tokens[(int)$em[1]] : null;
                    if ($etok !== null && $etok[0] === 'Anchor' && isset($etok[1]['type']) && $etok[1]['type'] === 'end' && !empty($etok[1]['scored'])) {
                        if ($em[2] !== '') {
                            $return = substr($return, 0, -strlen($em[2]));
                        }
                        $swallowStepEnd = true;
                    }
                }
                if (!$swallowStepEnd) {
                    $return .= "\n\n";
                }
                
                $return .= $this->wiki->addToken(
                    $this->rule, 
                    array (
                        'type' => 'end',
                        'level' => count($stack)
                    )
                );
                
                // R2-BLOCK C3: original Wikidot left only one newline after a
                // shallower-level end token, so the Paragraph rule never
                // wrapped the first line back at the lower depth and the
                // reference emitted a bare <br /> instead of a paragraph.
                // Live (probe muse-probe-r2block-bq-nested-mixed and the
                // native corpus pin) and ftml both form a paragraph there;
                // two newlines let the existing Paragraph rule do so.
                $return .= "\n\n";
            }
            
            // REFCORR174 (#382): Anchor runs before Blockquote, so a scored [[a_]]
            // on a "> " continuation line cannot see or join onto the preceding
            // blockquote line until "> " prefixes are stripped here. When the
            // stripped line begins with a scored Anchor start token, strip trailing
            // newlines from preceding plain blockquote content (never across a
            // nested Blockquote/block token, heading, horizontal rule, or block
            // directive) so Newline does not emit a spurious <br />.
            $delimQ = preg_quote($this->wiki->delim, '/');
            if (preg_match('/^' . $delimQ . '(\d+)' . $delimQ . '/', $text, $am)) {
                $atok = isset($this->wiki->tokens[(int)$am[1]]) ? $this->wiki->tokens[(int)$am[1]] : null;
                if ($atok !== null
                    && $atok[0] === 'Anchor'
                    && isset($atok[1]['type']) && ($atok[1]['type'] === 'start' || $atok[1]['type'] === 'end')
                    && !empty($atok[1]['scored'])
                    && preg_match('/([^\n])(\n+)\z/s', $return, $rm)) {
                    $prevBody = substr($return, 0, -strlen($rm[2]));
                    $lastNl = strrpos($prevBody, "\n");
                    $prevLine = ($lastNl === false) ? $prevBody : substr($prevBody, $lastNl + 1);
                    $prevIsBlock = (preg_match('/^(?:[ \t]*\+{1,6}\*?[ \t]+|-{4,}\z|~{4,}[><]?\z|[ \t]*\[\[(?:(?:\/)?(?:table|ul_?|ol_?)|collapsible|tabview|tab)\b)/i', $prevLine) === 1);
                    if (!$prevIsBlock && preg_match('/' . $delimQ . '(\d+)' . $delimQ . '\z/', $prevLine, $ptm)) {
                        $ptok = isset($this->wiki->tokens[(int)$ptm[1]]) ? $this->wiki->tokens[(int)$ptm[1]] : null;
                        if ($ptok !== null && in_array($ptok[0], array(
                            'Blockquote', 'Center', 'Collapsible', 'Deflist', 'Div', 'Divalign',
                            'Footnoteblock', 'Gallery', 'Heading', 'Horiz', 'List', 'Note',
                            'Table', 'Tableadv', 'Tabview'
                        ), true)) {
                            $prevIsBlock = true;
                        }
                    }
                    if (!$prevIsBlock) {
                        $return = $prevBody;
                    }
                }
            }

            // REFCORR297 (#859): if the preceding pipe-table line ended in a scored
            // [[a_]] with bq_scored_join, strip the intervening newline now (before
            // Table runs) so the continuation text joins onto the pipe-table line
            // just as scored [[span_]] does after Blockquote.
            if ($text !== '' && strpos(ltrim($text, " \t"), '||') !== 0 && preg_match('/' . $delimQ . '(\d+)' . $delimQ . '(\n+)\z/', $return, $jm)) {
                $jtok = isset($this->wiki->tokens[(int)$jm[1]]) ? $this->wiki->tokens[(int)$jm[1]] : null;
                if ($jtok !== null && $jtok[0] === 'Anchor' && isset($jtok[1]['type']) && $jtok[1]['type'] === 'end' && !empty($jtok[1]['bq_scored_join'])) {
                    $return = substr($return, 0, -strlen($jm[2]));
                }
            }

            // REFCORR304 (#886): Anchor runs before Blockquote, so a multiline scored
            // [[a_]] opened on a `>+ ` line leaves a newline right after Anchor:start
            // once `>+ ` prefixes are stripped. Strip that leading newline before
            // non-block continuation content on the same blockquote level.
            if ($text !== '' && trim($text, " \t\n") !== ''
                && preg_match('/' . $delimQ . '(\d+)' . $delimQ . '(\n+)\z/', $return, $sam)) {
                $satok = isset($this->wiki->tokens[(int)$sam[1]]) ? $this->wiki->tokens[(int)$sam[1]] : null;
                if ($satok !== null
                    && $satok[0] === 'Anchor'
                    && isset($satok[1]['type']) && $satok[1]['type'] === 'start'
                    && !empty($satok[1]['scored'])) {
                    $nextIsBlock = (preg_match('/^(?:[ \t]*\+{1,6}\*?[ \t]+|-{4,}(?:\n|\z)|~{4,}[><]?(?:\n|\z)|[ \t]*\[\[(?:(?:\/)?(?:div_?|table|ul_?|ol_?)|collapsible|tabview|tab|note|(?:f[<>])?toc)\b)/i', $text) === 1);
                    if (!$nextIsBlock && preg_match('/^' . $delimQ . '(\d+)' . $delimQ . '/', $text, $ntm)) {
                        $ntok = isset($this->wiki->tokens[(int)$ntm[1]]) ? $this->wiki->tokens[(int)$ntm[1]] : null;
                        if ($ntok !== null && in_array($ntok[0], array(
                            'Blockquote', 'Center', 'Collapsible', 'Deflist', 'Div', 'Divalign',
                            'Footnoteblock', 'Gallery', 'Heading', 'Horiz', 'List', 'Note',
                            'Table', 'Tableadv', 'Tabview'
                        ), true)) {
                            $nextIsBlock = true;
                        }
                    }
                    if (!$nextIsBlock) {
                        $return = substr($return, 0, -strlen($sam[2]));
                    }
                }
            }

            // add the line text.
            $return .= $text;
        }
        
        // the last line may have been indented.  go through the stack
        // and create end-tokens until the stack is empty.
        // REFCORR297 (#859): when the blockquote ends on a pipe-table line whose
        // scored [[a_]] joined onto it, omit the trailing newline before the closing
        // Blockquote end token(s) so Table swallows them (matching [[span_]] & live).
        $delimQEnd = preg_quote($this->wiki->delim, '/');
        $swallowFinalEnd = false;
        if (preg_match('/(?:\A|\n)\|\|[^\n]*(?:\n\[\[span_[^\n]*(?:\n[^\n]*)?)*' . $delimQEnd . '(\d+)' . $delimQEnd . '(\n*)\z/i', $return, $em)) {
            $etok = isset($this->wiki->tokens[(int)$em[1]]) ? $this->wiki->tokens[(int)$em[1]] : null;
            if ($etok !== null && $etok[0] === 'Anchor' && isset($etok[1]['type']) && $etok[1]['type'] === 'end' && !empty($etok[1]['scored'])) {
                if ($em[2] !== '') {
                    $return = substr($return, 0, -strlen($em[2]));
                }
                $swallowFinalEnd = true;
            }
        }
        if (!$swallowFinalEnd
            && preg_match('/' . $delimQEnd . '(\d+)' . $delimQEnd . '(\n+)\z/', $return, $sem)) {
            $setok = isset($this->wiki->tokens[(int)$sem[1]]) ? $this->wiki->tokens[(int)$sem[1]] : null;
            if ($setok !== null
                && $setok[0] === 'Anchor'
                && isset($setok[1]['type']) && $setok[1]['type'] === 'start'
                && !empty($setok[1]['scored'])) {
                // REFCORR311 (#909): at depth >= 2, live Wikidot's original Blockquote
                // renderer pads nested </blockquote> with spaces inside the unclosed <a>,
                // which Stage 2 Tidy hoists to a single space before <a></a>.
                $return = substr($return, 0, -strlen($sem[2])) . (count($stack) > 1 ? ' ' : '');
                $swallowFinalEnd = true;
            }
        }
        if (!$swallowFinalEnd) {
            $return .= "\n";
        }
        
        while (count($stack) > 0) {
            array_pop($stack);
            $return .= $this->wiki->addToken(
                $this->rule, 
                array (
                    'type' => 'end',
                    'level' => count($stack)
                )
            );
        }
        
        // we're done!  send back the replacement text.
        return "\n$return\n\n";
    }
}

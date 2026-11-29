<?php

/**
 *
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
 * Parses for strikethrough text.
 * 
 *
 * @category Text
 * 
 * @package Text_Wiki
 * 
 * @author Michal Frackowiak
 * 
 */

class Text_Wiki_Parse_Strikethrough extends Text_Wiki_Parse {
    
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
    
    public $regex = "/\-\-([^\s](?:.*[^\s])?)\-\-/U";

    /**
     * 
     * Generates a replacement for the matched text.  Token options are:
     * 
     * 'type' => ['start'|'end'] The starting or ending point of the
     * emphasized text.  The text itself is left in the source.
     * 
     * @access public
     *
     * @param array &$matches The array of matches from parse().
     *
     * @return A pair of delimited tokens to be used as a placeholder in
     * the source text surrounding the text to be emphasized.
     *
     */
    
    function parse() {
        // REFCORR54: a strike marker immediately after a leading-whitespace
        // simple-table cell edge is not eligible as the closer of a scope
        // opened in an earlier cell, though it remains eligible as a local
        // opener. Guard it with a whitespace byte during first-fit pairing,
        // the same ownership surface REFCORR44 measured for subscript.
        $edgeCells = array();
        foreach ($this->wiki->tokens as $tid => $tok) {
            if (is_array($tok) && $tok[0] === 'Table'
                && isset($tok[1]['type']) && $tok[1]['type'] === 'cell_start'
                && ! empty($tok[1]['edge_lead'])) {
                $edgeCells[] = $this->wiki->delim . $tid . $this->wiki->delim . '--';
            }
        }
        foreach ($edgeCells as $marker) {
            $this->wiki->source = str_replace($marker, substr($marker, 0, -2) . "\x0B\x0B--", $this->wiki->source);
        }
        $src = $this->wiki->source;
        $n = strlen($src);
        $delim = $this->wiki->delim;
        $out = '';
        $offset = 0;
        while ($offset < $n && preg_match($this->regex, $src, $m, PREG_OFFSET_CAPTURE, $offset)) {
            $matchStr = $m[0][0];
            $matchPos = $m[0][1];
            $body = $m[1][0];
            // REFCORR15 (S_diag d30): Span::parse() trims trailing spaces before
            // [[/span]], gluing a literal `--` to the Span `end` placeholder
            // (\xffN\xff). Reject an opening `--` immediately followed by a Span
            // `end` token so `--` cannot pair across [[/span]].
            $rejectSpanEnd = false;
            if ($delim !== '' && $body !== '' && $body[0] === $delim) {
                $closeDelim = strpos($body, $delim, 1);
                if ($closeDelim !== false && $closeDelim > 1) {
                    $tokId = substr($body, 1, $closeDelim - 1);
                    if (ctype_digit($tokId)) {
                        $idNum = (int) $tokId;
                        if (isset($this->wiki->tokens[$idNum])
                            && $this->wiki->tokens[$idNum][0] === 'Span'
                            && isset($this->wiki->tokens[$idNum][1]['type'])
                            && $this->wiki->tokens[$idNum][1]['type'] === 'end') {
                            $rejectSpanEnd = true;
                        }
                    }
                }
            }
            if ($rejectSpanEnd) {
                $out .= substr($src, $offset, $matchPos - $offset + 2);
                $offset = $matchPos + 2;
                continue;
            }
            // REFCORR75: trailing @ bytes owned by a canceled empty Raw stay
            // inside its strike close (live 1111 strikes both visible @@ lines).
            $closeStart = $matchPos + strlen($matchStr) - 2;
            $ownedResidue = '';
            if ($this->emptyRawBefore($src, $closeStart)) {
                $residueStart = $matchPos + strlen($matchStr);
                $residueEnd = $residueStart;
                while ($residueEnd < $n && $src[$residueEnd] === '@') $residueEnd++;
                $residueLength = $residueEnd - $residueStart;
                if ($residueLength === 2 || $residueLength === 3) {
                    $ownedResidue = substr($src, $residueStart, $residueLength);
                }
            }
            $out .= substr($src, $offset, $matchPos - $offset);
            $out .= $this->process(array($matchStr, $body, $ownedResidue));
            $offset = $matchPos + strlen($matchStr) + strlen($ownedResidue);
        }
        if ($offset === 0) {
            $this->wiki->source = str_replace("\x0B\x0B", '', $this->wiki->source);
            return;
        }
        $out .= substr($src, $offset);
        $this->wiki->source = str_replace("\x0B\x0B", '', $out);
    }

    function process($matches) {
        $start = $this->wiki->addToken($this->rule, array(
            'type' => 'start'));
        $end = $this->wiki->addToken($this->rule, array(
            'type' => 'end'));
        return $start . $matches[1] . (isset($matches[2]) ? $matches[2] : '') . $end;
    }

    function emptyRawBefore($src, $pos) {
        if ($pos <= 0 || $src[$pos - 1] !== $this->wiki->delim) return false;
        $i = $pos - 2;
        while ($i >= 0 && ctype_digit($src[$i])) $i--;
        if ($i < 0 || $src[$i] !== $this->wiki->delim || $i === $pos - 2) return false;
        $id = (int) substr($src, $i + 1, $pos - $i - 2);
        return isset($this->wiki->tokens[$id])
            && $this->wiki->tokens[$id][0] === 'Raw'
            && isset($this->wiki->tokens[$id][1]['text'])
            && $this->wiki->tokens[$id][1]['text'] === ''
            && empty($this->wiki->tokens[$id][1]['angle'])
            && !empty($this->wiki->vars['rawCancelOwners'][$id]);
    }
}

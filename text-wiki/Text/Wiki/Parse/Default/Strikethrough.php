<?php
require_once __DIR__ . '/../../Internal/WikidotInlineEdgeHelper.php';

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
        if (strpos($this->wiki->source, '--') === false) {
            if (strpos($this->wiki->source, "\x0B\x0B") !== false) {
                $this->wiki->source = str_replace(array("\x0B\n\x0B", "\x0B\x0B"), '', $this->wiki->source);
            }
            return;
        }
        $edgeCells = array();
        $trailEdgeCells = array();
        $lineBarriers = array();
        foreach ($this->wiki->tokens as $tid => $tok) {
            if (is_array($tok) && $tok[0] === 'Table' && isset($tok[1]['type'])) {
                if ($tok[1]['type'] === 'cell_start' && ! empty($tok[1]['edge_lead'])) {
                    $edgeCells[(int)$tid] = true;
                } elseif ($tok[1]['type'] === 'cell_end' && ! empty($tok[1]['edge_trail'])) {
                    $trailEdgeCells[(int)$tid] = true;
                }
            } elseif (is_array($tok) && $tok[0] === 'List' && isset($tok[1]['type'])
                && (($tok[1]['type'] === 'explicit_raw_nl' && empty($tok[1]['allow_strike']))
                    || ($tok[1]['type'] === 'explicit_empty' && !empty($tok[1]['blank_sep'])))) {
                $lineBarriers[(int)$tid] = true;
            }
        }
        $delim = $this->wiki->delim;
        $dq = preg_quote($delim, '/');
        if (!empty($edgeCells)) {
            $this->wiki->source = preg_replace_callback(
                '/' . $dq . '(\d+)' . $dq . '--/',
                function ($m) use ($edgeCells, $delim) {
                    return isset($edgeCells[(int)$m[1]])
                        ? ($delim . $m[1] . $delim . "\x0B\x0B--")
                        : $m[0];
                },
                $this->wiki->source
            );
        }
        // REFCORR131 (#220): guard -- immediately before a trailing-whitespace
        // simple-table cell edge (edge_trail) so it cannot open a cross-cell span.
        if (!empty($trailEdgeCells)) {
            $this->wiki->source = preg_replace_callback(
                '/--' . $dq . '(\d+)' . $dq . '/',
                function ($m) use ($trailEdgeCells, $delim) {
                    return isset($trailEdgeCells[(int)$m[1]])
                        ? ("--\x0B\x0B" . $delim . $m[1] . $delim)
                        : $m[0];
                },
                $this->wiki->source
            );
        }
        // REFCORR125 (#194) + REFCORR210 (#495): inject a temporary newline sentinel
        // after List explicit_raw_nl and collapsed blank-line explicit_empty tokens so
        // the non-/s strikethrough regex cannot match across them (while still allowing
        // a later valid --...-- pair on the following segment to match).
        if (!empty($lineBarriers)) {
            $this->wiki->source = preg_replace_callback(
                '/' . $dq . '(\d+)' . $dq . '/',
                function ($m) use ($lineBarriers) {
                    return isset($lineBarriers[(int)$m[1]])
                        ? ($m[0] . "\x0B\n\x0B")
                        : $m[0];
                },
                $this->wiki->source
            );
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
            $this->wiki->source = str_replace(array("\x0B\n\x0B", "\x0B\x0B"), '', $this->wiki->source);
            return;
        }
        $out .= substr($src, $offset);
        $this->wiki->source = str_replace(array("\x0B\n\x0B", "\x0B\x0B"), '', $out);
    }

    function process($matches) {
        // REFCORR125 (#194): reject matches spanning a List explicit_raw_nl token.
        $body = isset($matches[1]) ? $matches[1] : '';
        $delim = preg_quote($this->wiki->delim, '/');
        if ($body !== '' && strpos($body, $this->wiki->delim) !== false
            && preg_match_all('/' . $delim . '(\d+)' . $delim . '/', $body, $tm)) {
            foreach ($tm[1] as $tid) {
                $tok = isset($this->wiki->tokens[(int)$tid]) ? $this->wiki->tokens[(int)$tid] : null;
                if ($tok !== null && $tok[0] === 'List'
                    && isset($tok[1]['type']) && $tok[1]['type'] === 'explicit_raw_nl'
                    && empty($tok[1]['allow_strike'])) {
                    return $matches[0] . (isset($matches[2]) ? $matches[2] : '');
                }
            }
        }
        $start = $this->wiki->addToken($this->rule, array(
            'type' => 'start'));
        $end = $this->wiki->addToken($this->rule, array(
            'type' => 'end'));
        $body = Text_Wiki_Internal_WikidotInlineEdgeHelper::preserveTrailingEmptyAtomSpace($this->wiki, $body);
        return $start . $body . (isset($matches[2]) ? $matches[2] : '') . $end;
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

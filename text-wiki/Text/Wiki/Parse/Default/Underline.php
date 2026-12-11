<?php
require_once __DIR__ . '/../../Internal/WikidotInlineEdgeHelper.php';

/**
 * 
 * Parses for underlined text.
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
 * Parses for underlined text.
 *
 * This class implements a Text_Wiki_Rule to find source text marked for
 * underline as defined by text surrounded by a pair of double underscores.
 * On parsing, the text itself is left in place, but the starting and ending
 * double underscores are replaced with tokens. An empty pair (two adjacent
 * __ markers) is discarded entirely, matching live Wikidot and ftml's
 * symmetric-marker first-fit; an odd leftover marker stays literal.
 *
 * @category Text
 * 
 * @package Text_Wiki
 * 
 * @author Paul M. Jones <pmjones@php.net>
 * @author Michal Frackowiak
 * 
 */

class Text_Wiki_Parse_Underline extends Text_Wiki_Parse {
    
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
    
    // R2-INLINE2 correction C1: the first alternative removes adjacent empty
    // __ pairs (live Wikidot and ftml discard them); the original pair regex
    // is kept unchanged as the second alternative so padded bodies and
    // first-fit ungreedy pairing still behave exactly as before.
    public $regex = "/____|__([^\s](?:.*[^\s])?)__/U";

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
        // REFCORR125 (#197): guard __ immediately after a leading-whitespace
        // simple-table cell edge (edge_lead) so it cannot close a span opened
        // in an earlier cell.
        if (strpos($this->wiki->source, '__') === false) {
            return;
        }
        $edgeCells = array();
        $trailEdgeCells = array();
        foreach ($this->wiki->tokens as $tid => $tok) {
            if (is_array($tok) && $tok[0] === 'Table' && isset($tok[1]['type'])) {
                if ($tok[1]['type'] === 'cell_start' && !empty($tok[1]['edge_lead'])) {
                    $edgeCells[(int)$tid] = true;
                } elseif ($tok[1]['type'] === 'cell_end' && !empty($tok[1]['edge_trail'])) {
                    $trailEdgeCells[(int)$tid] = true;
                }
            }
        }
        $guarded = false;
        $delim = $this->wiki->delim;
        $dq = preg_quote($delim, '/');
        if (!empty($edgeCells)) {
            $this->wiki->source = preg_replace_callback(
                '/' . $dq . '(\d+)' . $dq . '__/',
                function ($m) use ($edgeCells, $delim, &$guarded) {
                    if (isset($edgeCells[(int)$m[1]])) {
                        $guarded = true;
                        return $delim . $m[1] . $delim . "\x0B__";
                    }
                    return $m[0];
                },
                $this->wiki->source
            );
        }
        // REFCORR131 (#220): guard __ immediately before a trailing-whitespace
        // simple-table cell edge (edge_trail) so it cannot open a cross-cell span.
        if (!empty($trailEdgeCells)) {
            $this->wiki->source = preg_replace_callback(
                '/__' . $dq . '(\d+)' . $dq . '/',
                function ($m) use ($trailEdgeCells, $delim, &$guarded) {
                    if (isset($trailEdgeCells[(int)$m[1]])) {
                        $guarded = true;
                        return "__\x0B" . $delim . $m[1] . $delim;
                    }
                    return $m[0];
                },
                $this->wiki->source
            );
        }
        parent::parse();
        if ($guarded) {
            $this->wiki->source = str_replace("\x0B", '', $this->wiki->source);
        }
    }

    function process($matches) {
        // Empty adjacent __ pairs carry no capture group and render to nothing.
        if (!isset($matches[1]) || $matches[1] === '') {
            return '';
        }
        // REFCORR125 (#194): reject matches spanning a List explicit_raw_nl token.
        $body = $matches[1];
        $delim = preg_quote($this->wiki->delim, '/');
        if (strpos($body, $this->wiki->delim) !== false
            && preg_match_all('/' . $delim . '(\d+)' . $delim . '/', $body, $tm)) {
            foreach ($tm[1] as $tid) {
                $tok = isset($this->wiki->tokens[(int)$tid]) ? $this->wiki->tokens[(int)$tid] : null;
                if ($tok !== null && $tok[0] === 'List'
                    && isset($tok[1]['type']) && $tok[1]['type'] === 'explicit_raw_nl') {
                    return $matches[0];
                }
            }
        }
        $start = $this->wiki->addToken($this->rule, array(
            'type' => 'start'));
        $end = $this->wiki->addToken($this->rule, array(
            'type' => 'end'));
        $body = Text_Wiki_Internal_WikidotInlineEdgeHelper::preserveTrailingEmptyAtomSpace($this->wiki, $body);
        return $start . $body . $end;
    }
}

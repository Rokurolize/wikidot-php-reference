<?php
require_once __DIR__ . '/../../Internal/WikidotInlineEdgeHelper.php';

/**
* 
* Parses for superscripted text.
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
* Parses for superscripted text.
* 
* @category Text
* 
* @package Text_Wiki
* 
* @author Paul M. Jones <pmjones@php.net>
* @author Michal Frackowiak
* 
*/

class Text_Wiki_Parse_Superscript extends Text_Wiki_Parse {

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
    
    // R2-inline3 correction C1: the original Wikidot regex required a non-whitespace
    // character at both edges of the body, so a bare `^^^^` (an empty
    // superscript pair) never paired and its four markers survived as literal
    // text. Live Wikidot consumes the markers and emits nothing: saved-page
    // probe muse-probe-r2in3-sup-p05 (source `^^^^`) renders to only the line
    // break `<p><br />\nx</p>`, p06 (`^^^^ x`) to `<p>x</p>`, and p30
    // (`a^^^^b`) to `<p>ab...`, all byte-identical to the corrected reference;
    // before correction the reference rendered `<p>^^^^</p>`, `<p>^^^^ x</p>`
    // and `<p>a^^^^b</p>`. ftml's superscript rule independently returns
    // Elements::None for an empty body (src/parsing/rule/impls/superscript.rs,
    // the `container.elements().is_empty()` branch), pinned by the same-shape
    // empty bold pair in the Strong stage. The added empty alternative lets
    // the pair match; process() emits no tokens for it, so nothing renders and
    // the surrounding line structure is untouched. Padded empty pairs such as
    // `^^ ^^` stay literal on live (probe p07) and in the reference, unchanged.
    //
    // The empty pair has to be the first alternative, the same first-fit the
    // Subscript rule uses for `,,,,`. Written as an optional body inside one
    // pair, the non-empty branch is tried first and `^` is a legal body
    // character, so `^^^^` opens a span that runs to a later `^^`. On
    // `^^ a ^^ ,, b ,, ^^^^ ,,,, ^^x^^^^ ,,,,y,,,,` that claimed the body
    // `^^ ,,,, ^^x` and rendered `<sup>^^ ^^x</sup>`. Live
    // (muse-probe-r2in3-x-x87) consumes `^^^^` as the empty pair, then pairs
    // `^^x^^` as `<sup>x</sup>` and leaves the surrounding markers literal.
    public $regex =  "/\^\^\^\^|\^\^([^\s](?:.*[^\s])?)\^\^/U";
    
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
    
    function parse()
    {
        // REFCORR125 (#197): guard ^^ immediately after a leading-whitespace
        // simple-table cell edge (edge_lead) so it cannot close a span opened
        // in an earlier cell.
        if (strpos($this->wiki->source, '^^') === false) {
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
                '/' . $dq . '(\d+)' . $dq . '\^\^/',
                function ($m) use ($edgeCells, $delim, &$guarded) {
                    if (isset($edgeCells[(int)$m[1]])) {
                        $guarded = true;
                        return $delim . $m[1] . $delim . "\x0B^^";
                    }
                    return $m[0];
                },
                $this->wiki->source
            );
        }
        // REFCORR131 (#220): guard ^^ immediately before a trailing-whitespace
        // simple-table cell edge (edge_trail) so it cannot open a cross-cell span.
        if (!empty($trailEdgeCells)) {
            $this->wiki->source = preg_replace_callback(
                '/\^\^' . $dq . '(\d+)' . $dq . '/',
                function ($m) use ($trailEdgeCells, $delim, &$guarded) {
                    if (isset($trailEdgeCells[(int)$m[1]])) {
                        $guarded = true;
                        return "^^\x0B" . $delim . $m[1] . $delim;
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

    function process($matches)
    {
        // R2-inline3 correction C1 (continued): an empty body consumes the
        // four markers but emits no start/end tokens, matching live and ftml.
        // The leading ^^^^ alternative leaves group 1 unset; the pair
        // alternative leaves it empty only when it does not match.
        $body = isset($matches[1]) ? $matches[1] : '';
        if ($body === '') {
            return '';
        }
        // REFCORR125 (#194): reject matches spanning a List explicit_raw_nl token.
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
        $start = $this->wiki->addToken(
            $this->rule, array('type' => 'start')
        );
        
        $end = $this->wiki->addToken(
            $this->rule, array('type' => 'end')
        );
        
        $body = Text_Wiki_Internal_WikidotInlineEdgeHelper::preserveTrailingEmptyAtomSpace($this->wiki, $body);
        return $start . $body . $end;
    }
}

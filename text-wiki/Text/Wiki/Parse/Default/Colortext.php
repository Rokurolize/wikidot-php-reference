<?php

/**
 * 
 * Parses for colorized text.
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
 * Parses for colorized text.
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

class Text_Wiki_Parse_Colortext extends Text_Wiki_Parse {
    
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
    
    // REFCORR5 Batch 2: validate the color spec at parse time, matching
    // live's normalizeColor admission set. An invalid spec leaves the whole
    // construct literal so earlier tokens in it render normally, HTML
    // metacharacters are escaped by pre(), and Tighten cannot hoist its
    // spaces; a rejected opener also lets the lazy scan reach a later valid
    // span on the same line.
    public $regex = '/##([A-Za-z0-9#(),\- \t]+)\|(.+?)##/';

    /**
     * REFCORR34: Span and Size edge whitespace has two stage-specific owners.
     * While the block-layout rules run it must sit outside the inline scope
     * (the REFCORR32 placement); once Newline/Paragraph/List have finished,
     * the same bytes must again be inside the scope so the paired-marker
     * grammar sees live's inline edges. In particular a trailing space keeps
     * `[[size 0%]]__ [[/size]]` from becoming half of a cross-item __ pair,
     * while a leading space no longer sits between `**` and a Span token in
     * `**[[span]] text[[/span]]**`. Tighten performs the final outward move.
     */
    function parse()
    {
        foreach ($this->wiki->tokens as $tid => $tok) {
            if (! is_array($tok) || ($tok[0] !== 'Span' && $tok[0] !== 'Size' && $tok[0] !== 'Anchor')) {
                continue;
            }
            $literal = $this->wiki->delim . $tid . $this->wiki->delim;
            $type = isset($tok[1]['type']) ? $tok[1]['type'] : '';
            if ($type === 'start' && isset($tok[1]['edge_lead']) && $tok[1]['edge_lead'] !== '') {
                $edge = $tok[1]['edge_lead'];
                $this->wiki->source = str_replace(
                    $edge . $literal,
                    $literal . $edge,
                    $this->wiki->source
                );
            } elseif ($type === 'end' && isset($tok[1]['edge_trail']) && $tok[1]['edge_trail'] !== '') {
                $edge = $tok[1]['edge_trail'];
                $this->wiki->source = str_replace(
                    $literal . $edge,
                    $edge . $literal,
                    $this->wiki->source
                );
            }
            if ($tok[0] === 'Anchor' && $type === 'end' && !empty($tok[1]['bq_scored_join'])) {
                // REFCORR141 (#257): after Blockquote strips "> " from continuation lines,
                // join the scored [[a_]] with its following line and suppress the outer <p>.
                $delimQ = preg_quote($this->wiki->delim, '/');
                $litQ = preg_quote($literal, '/');
                if (preg_match('/' . $litQ . '(' . $delimQ . '(\d+)' . $delimQ . ')/', $this->wiki->source, $nlm)) {
                    $nlTid = (int)$nlm[2];
                    if (isset($this->wiki->tokens[$nlTid]) && $this->wiki->tokens[$nlTid][0] === 'Newline') {
                        $this->wiki->source = str_replace($literal . $nlm[1], $literal, $this->wiki->source);
                    }
                }
                $startLit = isset($this->wiki->vars['scored_anchors'][$literal])
                    ? $this->wiki->vars['scored_anchors'][$literal]
                    : '';
                if ($startLit !== '' && empty($this->wiki->vars['scoped_scored_anchors'][$literal])) {
                    $startQ = preg_quote($startLit, '/');
                    $paraPattern = '/(' . $delimQ . '(\d+)' . $delimQ . ')(' . $startQ . '[^\n]*?' . $litQ . '[^\n]*?)(' . $delimQ . '(\d+)' . $delimQ . ')/';
                    if (preg_match($paraPattern, $this->wiki->source, $pm)) {
                        $psTok = isset($this->wiki->tokens[(int)$pm[2]]) ? $this->wiki->tokens[(int)$pm[2]] : null;
                        $peTok = isset($this->wiki->tokens[(int)$pm[5]]) ? $this->wiki->tokens[(int)$pm[5]] : null;
                        if ($psTok !== null && $psTok[0] === 'Paragraph' && isset($psTok[1]['type']) && $psTok[1]['type'] === 'start'
                            && $peTok !== null && $peTok[0] === 'Paragraph' && isset($peTok[1]['type']) && $peTok[1]['type'] === 'end') {
                            $this->wiki->source = str_replace($pm[0], $pm[3], $this->wiki->source);
                        }
                    }
                }
            }
        }
        parent::parse();
    }

    /**
     * 
     * Generates a replacement for the matched text.  Token options are:
     * 
     * 'type' => ['start'|'end'] The starting or ending point of the
     * emphasized text.  The text itself is left in the source.
     * 
     * 'color' => the color indicator
     * 
     * @access public
     *
     * @param array &$matches The array of matches from parse().
     *
     * @return string A pair of delimited tokens to be used as a
     * placeholder in the source text surrounding the text to be
     * emphasized.
     *
     */
    
    
    function process($matches) {
        // REFCORR111 (ak-011): explicit_raw_nl represents a real source
        // newline inside an explicit list item (such as a blank line before a
        // nested explicit list). Colortext cannot cross a newline, so reject
        // matches whose body spans an explicit_raw_nl token.
        if (strpos($matches[2], $this->wiki->delim) !== false
            && preg_match_all('/' . preg_quote($this->wiki->delim, '/') . '(\d+)' . preg_quote($this->wiki->delim, '/') . '/', $matches[2], $tm)) {
            foreach ($tm[1] as $tid) {
                $tok = isset($this->wiki->tokens[(int)$tid]) ? $this->wiki->tokens[(int)$tid] : null;
                if ($tok !== null && $tok[0] === 'List'
                    && isset($tok[1]['type']) && $tok[1]['type'] === 'explicit_raw_nl') {
                    return $matches[0];
                }
            }
        }
        $start = $this->wiki->addToken($this->rule, array(
            'type' => 'start', 
            'color' => $matches[1]));
        
        $end = $this->wiki->addToken($this->rule, array(
            'type' => 'end', 'color' => $matches[1]));
        
        return $start . $matches[2] . $end;
    }
}

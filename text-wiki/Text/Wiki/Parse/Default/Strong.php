<?php
require_once __DIR__ . '/../../Internal/WikidotInlineEdgeHelper.php';

/**
 * 
 * Parses for strongly-emphasized text.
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
 * Parses for strongly-emphasized text.
 * 
 * This class implements a Text_Wiki_Parse to find source text marked for
 * strong emphasis (bold) as defined by text surrounded by three
 * single-quotes. On parsing, the text itself is left in place, but the
 * starting and ending instances of three single-quotes are replaced with
 * tokens.
 *
 * @category Text
 * 
 * @package Text_Wiki
 * 
 * @author Paul M. Jones <pmjones@php.net>
 * @author Michal Frackowiak
 * 
 */

class Text_Wiki_Parse_Strong extends Text_Wiki_Parse {
    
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
    
    // R2-inline2 correction C1: the original Wikidot regex required a non-whitespace
    // character at both edges of the body, so a bare `****` (an empty bold
    // pair) never paired and its four markers survived as literal text. Live
    // Wikidot consumes the markers and emits nothing: saved-page probe
    // muse-probe-r2in2-strong-p06 (source `****`) renders to an empty page and
    // p05 (`****\nx`) keeps only the line break, while ftml's bold rule returns
    // Elements::None for the empty body (corpus pins test/bold/native and
    // test/bold/empty-pair-feeds-later-rule). The added empty alternative lets
    // the pair match; process() emits no tokens for it, so nothing renders and
    // the surrounding line structure is untouched.
    public $regex = "/\*\*\*\*|\*\*([^\s\n](?:.*[^\s\n])?)\*\*/U";
    protected static $anchorSupportsEdgeLead = null;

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
        // REFCORR125 (#197): guard ** immediately after a leading-whitespace
        // simple-table cell edge (edge_lead) so it cannot close a span opened
        // in an earlier cell, matching Subscript (REFCORR44) / Strikethrough (REFCORR54).
        if (strpos($this->wiki->source, '**') === false) {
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
        $rawDelim = $this->wiki->delim;
        $dq = preg_quote($rawDelim, '/');
        if (!empty($edgeCells)) {
            $this->wiki->source = preg_replace_callback(
                '/' . $dq . '(\d+)' . $dq . '\*\*/',
                function ($m) use ($edgeCells, $rawDelim, &$guarded) {
                    if (isset($edgeCells[(int)$m[1]])) {
                        $guarded = true;
                        return $rawDelim . $m[1] . $rawDelim . "\x0B**";
                    }
                    return $m[0];
                },
                $this->wiki->source
            );
        }
        // REFCORR131 (#220): guard ** immediately before a trailing-whitespace
        // simple-table cell edge (edge_trail) so it cannot open a cross-cell span.
        if (!empty($trailEdgeCells)) {
            $this->wiki->source = preg_replace_callback(
                '/\*\*' . $dq . '(\d+)' . $dq . '/',
                function ($m) use ($trailEdgeCells, $rawDelim, &$guarded) {
                    if (isset($trailEdgeCells[(int)$m[1]])) {
                        $guarded = true;
                        return "**\x0B" . $rawDelim . $m[1] . $rawDelim;
                    }
                    return $m[0];
                },
                $this->wiki->source
            );
        }

        parent::parse();

        // REFCORR138 (#247): Colortext::parse() already restores Anchor
        // edge_lead inside `<Anchor_start> <Anchor_end>` before Strong runs,
        // so parent::parse() handles `**[[a]] [[/a]]y**` without a second pass
        // that falsely wraps authored `** [[a]][[/a]] text**`. Retain the
        // legacy pass only when a historical before-replay overlays an older
        // Anchor.php that lacks edge_lead support.
        if (self::$anchorSupportsEdgeLead === null) {
            $anchorSrc = (string)@file_get_contents(__DIR__ . '/Anchor.php');
            if (strpos($anchorSrc, 'parseAnchorElements') !== false) {
                self::$anchorSupportsEdgeLead = (strpos($anchorSrc, "'edge_lead'") !== false);
            } else {
                $anchorLinkSrc = (string)@file_get_contents(__DIR__ . '/Anchorlink.php');
                self::$anchorSupportsEdgeLead = (strpos($anchorLinkSrc, "'edge_lead'") !== false);
            }
        }
        if (!self::$anchorSupportsEdgeLead) {
            $delim = preg_quote($this->wiki->delim, '/');
            $placeholder = $delim . '\d+' . $delim;
            $regex = '/\*\*([ \t]+((?:' . $placeholder . ')+)[ \t]*[^\s\n](?:.*[^\s\n])?)\*\*/U';
            $this->wiki->source = preg_replace_callback(
                $regex,
                array(&$this, 'processLeadingTokenBody'),
                $this->wiki->source
            );
        }
        if ($guarded) {
            $this->wiki->source = str_replace("\x0B", '', $this->wiki->source);
        }
    }

    function processLeadingTokenBody($matches)
    {
        $body = $matches[1];
        $delim = preg_quote($this->wiki->delim, '/');
        if (!preg_match('/^[ \t]+(' . $delim . '(\d+)' . $delim . ')(' . $delim . '(\d+)' . $delim . ')/', $body, $m)) {
            return $matches[0];
        }
        $startId = (int)$m[2];
        $endId = (int)$m[4];
        $startTok = isset($this->wiki->tokens[$startId]) ? $this->wiki->tokens[$startId] : null;
        $endTok = isset($this->wiki->tokens[$endId]) ? $this->wiki->tokens[$endId] : null;
        if ($startTok === null || $endTok === null
            || $startTok[0] !== 'Anchor' || $endTok[0] !== 'Anchor'
            || !isset($startTok[1]['type']) || $startTok[1]['type'] !== 'start'
            || !isset($endTok[1]['type']) || $endTok[1]['type'] !== 'end') {
            return $matches[0];
        }

        $rest = substr($body, strlen($m[0]));
        $visible = preg_replace('/' . $delim . '\d+' . $delim . '/', '', $rest);
        if (trim($visible) === '') {
            return $matches[0];
        }

        $start = $this->wiki->addToken($this->rule, array('type' => 'start'));
        $end = $this->wiki->addToken($this->rule, array('type' => 'end'));
        return $start . $body . $end;
    }

    function process($matches) {
        $body = isset($matches[1]) ? $matches[1] : '';
        $delim = preg_quote($this->wiki->delim, '/');
        // REFCORR111 (ak-005): explicit_raw_nl represents a real source
        // newline inside an explicit list item (e.g. before a nested native
        // list). Strong cannot cross a newline, so reject matches whose body
        // spans an explicit_raw_nl token.
        if ($body !== '' && strpos($body, $this->wiki->delim) !== false
            && preg_match_all('/' . $delim . '(\d+)' . $delim . '/', $body, $tm)) {
            foreach ($tm[1] as $tid) {
                $tok = isset($this->wiki->tokens[(int)$tid]) ? $this->wiki->tokens[(int)$tid] : null;
                if ($tok !== null && $tok[0] === 'List'
                    && isset($tok[1]['type']) && $tok[1]['type'] === 'explicit_raw_nl') {
                    return $matches[0];
                }
            }
        }
        if (preg_match('/^' . $delim . '(\d+)' . $delim . '$/', $body, $m)) {
            $tok = isset($this->wiki->tokens[(int)$m[1]]) ? $this->wiki->tokens[(int)$m[1]] : null;
            if ($tok !== null && $tok[0] === 'Anchor'
                && isset($tok[1]['type']) && $tok[1]['type'] === 'start'
                && isset($tok[1]['attrs']['href']) && $tok[1]['attrs']['href'] === '') {
                return $body;
            }
        }
        // R2-inline2 correction C1 (continued): an empty body consumes the
        // four markers but emits no start/end tokens, matching live and ftml.
        if ($body === '') {
            return '';
        }
        $body = Text_Wiki_Internal_WikidotInlineEdgeHelper::preserveTrailingEmptyAtomSpace($this->wiki, $body);
        $start = $this->wiki->addToken($this->rule, array(
            'type' => 'start'));
        
        $end = $this->wiki->addToken($this->rule, array(
            'type' => 'end'));
        
        return $start . $body . $end;
    }
}

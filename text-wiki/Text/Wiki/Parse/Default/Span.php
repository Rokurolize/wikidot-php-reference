<?php
require_once __DIR__ . '/../../Internal/WikidotAttrNormalizer.php';
require_once __DIR__ . '/../../Internal/WikidotRecursiveScanner.php';

/**
 *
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
 * Parses for spans.
 *
 * Live Wikidot (settled by saved-page probes muse-probe-r2contain-span-p01
 * through p34 and by ftml's test/span wikidot pins) keeps only class, id,
 * style, role, type and data-* attributes on a span; every other key is
 * dropped, an empty value is omitted, id carries the user-id prefix u-, and
 * data-* keys are lower-cased. The original Wikidot implementation kept only class and
 * forced a style attribute into every token, and additionally stripped
 * visibility:hidden and display:none from style; live preserves both. Empty
 * spans retain their token pair until HTML repair, which may elide them.
 *
 * @category Text
 *
 * @package Text_Wiki
 *
 * @author Michal Frackowiak
 *
 */

class Text_Wiki_Parse_Span extends Text_Wiki_Parse {

    private const PAIR = array(
        'open_prefix' => '[[span',
        // REFCORR273: a tag with a space needs at least one more character, so "[[span_ ]]" stays literal.
        'open_regex' => '/\G\[\[span(_)?((?:\s.[^\]]*)?)\]\]/si',
        'close_needle' => '[[/span]]',
        'close_regex' => '/\G\[\[\/span\]\]/i',
        'lead_regex' => '/\n\s*\z/',
        'tail_regex' => '/\G\n\s*/',
    );

    function parse()
    {
        do {
            $source = $this->wiki->source;
            $this->wiki->source = Text_Wiki_Internal_WikidotRecursiveScanner::scanPaired($source, self::PAIR, array($this, 'process'));
        } while ($source !== $this->wiki->source);
    }

    function process($matches)
    {
        list(, , $body, $open, , $lead, $tail) = $matches;
        $args = Text_Wiki_Internal_WikidotAttrNormalizer::parseStandardAttrs(
            $this->getAttrs(trim($open[2], " \t\n\r\0\x0B")),
            array('keep_empty_data' => true)
        );
        $start = $this->wiki->addToken($this->rule, array('type' => 'start', 'args' => $args));
        $end = $this->wiki->addToken($this->rule, array('type' => 'end'));
        // [[span_]] takes the line breaks around it and the whitespace at its inner edges.
        return $open[1] === '_' ? $start . trim($body, " \n\r\t\v\0") . $end : $lead . $start . $body . $end . $tail;
    }
}

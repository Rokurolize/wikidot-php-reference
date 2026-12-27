<?php
require_once __DIR__ . '/../../Internal/WikidotRecursiveScanner.php';

/**
 *
 * Parses divs.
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
 * Parses divs.
 *
 * @category Text
 *
 * @package Text_Wiki
 *
 * @author Michal Frackowiak
 *
 * @license LGPL
 *
 */

class Text_Wiki_Parse_Div extends Text_Wiki_Parse {

    private const PAIR = array(
        'open_prefix' => '[[div',
        'open_regex' => '/\G\[\[div(_)?(\s.*?)?\]\] *\n/si',
        'close_needle' => '[[/div]]',
        'close_regex' => '/\G\[\[\/div\]\]/i',
        'lead_regex' => '/\n\z/',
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
        list(, , $body, $open, , $lead) = $matches;
        $args = $this->tagAttrs($open[2] ?? '');
        $start = $this->wiki->addToken($this->rule, array('args' => $args, 'type' => 'start'));
        $end = $this->wiki->addToken($this->rule, array('type' => 'end'));
        $body = ($open[1] ?? '') === '_' ? trim($body, " \n\r\t\v\0") : "\n\n" . $body . "\n\n";
        return $lead . $lead . $start . $body . $end;
    }
}

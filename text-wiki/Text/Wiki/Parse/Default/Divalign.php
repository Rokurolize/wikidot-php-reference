<?php
require_once __DIR__ . '/../../Internal/WikidotRecursiveScanner.php';

/**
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
 * Parses alignmnent blocks.
 *
 * @category Text
 * 
 * @package Text_Wiki
 * 
 * @author Michal Frackowiak
 * 
 */

class Text_Wiki_Parse_Divalign extends Text_Wiki_Parse {
    
    /**
     * 
     * The regular expression used to find source text matching this
     * rule.
     * 
     * @access public
     * 
     * @var string
     * 
     */
    
    // The definition. PAIR and the scanner match the same text without PCRE's recursion limit (REFCORR16).
    public $regex = '/^\[\[(=|<|>|==)\]\]\n((?:(?R)|.)*?)\[\[\/\\1\]\]$/msi';

    private const PAIR = array(
        'open_prefix' => '[[',
        'open_regex' => '/\G^\[\[(=|<|>|==)\]\]\n/m',
        'close_needle' => '[[/\1]]',
        'close_regex' => '/\G\[\[\/\1\]\]$/m',
    );

    function process($matches)
    {
        $aligns = array('=' => 'center', '<' => 'left', '>' => 'right', '==' => 'justify');
        return $this->wiki->addToken($this->rule, array('type' => 'start', 'align' => $aligns[$matches[1]]))
            . "\n\n" . $matches[2] . "\n\n" . $this->wiki->addToken($this->rule, array('type' => 'end'));
    }

    function parse()
    {
        do {
            $before = $this->wiki->source;
            $this->wiki->source = Text_Wiki_Internal_WikidotRecursiveScanner::scanPaired($before, self::PAIR, array($this, 'process'));
        } while ($before !== $this->wiki->source);
    }
}

<?php
require_once __DIR__ . '/../../Internal/WikidotRecursiveScanner.php';

/**
 * 
 * Parses for text marked as a code example block.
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
 * Parses for text marked as a code example block.
 * 
 * This class implements a Text_Wiki_Parse to find sections marked as code
 * examples.  Blocks are marked as the string [[code]] on a line by itself,
 * followed by the inline code example, and terminated with the string
 * [[/code]] on a line by itself.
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

class Text_Wiki_Parse_Code extends Text_Wiki_Parse {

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
    public $regex = ';^\[\[code(\s[^\]]*)?\]\]((?:(?R)|.)*?)\[\[/code\]\](\s|$);msi';

    private const PAIR = array(
        'open_prefix' => '[[code',
        'open_regex' => '/\G^\[\[code(\s[^\]]*)?\]\]/im',
        'close_needle' => '[[/code]]',
        'close_regex' => '/\G\[\[\/code\]\](\s|$)/im',
    );

    function parse()
    {
        $this->wiki->source = Text_Wiki_Internal_WikidotRecursiveScanner::scanPaired($this->wiki->source, self::PAIR, array($this, 'process'));
    }

    function process($matches)
    {
        list($full, $attrs, $text, , $close) = $matches;
        $attr = $this->getAttrs(trim($attrs)) + array('type' => '');
        // The whitespace after the closer is not part of the block's source (REFCORR6).
        $claimed = substr($full, 0, strlen($full) - strlen($close[1]));
        return "\n\n" . $this->wiki->addToken($this->rule, array('text' => $text, 'attr' => $attr), false, $claimed) . $close[1];
    }
}

<?php
/**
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
 * Creates a conditional, tag-based block.
 *
 * @category Text
 * 
 * @package Text_Wiki
 * 
 * @author Michal Frackowiak
 * 
 */

require_once __DIR__ . '/../../Internal/WikidotRecursiveScanner.php';

class Text_Wiki_Parse_Iftags extends Text_Wiki_Parse {

    // The definition. PAIR and the scanner match the same text without PCRE's recursion limit (REFCORR16).
    public $regex = ';\[\[iftags(\s[^\]]*)?\]\]((?:(?R)|.)*?)\[\[/iftags\]\];msi';

    private const PAIR = array(
        'open_prefix' => '[[iftags',
        'open_regex' => '/\G\[\[iftags(\s[^\]]*)?\]\]/i',
        'close_needle' => '[[/iftags]]',
        'close_regex' => '/\G\[\[\/iftags\]\]/i',
    );

    function parse()
    {
        $this->wiki->source = Text_Wiki_Internal_WikidotRecursiveScanner::scanPaired($this->wiki->source, self::PAIR, array($this, 'process'));
    }

    /**
    * 
    * Returns the text between the tags if the page has every "+tag", no
    * "-tag" and, where bare tags are given, one of those.
    * 
    * @access public
    *
    * @param array $matches The attributes are at 1 and the text at 2.
    *
    * @return string The text, or nothing.
    *
    */
    
    function process($matches)
    {
        $page = $this->wiki->vars['page']
            ?? DB_PagePeer::instance()->selectByName($GLOBALS['site']->getSiteId(), $this->wiki->vars['pageName'] ?? '');
        if (!$page) {
            return '';
        }

        $tags = array_map('strtolower', $page->getTagsAsArray());
        $any = null;
        foreach (preg_split('/[, ]+/', trim($matches[1])) as $wanted) {
            $sign = substr($wanted, 0, 1);
            $isRequired = $sign === '+' || $sign === '-';
            $found = in_array(strtolower($isRequired ? substr($wanted, 1) : $wanted), $tags, true);
            if (!$isRequired) {
                $any = $any || $found;
            } elseif ($found !== ($sign === '+')) {
                return '';
            }
        }
        return $any === false ? '' : $matches[2];
    }
}

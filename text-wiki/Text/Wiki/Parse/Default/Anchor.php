<?php

// vim: set expandtab tabstop=4 shiftwidth=4 softtabstop=4:
/**
 * Defaultoved anchor rule parser for Text_Wiki.
 *
 * PHP versions 4 and 5
 *
 * @category   Text
 * @package    Text_Wiki
 * @author     Paul M. Jones <pmjones@php.net>
 * @license    http://www.gnu.org/copyleft/lesser.html  LGPL License 2.1
 * @version    $Id$
 * @link       http://pear.php.net/package/Text_Wiki
 */

/**
 * Parses for anchor targets ([[# name]]) and anchor elements ([[a ...]]...[[/a]], [[a_ ...]]...[[/a]]).
 *
 * @category   Text
 * @package    Text_Wiki
 * @author     Paul M. Jones <pmjones@php.net>
 * @license    http://www.gnu.org/copyleft/lesser.html  LGPL License 2.1
 * @version    Release: @package_version@
 * @link       http://pear.php.net/package/Text_Wiki
 */
class Text_Wiki_Parse_Anchor extends Text_Wiki_Parse {
    
    /**
    *
    * The regular expression used to parse the source text for named anchors.
    *
    * @access public
    *
    * @var string
    *
    * @see parse()
    *
    */
    public $regex = '/(\[\[# )([-_A-Za-z0-9.%]+?)(\]\])/i';
    
    function process($matches)
    {
        $name = wikidotAttributeTrim($matches[2]);
        return $this->wiki->addToken($this->rule, array('name' => $name));
    }

}

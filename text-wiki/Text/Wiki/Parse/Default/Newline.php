<?php

/**
 * Finds single newlines, which become line breaks. Blank lines are left for Paragraph.
 *
 * @category Text
 * @package Text_Wiki
 * @author Paul M. Jones <pmjones@php.net>
 * @license LGPL
 */
class Text_Wiki_Parse_Newline extends Text_Wiki_Parse {

    public $regex = '/([^\n])\n(?!\n)/m';

    function process($matches)
    {
        // REFCORR6: the token claims only the line break, not the character before it.
        return $matches[1] . $this->wiki->addToken($this->rule, array(), false, "\n");
    }
}

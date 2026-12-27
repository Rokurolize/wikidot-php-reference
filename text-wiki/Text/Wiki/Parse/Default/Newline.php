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
        return $matches[1] . $this->wiki->addToken($this->rule, array());
    }
}

<?php

/**
*
* Find source text marked for teletype (monospace).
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
* Find source text marked for teletype (monospace).
*
* Defined by text surrounded by two curly braces. On parsing, the text
* itself is left in place, but the starting and ending instances of
* curly braces are replaced with tokens.
*
* Token options are:
*
* 'type' => ['start'|'end'] The starting or ending point of the
* teletype text.  The text itself is left in the source.
*
* @category Text
*
* @package Text_Wiki
*
* @author Paul M. Jones <pmjones@php.net>
* @author Michal Frackowiak
*
*/

class Text_Wiki_Parse_Tt extends Text_Wiki_Parse {

    /**
    *
    * The regular expression used to parse the source text.
    *
    * @access public
    *
    * @var string
    *
    * @see parse()
    *
    */

    public $regex = "/{{({*?.*}*?)}}/U";

    /**
    *
    * Apply the monospace rule with source-context offsets.
    *
    * The base class applies the regex with preg_replace_callback(), which
    * gives process() only the matched text and no surrounding context. Live
    * Wikidot (and ftml's monospace rule) hoist edge padding out of the <tt>
    * container and only re-emit it as a separator when the neighbouring
    * source character is non-whitespace, so the offsets are needed here.
    * preg_match_all() with the same regex walks the same non-overlapping
    * left-to-right matches; literal text between them is copied verbatim.
    *
    * @access public
    *
    * @return void
    *
    */

    function process($matches)
    {
        if (empty($matches[1])) {
            return '';
        }
        return $this->wiki->addToken($this->rule, array('type' => 'start'))
            . $matches[1]
            . $this->wiki->addToken($this->rule, array('type' => 'end'));
    }
}

<?php

/**
 * 
 * Parses for a comment block.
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
 * Parses for a comment block.
 *
 * @category Text
 * 
 * @package Text_Wiki
 * 
 * @author Michal Frackowiak
 * 
 *  */
class Text_Wiki_Parse_Comment extends Text_Wiki_Parse {

    /**
     * 
     * The regular expression used to find source text matching this
     * rule. A leading newline belongs to the comment; the body is
     * dot-all and the delimiters are case-insensitive, as in original Wikidot.
     * 
     * @access public
     * 
     * @var string
     * 
     */
     
    public $regex = '/(\n)?\[!\-\-(.*?)\-\-\]/si';

    // REFCORR357: Prefilter has already stripped whitespace-only lines.
    // An indented comment therefore leaves its spaces between the two LFs,
    // while an unindented one consumes the preceding LF in the regex above.
    // Neither allocates a token. Later rules see the remaining text directly.
    function process($matches)
    {
        return '';
    }
}

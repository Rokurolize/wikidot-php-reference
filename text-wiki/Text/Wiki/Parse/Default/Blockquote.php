<?php

/**
* 
* Parse for block-quoted text.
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
* Parse for block-quoted text.
* 
* Find source text marked as a blockquote, identified by any number of
* greater-than signs '>' at the start of the line, followed by a space,
* and then the quote text; each '>' indicates an additional level of
* quoting.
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

class Text_Wiki_Parse_Blockquote extends Text_Wiki_Parse {

    /**
    * 
    * Regex for parsing the source text.
    * 
    * @access public
    * 
    * @var string
    * 
    * @see parse()
    * 
    */
    
    public $regex = '/\n(>.*\n)(?!>)/Us';

    /**
    * 
    * Generates a replacement for the matched text.
    * 
    * Token options are:
    * 
    * 'type' =>
    *     'start' : the start of a blockquote
    *     'end'   : the end of a blockquote
    *
    * 'level' => the indentation. A start has that of the deepest quote it opens with
    * 
    * @access public
    *
    * @param array &$matches The array of matches from parse().
    *
    * @return A series of text and delimited tokens marking the different
    * list text and list elements.
    *
    */
    
    function process($matches)
    {
        $return = '';
        $depth = 0;

        // The number of ">" is the level. A line without a space after them is dropped.
        preg_match_all('/^(>+) (.*\n)/Um', $matches[1], $lines, PREG_SET_ORDER);
        foreach ($lines as list(, $marks, $text)) {
            $level = strlen($marks);

            while ($depth < $level) {
                $depth++;
                $return .= "\n" . $this->wiki->addToken($this->rule, array('type' => 'start', 'level' => $level - 1)) . "\n\n";
            }

            // Two line breaks let the text after a deeper quote be a paragraph.
            while ($depth > $level) {
                $depth--;
                $return .= "\n\n" . $this->wiki->addToken($this->rule, array('type' => 'end', 'level' => $depth)) . "\n\n";
            }

            $return .= $text;
        }

        $return .= "\n";
        while ($depth > 0) {
            $depth--;
            $return .= $this->wiki->addToken($this->rule, array('type' => 'end', 'level' => $depth));
        }

        return wikidotBlockPlacement("\n", '', $return, '', "\n\n", '');
    }
}

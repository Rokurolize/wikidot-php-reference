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
    * 'level' => the indent level (0 for the first level, 1 for the
    * second, etc)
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
        // the replacement text we will return to parse()
        $return = '';
        
        // the list of post-processing matches
        $list = array();
        
        // create an array called $list that contains a new set of
        // matches for the various list-item elements.
        preg_match_all(
            '=^(\>+) (.*\n)=Ums',
            $matches[1],
            $list,
            PREG_SET_ORDER
        );
        
        // the number of currently open levels; only this count is ever
        // read, so the dummy values the old stack pushed were dead.
        $depth = 0;
        
        // loop through each list-item element.
        foreach ($list as $val) {
            
            // $val[0] is the full matched list-item line
            // $val[1] is the number of initial '>' chars (indent level)
            // $val[2] is the quote text
            
            // we number levels starting at 1, not zero
            $level = strlen($val[1]);
            
            // get the text of the line
            $text = $val[2];
            
            // add a level to the list?
            while ($level > $depth) {
                
                // the current indent level is greater than the number
                // of open levels, so we must be starting a new
                // level...
                $depth++;
                
                $return .= "\n";
                
                // ...and add a start token to the return.
                $return .= $this->wiki->addToken(
                    $this->rule, 
                    array(
                        'type' => 'start',
                        'level' => $level - 1
                    )
                );
                
                $return .= "\n\n";
            }
            
            // remove a level?
            while ($depth > $level) {
                
                // as long as the open-level count is greater than the
                // current indent level, we need to end list types.
                // continue adding end-list tokens until the open count
                // and the indent level are the same.
                $depth--;
                
                $return .= "\n\n";
                
                $return .= $this->wiki->addToken(
                    $this->rule, 
                    array (
                        'type' => 'end',
                        'level' => $depth
                    )
                );
                
                // R2-BLOCK C3: original Wikidot left only one newline after a
                // shallower-level end token, so the Paragraph rule never
                // wrapped the first line back at the lower depth and the
                // reference emitted a bare <br /> instead of a paragraph.
                // Live (probe muse-probe-r2block-bq-nested-mixed and the
                // native corpus pin) and ftml both form a paragraph there;
                // two newlines let the existing Paragraph rule do so.
                $return .= "\n\n";
            }
            
            // add the line text.
            $return .= $text;
        }
        
        // the last line may have been indented.  create end-tokens
        // until no levels remain open.
        $return .= "\n";
        
        while ($depth > 0) {
            $depth--;
            $return .= $this->wiki->addToken(
                $this->rule, 
                array (
                    'type' => 'end',
                    'level' => $depth
                )
            );
        }
        
        // we're done!  send back the replacement text.
        return "\n$return\n\n";
    }
}

<?php
require_once __DIR__ . '/../../Internal/WikidotRowDefinitionScanner.php';

/**
* 
* Parses for table markup.
* 
* @category Text
* 
* @package Text_Wiki
* 
* @author Paul M. Jones <pmjones@php.net>
* 
* @license LGPL
* 
* @version $Id$
* 
*/

/**
* 
* Parses for table markup.
* 
* This class implements a Text_Wiki_Parse to find source text marked as a
* set of table rows, where a line start and ends with double-pipes (||)
* and uses double-pipes to separate table cells.  The rows must be on
* sequential lines (no blank lines between them) -- a blank line
* indicates the beginning of a new table.
*
* @category Text
* 
* @package Text_Wiki
* 
* @author Paul M. Jones <pmjones@php.net>
* 
*/

class Text_Wiki_Parse_Table extends Text_Wiki_Parse {

    /**
    * 
    * The regular expression used to parse the source text and find
    * matches conforming to this rule.  Used by the parse() method.
    * 
    * @access public
    * 
    * @var string
    * 
    * @see parse()
    * 
    */
    
    public $regex = '/\n(\|\|.*)\n(?!\|\|)/Us';

    /**
    * 
    * Generates a replacement for the matched text.
    * 
    * Token options are:
    * 
    * 'type' => 'table_start', 'table_end', 'row_start', 'row_end',
    *     'cell_start' or 'cell_end'
    * 
    * 'span' => column span (for the cells)
    * 
    * 'attr' => 'left', 'right', 'center', 'header' or null (for the cells)
    * 
    * @access public
    *
    * @param array &$matches The array of matches from parse().
    *
    * @return A series of text and delimited tokens marking the different
    * table elements and cell text.
    *
    */
    
    function process($matches)
    {
        $markers = array('> ' => 'right', '= ' => 'center', '< ' => 'left', '~ ' => 'header');
        $return = '';

        foreach (Text_Wiki_Internal_WikidotRowDefinitionScanner::rowLines($matches[1]) as $row) {
            $return .= $this->wiki->addToken($this->rule, array('type' => 'row_start'));

            // The text before the first double-pipe and after the last one is dropped.
            $span = 1;
            foreach (Text_Wiki_Internal_WikidotRowDefinitionScanner::cellValues($row) as $cell) {
                // Nothing between two double-pipes widens the next cell.
                if ($cell === '') {
                    $span++;
                    continue;
                }

                $attr = $markers[substr($cell, 0, 2)] ?? null;
                if ($attr !== null) {
                    $cell = substr($cell, 2);
                }
                $options = array('attr' => $attr, 'span' => $span);
                $return .= $this->wiki->addToken($this->rule, array('type' => 'cell_start') + $options)
                    . $cell
                    . $this->wiki->addToken($this->rule, array('type' => 'cell_end') + $options);
                $span = 1;
            }

            $return .= $this->wiki->addToken($this->rule, array('type' => 'row_end'));
        }

        return "\n" . $this->wiki->addToken($this->rule, array('type' => 'table_start'))
            . $return
            . $this->wiki->addToken($this->rule, array('type' => 'table_end')) . "\n\n";
    }
}

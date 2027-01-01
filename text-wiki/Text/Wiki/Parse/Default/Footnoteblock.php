<?php

/**
* 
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
* Defines the place where footnotes whould be placed.
*
* @category Text
* 
* @package Text_Wiki
* 
* @author Michal Frackowiak
* 
*/

class Text_Wiki_Parse_Footnoteblock extends Text_Wiki_Parse {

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

	// Without a tag the block goes to the end of the page.
	public $regex = '/\[\[footnoteblock(\s+[^\]]+)?\]\]|$/s';

    function parse()
    {
        if (stripos($this->wiki->source, '[[footnoteblock') === false && count($this->wiki->vars['footnotes'] ?? array()) === 0) {
            return;
        }
        $this->wiki->source = preg_replace_callback($this->regex, array($this, 'process'), $this->wiki->source, 1);
    }

    function process($matches)
    {
    		$footnotes = $this->wiki->vars['footnotes'] ?? array();
    		if(count($footnotes) == 0){
    			return '';
    		} // render nothing if no footnotes.
        // REFCORR360. The first line shares the item opener. Paragraph
        // handles the remaining runs normally. A synthetic break here
        // would shift every later token even if it never rendered.
        $inside = '';
        if (!isset($this->wiki->parseObj['Footnoteitem'])) {
            $this->wiki->loadParseObj('Footnoteitem');
        }
        $itemRule = $this->wiki->parseObj['Footnoteitem']->rule;
        foreach ($footnotes as $id => $content) {
            $inside .= $this->wiki->addToken($itemRule, array('type' => 'start', 'id' => $id + 1))
                . $content . "\n\n"
                . $this->wiki->addToken($itemRule, array('type' => 'end', 'id' => $id + 1));
        }

    	$args = $this->getAttrs($matches[1] ?? '');
    	$title = $args['title'] ?? null;
        $start = $this->wiki->addToken($this->rule, array('type'=>'start', 'title' => $title));
        $end = $this->wiki->addToken($this->rule, array('type'=>'end'));
        return wikidotBlockPlacement("\n", $start, $inside, $end, "\n", '');
    }
}

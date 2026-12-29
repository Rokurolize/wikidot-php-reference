<?php

/**
 * 
 * Parses the [[bibliography]] block.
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
 * Parses the [[bibliography]] block.
 *
 * @category Text
 * 
 * @package Text_Wiki
 * 
 * @author Michal Frackowiak
 * 
 */

class Text_Wiki_Parse_Bibliography extends Text_Wiki_Parse {

    public $regex = null;

    function parse() {
        $regex = '/^\[\[bibliography(\s+[^\]]+)?\]\](.*?)\[\[\/bibliography\]\][ ]*$/sm';
        $this->wiki->source = preg_replace_callback($regex, array(
            &$this, 'process'), $this->wiki->source, 1);
    }

    function process($matches) {
        if (!isset($this->wiki->parseObj['Bibitem'])) {
            $this->wiki->loadParseObj('Bibitem');
        }
        $args = $this->getAttrs($matches[1]);
        // Bibitem claims the lines of the form ": label : text".
        $inside = preg_replace_callback('/^:\s?([a-z0-9]+)\s?:\s(.*)$/mi', fn($entry) => $this->wiki->parseObj['Bibitem']->process($entry), $matches[2]);

        return "\n" . $this->wiki->addToken($this->rule, array('type' => 'start', 'title' => $args['title'] ?? null))
            . str_replace("\n", ' ', $inside)
            . $this->wiki->addToken($this->rule, array('type' => 'end')) . "\n";
    }

}

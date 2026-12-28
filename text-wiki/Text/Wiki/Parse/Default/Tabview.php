<?php

/**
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
 * Parses for tabviews.
 *
 * @category Text
 * 
 * @package Text_Wiki
 * 
 * @author Michal Frackowiak
 * 
 */

class Text_Wiki_Parse_Tabview extends Text_Wiki_Parse {

    const OPENER = '(?>\[\[tab(?:\s.*?)?\]\])';
    const CLOSER = '\[\[\/tab\]\]\s*';
    const END = '\[\[\/(?:tabview|tabs)\]\]';

    /**
     * 
     * The regular expression used to find source text matching this
     * rule: the opener, a run of tabs, and the end. The run steps over
     * an opener that follows a closer, so that an end within its title
     * does not count, and it ends at the first closer before an end. If
     * there is none, the first end in the text counts after all.
     * 
     * The steps are possessive. A repeated group for each tab would try
     * every way to split a run without an end (REFCORR419).
     * 
     * @access public
     * 
     * @var string
     * 
     */
    
    public $regex = '/^\[\[(?:tabview|tabs)(?>(\s.*?)?\]\]\s*(?=' . self::OPENER . '))('
        . self::OPENER . '(?:' . self::CLOSER . self::OPENER . '|(?!' . self::CLOSER . self::END . ').)*+' . self::CLOSER
        . '|' . self::OPENER . '.*?' . self::CLOSER
        . ')' . self::END . ' */msi';

    private $_tabviewCounter;
    private $_endTabToken;
    private $_tabs;

    function parse() {
        $this->_tabviewCounter = 0;
        do {
            $before = $this->wiki->source;
            $this->wiki->source = preg_replace_callback($this->regex, array($this, 'process'), $before);
        } while ($before !== $this->wiki->source);
    }

    function process($matches) {
        $this->_tabs = array();

        // The start is not used, but it takes a token number (REFCORR367).
        $this->wiki->addToken($this->rule, array('type' => 'tabStart'));
        $this->_endTabToken = $this->wiki->addToken($this->rule, array('type' => 'tabEnd'));

        $content = preg_replace_callback(';\[\[tab(\s+[^\]]+?)?((?:\s+[a-z0-9\-_]+="[^"]+")+)?\]\](.*?)\[\[\/tab\]\]\n*;msi', array(
            $this, '_handleTab'), $matches[2]);

        $start = $this->wiki->addToken($this->rule, array('type' => 'start', 'tabs' => $this->_tabs, 'tabviewId' => $this->_tabviewCounter));
        $end = $this->wiki->addToken($this->rule, array('type' => 'end', 'tabviewId' => $this->_tabviewCounter));
        $this->_tabviewCounter++;

        // Live prints the attributes twice before the tabs.
        return $matches[1] . $matches[1] . $start . "\n\n" . $content . "\n\n" . $end;
    }

    protected function _handleTab($matches) {
        list(, $title, $attributes, $content) = $matches;
        // The first attribute is matched as the title when there is no title.
        if (preg_match(';^[a-z0-9\-_]+="[^"]+"$;si', trim($title))) {
            $attributes .= ' ' . $title;
            $title = '';
        }
        $title = $this->getAttrs(trim($attributes))['title'] ?? trim($title);

        $start = $this->wiki->addToken($this->rule, array('type' => 'tabStart', 'tabId' => count($this->_tabs)));
        $this->_tabs[] = trim($title ?: 'untitled');
        return $start . "\n\n" . $content . "\n\n" . $this->_endTabToken;
    }

}

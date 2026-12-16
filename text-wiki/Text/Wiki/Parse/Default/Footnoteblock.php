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

	public $regex = null;
    protected $matchedAtEof = false;
    protected $matchedBeforeScoredList = false;
    protected $matchedBofBeforeScoredList = false;
    
    function parse(){
    		$this->wiki->vars['empty_footnoteblock_at_eof'] = false;
    		$this->matchedAtEof = false;
    		$this->matchedBeforeScoredList = false;
    		$this->matchedBofBeforeScoredList = false;
    		// REFCORR160 (#317) / REFCORR171 (#363): consume trailing horizontal
		// whitespace on the [[footnoteblock]] line when followed by EOL or EOF,
		// and track whether *this* matched [[footnoteblock]] sits at EOF (so a
		// later duplicate [[footnoteblock]] at EOF does not suppress mid-doc ws).
		$regex = '/(\[\[footnoteblock(\s+[^\]]+)?\]\])([ \t]*(?=\n|\z))?|($)/s';
    		if (preg_match($regex, $this->wiki->source, $m, PREG_OFFSET_CAPTURE)) {
    			$matchStart = $m[0][1];
    			$matchEnd = $matchStart + strlen($m[0][0]);
    			$afterMatch = substr($this->wiki->source, $matchEnd);
    			$beforeMatch = substr($this->wiki->source, 0, $matchStart);
    			$matchedAtBof = (isset($m[1][0]) && $m[1][0] !== '' && trim($beforeMatch, " \t\r\n") === '');
    			$this->matchedBeforeScoredList = (isset($m[1][0]) && $m[1][0] !== '' && preg_match('/^\n(?:[ \t]*\n)*\[\[(?:ul|ol)_(?:\s[^\]]*)?\]\]/i', $afterMatch) === 1);
    			$this->matchedBofBeforeScoredList = ($matchedAtBof && $this->matchedBeforeScoredList);
    			$this->matchedAtEof = (isset($m[1][0]) && $m[1][0] !== '' && trim($afterMatch, " \t\r\n") === '');
    			$plain = array();
    			foreach ($m as $k => $v) {
    				$plain[$k] = $v[0];
    			}
    			$replacement = $this->process($plain);
    			$this->wiki->source = substr($this->wiki->source, 0, $matchStart)
    				. $replacement
    				. $afterMatch;
    		}
    }
    
    function process($matches)
    {
    		$footnotes = $this->wiki->vars['footnotes'] ?? array();
    		if(count($footnotes) == 0){
    			// REFCORR157 (#313): explicit empty [[footnoteblock]] at EOF suppresses
    			// ExplicitListParser's trailing EOF <br /> after [[/ul]]/[[/ol]].
    			if (!empty($matches[1]) && $this->matchedAtEof) {
    				$this->wiki->vars['empty_footnoteblock_at_eof'] = true;
    			}
    			// REFCORR180 (#401): preserve trailing horizontal whitespace on a
    			// mid-document empty [[footnoteblock]] line so Newline emits <br />
    			// before the following block/heading; keep BOF and EOF trailing
    			// whitespace consumed (REFCORR160 #317 / REFCORR163).
    			if (!empty($matches[3]) && !$this->matchedAtEof && !$this->matchedBofBeforeScoredList) {
    				return $matches[3];
    			}
    			return '';
    		} // render nothing if no footnotes.
        // REFCORR360. The first line shares the item opener. Paragraph
        // handles the remaining runs normally. A synthetic break here
        // would shift every later token even if it never rendered.
        $inside = '';
        $itemRule = $this->wiki->parseObj['Footnoteitem']->rule;
        foreach ($footnotes as $id => $content) {
            $inside .= $this->wiki->addToken($itemRule, array('type' => 'start', 'id' => $id + 1))
                . $content . "\n\n"
                . $this->wiki->addToken($itemRule, array('type' => 'end', 'id' => $id + 1));
        }

    	$args = $this->getAttrs($matches[2] ?? '');
    	$title = $args['title'] ?? null;
    	// REFCORR169 (#353): preserve trailing horizontal whitespace on a
    	// mid-document non-empty [[footnoteblock]] line so Newline emits <br />;
    	// keep EOF trailing whitespace consumed (REFCORR160 #317).
    	// REFCORR214 (#514): also omit trailing horizontal whitespace when a
    	// non-empty [[footnoteblock]] is immediately followed by a scored [[ul_]]/[[ol_]].
    	$trailWs = '';
    	if (!empty($matches[3]) && !$this->matchedAtEof && !$this->matchedBeforeScoredList) {
    		$trailWs = $matches[3];
    	}
        return "\n".$this->wiki->addToken($this->rule, array('type'=>'start', 'title' => $title))
        		.$inside
        		.$this->wiki->addToken($this->rule, array('type'=>'end'))."\n".$trailWs;
    }
}

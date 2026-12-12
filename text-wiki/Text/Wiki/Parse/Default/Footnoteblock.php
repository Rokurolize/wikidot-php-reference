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
    protected $matchedAtBof = false;
    
    function parse(){
    		$this->wiki->vars['empty_footnoteblock_at_eof'] = false;
    		$this->matchedAtEof = false;
    		$this->matchedAtBof = false;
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
    			$this->matchedAtBof = (isset($m[1][0]) && $m[1][0] !== '' && trim($beforeMatch, " \t\r\n") === '');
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
    			if (!empty($matches[3]) && !$this->matchedAtEof && !$this->matchedAtBof) {
    				return $matches[3];
    			}
    			return '';
    		} // render nothing if no footnotes.
    		$inside = '';
    		$fni = $this->wiki->parseObj['Footnoteitem'];

    		foreach($footnotes as $id => $content){
    			// A footnote body of two paragraphs is re-parsed after this
    			// assembly. The Paragraph rule leaves the blank line between
    			// the unwrapped lead and the next paragraph as raw newlines,
    			// and Tighten then deletes every remaining newline, so the
    			// rendered body was "first para<p>second para</p>". Live
    			// (muse-probe-r2notes-fnb24) keeps the break:
    			// "first para\n<p>second para</p>". A parabreak token placed
    			// on the lead side of the first blank line renders that
    			// newline itself. Later paragraphs already separate through
    			// the paragraph-end renderer, so only the first break is marked.
    			$marked = false;
    			$delim = preg_quote($this->wiki->delim, '/');
    			$content = preg_replace_callback(
    				'/\n[ ]*\n(?=\s*' . $delim . '(\d+)' . $delim . ')?/',
    				function ($m) use ($fni, &$marked) {
    					if ($marked) {
    						return $m[0];
    					}
    					$marked = true;
    					// REFCORR128 (#206): Math::process() wraps [[math]] in
    					// leading \n\n and renders starting with an inline
    					// <span class="equation-number">; inserting a parabreak
    					// newline before a Math token folds into a spurious space
    					// in Stage 2 libtidy.
    					if (isset($m[1]) && $m[1] !== '') {
    						$tok = $this->wiki->tokens[(int) $m[1]] ?? null;
    						if ($tok !== null && $tok[0] === 'Math') {
    							return $m[0];
    						}
    					}
    					return $this->wiki->addToken(
    						$fni->rule, array('type' => 'parabreak')) . $m[0];
    				},
    				$content
    			);
    			$inside.=$this->wiki->addToken($fni->rule, array('type'=>'start', 'id' => $id+1))
    					.$content."\n\n"
    					.$this->wiki->addToken($fni->rule, array('type'=>'end', 'id' => $id+1));
    		}
    	
    	$args = $this->getAttrs($matches[2] ?? '');
    	$title = $args['title'] ?? null;
    	// REFCORR169 (#353): preserve trailing horizontal whitespace on a
    	// mid-document non-empty [[footnoteblock]] line so Newline emits <br />;
    	// keep EOF trailing whitespace consumed (REFCORR160 #317).
    	$trailWs = '';
    	if (!empty($matches[3]) && !$this->matchedAtEof) {
    		$trailWs = $matches[3];
    	}
        return "\n".$this->wiki->addToken($this->rule, array('type'=>'start', 'title' => $title))
        		.$inside
        		.$this->wiki->addToken($this->rule, array('type'=>'end'))."\n".$trailWs;
    }
}

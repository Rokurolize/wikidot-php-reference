<?php
require_once __DIR__ . '/../../Internal/WikidotRecursiveScanner.php';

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
* Parses for text marked as a math block.
* 
* This class implements a Text_Wiki_Parse to find math invocation code, 
* i.e. [[math label]] equation [[/math]]
*
* @category Text
* 
* @package Text_Wiki
* 
* @author Michal Frackowiak
* 
*/

class Text_Wiki_Parse_Math extends Text_Wiki_Parse {

    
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
    
    // The definition. PAIR and the scanner match the same text without PCRE's recursion limit (REFCORR16).
    public $regex = ';^\[\[math(\s+[a-z0-9_]*?)?((?:\s+[a-z0-9]+="[^"]*"))*\s*\]\]((?:(?R)|.)*?)\n\[\[/math\]\](\s|$);msi';
    /**
    * 
    * Generates a token entry for the matched text.  Token options are:
    * 
    * 'text' => The full matched text, not including the <code></code> tags.
    * 
    * @access public
    *
    * @param array &$matches The array of matches from parse().
    *
    * @return A delimited token number to be used as a placeholder in
    * the source text.
    *
    */
    
    function process($matches){
        
        if(($this->wiki->vars['math_id'] ?? null) == null){
    			$this->wiki->vars['math_id'] = 1;
    	}
    	$id = $this->wiki->vars['math_id'];
    	$this->wiki->vars['math_id']++;
        
	    $label = trim($matches[1]);
	    $content = trim($matches[2]);
	    
	    if(preg_match(';include\s*\{|input\s*\{;is', $content)){
	    	throw new ProcessException("Invalid LaTeX expression(s) found.");	
	    }
	    
	    $args = $this->getAttrs($matches[3][2] ?? '');
        // Only a lower-case "type" counts.
        $type = $args['type'] ?? 'equation';

        $options = array('label'=>$label, 'content'=>$content, 'id'=>$id, 'type' => $type);
        $this->wiki->vars['equationsArray'][$label] = $id;
        return "\n\n".$this->wiki->addToken($this->rule, $options)."\n\n";
    }

    private const PAIR = array(
        'open_prefix' => '[[math',
        'open_regex' => '/\G^\[\[math(\s+[a-z0-9_]*?)?((?:\s+[a-z0-9]+="[^"]*"))*\s*\]\]/im',
        'close_needle' => '[[/math]]',
        'close_regex' => '/\G\n\[\[\/math\]\](?:\s|$)/im',
    );

    function parse()
    {
        $this->wiki->source = Text_Wiki_Internal_WikidotRecursiveScanner::scanPaired($this->wiki->source, self::PAIR, array($this, 'process'));
    }
}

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
* Parses for [[size]] tags.
*
* @category Text
* 
* @package Text_Wiki
* 
* @author Michal Frackowiak
* 
*/

class Text_Wiki_Parse_Size extends Text_Wiki_Parse {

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

	// REFCORR5 Batch 8 (p26): a recursive body lets a valid outer pair claim a
	// span containing an invalid inner pair, which stays literal in the body.
	public $regex = '/\[\[size\s([^\]]+)\]\]((?:(?R)|.)*?)\[\[\/size\]\]/msi'; 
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
    
    function process($matches)
    {
    		
    		// REFCORR94 (#2448): isolated live captures prove leading/trailing newlines
    		// around the size argument (e.g. `[[size 2em\n]]`, `[[size \n2em\n]]`) are
    		// accepted by live Wikidot; only newlines inside the size value fail trim()
    		// + $allowedSizes below.
    		$content =$matches[2];
    
    		$size = trim($matches[1]);
    		
    		$allowedSizes = array(
    			'/^[0-9\.]{1,5}(em|px|%)$/',
    			'/^xx\-small$/',
			'/^x\-small$/',
			'/^small$/',
			'/^medium$/',
			'/^large$/',
			'/^x\-large$/',
			'/^xx\-large$/',
			'/^smaller$/',
			'/^larger$/'
    		);
    
    		$good = false;
    		foreach($allowedSizes as $as){
    			if(preg_match($as, $size)){
    				$good=true;
    				break;
    			}
    		}
    		
    		if($good==false){
    			return $matches[0];	
    		}
    
        return $this->wiki->addToken($this->rule, array('type' => 'start', 'size' => $size))
            . $content . $this->wiki->addToken($this->rule, array('type' => 'end'));
    }

    function parse(){
        $scanConfig = array(
            'open_prefix' => '[[size',
            'open_regex' => '/\G\[\[size\s([^\]]+)\]\]/i',
            'close_needle' => '[[/size]]',
            'close_regex' => '/\G\[\[\/size\]\]/i',
        );
        do {
            $oldSource = $this->wiki->source;
            $this->wiki->source = Text_Wiki_Internal_WikidotRecursiveScanner::scanPaired(
                $oldSource, $scanConfig, array($this, 'process')
            );
        } while ($oldSource != $this->wiki->source);
    }
}

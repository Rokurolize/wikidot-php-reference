<?php
require_once __DIR__ . '/../../Internal/WikidotStringUtils.php';
require_once __DIR__ . '/../../Internal/WikidotAttributePolicy.php';
/**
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
 * Creates an iframe.
 *
 * @category Text
 * 
 * @package Text_Wiki
 * 
 * @author Michal Frackowiak
 * 
 */
class Text_Wiki_Parse_Iframe extends Text_Wiki_Parse {

	 public $conf = array(
        'schemes' => array(
            'http://',
            'https://',
            'ftp://',
            'gopher://',
            'news://',
            'mailto:',
            'mms://'
        )
    );

	public $regex = '';

	function __construct($obj){
		parent::__construct($obj);

        // convert the list of recognized schemes to a regex-safe string,
        // where the pattern delim is a slash
        $tmp = array();
        $list = $this->getConf('schemes', array());
        foreach ($list as $val) {
            $tmp[] = preg_quote($val, '/');
        }
        $schemes = implode('|', $tmp);
        
        // build the regex
        $urlRegex =
            "(?:(?:$schemes)" . // allowed schemes
            "(?:" . // start pattern
            "[^ \\/\"\'{$this->wiki->delim}]*\\/" . // no spaces, backslashes, slashes, double-quotes, single quotes, or delimiters;
            ")*" . // end pattern
            "[^ \\t\\n\\/\"{$this->wiki->delim}]*?)";
            
		$this->regex = ';\[\[iframe\s+('.$urlRegex.')(\s+.*?)?\]\];si'; 
		
	}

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
    	
    	$options = array();
        // The greedy tail keeps newlines in the matched URL but live drops them from src, so strip them here.
        // REFCORR85: live normalizes final-segment backslashes to forward slashes and collapses/trims ASCII whitespace in attribute values.
	$options['src'] = wikidotNormalizeUrlSegment($matches[1], true);
    	
	$attr = $this->getAttrs(wikidotTrimAscii($matches[2] ?? ''));
    	
    	$iframeAttributes = Text_Wiki_Internal_WikidotAttributePolicy::IFRAME;
    	
    	foreach($iframeAttributes as $a){
    		$val = isset($attr[$a]) ? (string) $attr[$a] : '';
    		$val = preg_replace('/[ \t\r\n]+/', ' ', $val);
    		$options[$a] = trim($val, " \t\r\n");
    	}
    	
    	$token = $this->wiki->addToken(
            $this->rule, $options
        );
        
        return $token;

    }

}

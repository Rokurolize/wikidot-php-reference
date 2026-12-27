<?php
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
 * Creates a conditional, tag-based block.
 *
 * @category Text
 * 
 * @package Text_Wiki
 * 
 * @author Michal Frackowiak
 * 
 */
require_once dirname(__FILE__) . '/Expr.php';
require_once dirname(__FILE__) . '/Ifexpr.php';
require_once dirname(__FILE__) . '/../../Internal/ExprEvaluator.php';
require_once __DIR__ . '/../../Internal/WikidotRecursiveScanner.php';

class Text_Wiki_Parse_Iftags extends Text_Wiki_Parse {


    // The definition. PAIR and the scanner match the same text without PCRE's recursion limit (REFCORR16).
    public $regex = ';\[\[iftags(\s[^\]]*)?\]\]((?:(?R)|.)*?)\[\[/iftags\]\];msi';

    private const PAIR = array(
        'open_prefix' => '[[iftags',
        'open_regex' => '/\G\[\[iftags(\s[^\]]*)?\]\]/i',
        'close_needle' => '[[/iftags]]',
        'close_regex' => '/\G\[\[\/iftags\]\]/i',
    );


	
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
    
    function parse()
    {
        $this->evalHashIf();
        $this->wiki->source = Text_Wiki_Internal_WikidotRecursiveScanner::scanPaired($this->wiki->source, self::PAIR, array($this, 'process'));
    }



    /**
     * Shared pipe branch splitter for [[#if ...]] and [[#ifexpr ...]].
     */
    public static function splitBranches($interior)
    {
        return Text_Wiki_Internal_ExprEvaluator::splitBranches($interior);
    }

    /**
     * REFCORR89 (#2280 + I1-I4 live parity): resolve Wikidot's [[#if ...]],
     * [[#ifexpr ...]], and [[#expr ...]] parser functions in a single
     * non-recursive left-to-right pass before Comment, Div, Anchor, Url, and
     * Paragraph rules run (while already after Code/Html/Raw tokenization).
     */
    private function evalHashIf()
    {
        $src = $this->wiki->source;
        if (stripos($src, '[[#if') === false && stripos($src, '[[#expr') === false) {
            return;
        }
        $this->wiki->source = preg_replace_callback(
            '/\[\[#(ifexpr|expr|if)([ \t])(.*?)\]\]/si',
            function ($m) {
                $name = $m[1];
                $lower = strtolower($name);
                $interior = $m[3];
                if ($lower === 'ifexpr') {
                    // Live Wikidot is case-sensitive: wrong-case #IFEXPR/#IfExpr
                    // matches the parser-function dispatcher and renders empty.
                    if ($name !== 'ifexpr') {
                        return '';
                    }
                    return Text_Wiki_Parse_Ifexpr::evalBody($interior);
                }
                if ($lower === 'expr') {
                    if ($name !== 'expr') {
                        return '';
                    }
                    // REFCORR92 (#2348 Case 2): live Wikidot trims trailing
                    // spaces, tabs, and newlines before `]]` in [[#expr ...]].
                    return Text_Wiki_Parse_Expr::evaluate(rtrim($interior, " \t\n\r"));
                }
                // #if
                // REFCORR95 (#2525): wrong-case #IF/#If matches dispatcher and renders empty.
                if ($name !== 'if') {
                    return '';
                }
                $parts = self::splitBranches($interior);
                // REFCORR92 (#2347): on live Wikidot, [[#if ...]] closes at the
                // first `]]` and evaluates to "" whenever no ` | ` separator is present.
                if (count($parts) === 1) {
                    return '';
                }
                $condition = str_replace("\x01", "\t", $parts[0]);
                $authored = $condition;
                // REFCORR95 (#2528): live Wikidot trims ASCII spaces (not tabs)
                // before checking falsy sentinels, so `\t0\t` is truthy.
                $semantic = trim($condition, " ");
                // REFCORR91 (#2338): live Wikidot checks `false` and `null`
                // case-sensitively (`FALSE` and `NULL` are both truthy).
                $truth = ($authored !== '' && $semantic !== '0'
                    && $semantic !== 'null' && $semantic !== 'false');
                // REFCORR88 (#2218) + REFCORR89 (#2280): true branch is parts[1],
                // false branch is parts[2] (discarding trailing fields beyond the
                // third ` | ` separator). REFCORR93 (#2393): preserve branch
                // whitespace (only trailing spaces/tabs before `]]` are trimmed).
                $whenTrue = isset($parts[1]) ? $parts[1] : '';
                $whenFalse = isset($parts[2]) ? $parts[2] : '';
                return $truth ? $whenTrue : $whenFalse;
            }
            ,
            $src
        );
    }

    function process($matches)
    {
    	$page = $this->wiki->vars['page'] ?? null;
    	if(!$page){
    		$pageName = $this->wiki->vars['pageName'] ?? '';
	    	$site = $GLOBALS['site'];
	    	$page = DB_PagePeer::instance()->selectByName($site->getSiteId(), $pageName);
    	}
    	if(!$page) {
    		return;
    	}
    	
    	$tags = $page->getTagsAsArray();
    	$hasTag = function($needle) use ($tags) { foreach($tags as $tag) { if (strcasecmp($tag, $needle) === 0) { return true; } } return false; };	

    	
    	$tags0 = preg_split(';[, ]+;', trim($matches[1]));
    	
    	$allTags = array();
    	$noTags = array();
    	$anyTags = array();
    	
    	foreach($tags0 as $t){
    		if (substr($t, 0, 1) == '+') {
               $allTags[] = substr($t, 1);
            } elseif (substr($t, 0, 1) == '-') {
               $noTags[] = substr($t, 1);
            } else {
            	$anyTags[] = $t;
            }
    	}
    	
    	if(count($allTags) > 0){
    		foreach($allTags as $t){
    			/* If any of the required tags is not present, return ''. */
    			if(!$hasTag($t)){
    				return '';
    			}
    		}
    	}
   		if(count($noTags) > 0){
    		foreach($noTags as $t){
    			/* If any of the forbidden tags is present, return ''. */
    			if($hasTag($t)){
    				return '';
    			}
    		}
    	}
    	
    	if(count($anyTags) > 0){
    		foreach($anyTags as $t){
    			/* If any of the "any" tags is present, return the content. */
    			if($hasTag($t)){
    				return $matches[2];
    			}
    		}
    		/* If not, return ''. */
    		return '';
    	}
    	
    	/* If we are here, the content should be returned. */
    	return $matches[2];
    }

}

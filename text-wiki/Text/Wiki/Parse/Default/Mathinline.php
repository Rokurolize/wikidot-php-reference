<?php
require_once __DIR__ . '/../../Internal/OpaqueBodyInspector.php';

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
* Parses for text marked as inline math.
* 
* This class implements a Text_Wiki_Parse to find math invocation code, 
* i.e. [[$ equation $]]
*
* @category Text
* 
* @package Text_Wiki
* 
* @author Michal Frackowiak
* 
*/

class Text_Wiki_Parse_Mathinline extends Text_Wiki_Parse {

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

     public $regex = '/\[\[\$(.*?)\$\]\]/';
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
    	$content = trim($matches[1]);

        // Earlier rules have already replaced their own spans with
        // \xFF<token-id>\xFF placeholders by the time this late rule runs.
        // REFCORR6 C-SUSPECT3-1: live preserves the trimmed authored body
        // and expands each placeholder back to that token's original
        // source text, recursively, suppressing the whole formula to
        // "$$" for a Freelink, Raw, Newline or Image token at any depth.
        // Comments are elided by their own rule and leave no placeholder,
        // so they do not suppress. Suppression set and recursive
        // source-span expansion: REFCORR6 (Freelink/Raw/Newline/Image),
        // REFCORR8 (Date), REFCORR85/87 (Span, Size, Iframe, File, Embed,
        // Table and kin), REFCORR95 (Rawold); REFCORR134 (#236) footnotes
        // swallowed here do not prune already-emitted footnote footers.
        // The closed suppress set lives in
        // OpaqueBodyInspector::MATHINLINE_SUPPRESS_RULES.
        list($suppressed, $content) = Text_Wiki_Internal_OpaqueBodyInspector::expandOrSuppress(
            $this->wiki,
            $content,
            Text_Wiki_Internal_OpaqueBodyInspector::MATHINLINE_SUPPRESS_RULES,
            array(),
            0,
            64
        );
        if ($suppressed) {
            $content = '';
        }

        $options = array('content'=>$content);

        // REFCORR6: the whole [[$ ... $]] match is this token's source.
        return $this->wiki->addToken($this->rule, $options, false, $matches[0]);
    }
}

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
    * REFCORR6 C-SUSPECT3-1: the four rules the M1 battery proves make
    * live suppress the whole formula wherever they occur in the body,
    * including inside a described email's or URL's claimed source.
    */
    // REFCORR8 C-R5-P2-4: a Date token suppresses the whole formula on
    // live (`[[$x [[date 0]] y$]]` -> `<span class="math-inline">$$</span>`),
    // just like the REFCORR6 four. The check in expandSource is recursive,
    // so a Date at any depth suppresses; the four-rule set is otherwise
    // unchanged, as is the recursive source-span expansion itself.
    // REFCORR87 (#2162): saved live pages confirm Span, Size, Iframe, File,
    // Embed, and Table tokens inside [[$ ... $]] suppress the whole formula to
    // "$$" just like the existing suppressRules set.
    // REFCORR95 (#2520): Rawold (``...``) also suppresses inline math to "$$".
    // REFCORR134 (#236): Footnote tokens swallowed inside suppressed [[$ ... $]]
    // do NOT retroactively prune already-emitted Footnoteblock/Footnoteitem
    // footers (Footnote and Footnoteblock run earlier in Text_Wiki::$rules).
    public static $suppressRules = Text_Wiki_Internal_OpaqueBodyInspector::MATHINLINE_SUPPRESS_RULES;

    /**
    * REFCORR6: the one-level option-value replacement retained as a
    * fallback for a token whose addToken call did not carry a source
    * span. It is the pre-correction behavior and keeps every rule the
    * battery does not exercise byte-identical.
    */
    function optionReplacement($token)
    {
        return Text_Wiki_Internal_OpaqueBodyInspector::optionReplacement($token);
    }

    /**
    * REFCORR6: expand every placeholder in $bytes back to its token's
    * original authored source text, recursively. Returns
    * array($suppressed, $expandedBytes); a suppressed result means the
    * whole formula is to be rendered as "$$". $seen bounds recursion on
    * a cyclic placeholder chain, and $depth bounds accidental deep
    * nesting; unknown tokens stay as literal placeholder bytes.
    */
    function expandSource($bytes, $seen, $depth)
    {
        return Text_Wiki_Internal_OpaqueBodyInspector::expandOrSuppress(
            $this->wiki,
            $bytes,
            self::$suppressRules,
            $seen,
            $depth,
            64
        );
    }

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
        // so they do not suppress.
        list($suppressed, $content) = $this->expandSource($content, array(), 0);
        if ($suppressed) {
            $content = '';
        }

        $options = array('content'=>$content);

        // REFCORR6: the whole [[$ ... $]] match is this token's source.
        return $this->wiki->addToken($this->rule, $options, false, $matches[0]);
    }
}

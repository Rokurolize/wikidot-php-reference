<?php

/**
* 
* Parses for blocks of HTML code.
* 
* @category Text
* 
* @package Text_Wiki
* 
* @author Paul M. Jones <pmjones@php.net>
* 
* @license LGPL
* 
* @version $Id$
* 
*/

/**
* 
* Parses for blocks of HTML code.
* 
* This class implements a Text_Wiki_Parse to find source text marked as
* HTML to be redndred as-is.  The block start is marked by <html> on its
* own line, and the block end is marked by </html> on its own line.
*
* @category Text
* 
* @package Text_Wiki
* 
* @author Paul M. Jones <pmjones@php.net>
* 
*/

class Text_Wiki_Parse_Html extends Text_Wiki_Parse {

    /**
    * 
    * The regular expression used to parse the source text and find
    * matches conforming to this rule.  Used by the parse() method.
    * 
    * @access public
    * 
    * @var string
    * 
    * @see parse()
    * 
    */
    
    public $regex = '/^\[\[html(?:\s+[^\]\n]*)?\]\][ \t]*\n?(.*?)\n?[ \t]*\[\[\/html\]\](\s|$)/msi';

    /**
    * 
    * Generates a replacement for the matched text.  Token options are:
    * 
    * 'text' => The text of the HTML to be rendered as-is.
    * 
    * @access public
    *
    * @param array &$matches The array of matches from parse().
    *
    * @return A delimited token to be used as a placeholder in
    * the source text, plus any text following the HTML block.
    *
    */
    
    function process($matches)
    {
        $text = isset($matches[1]) ? $matches[1] : '';
        $trailer = isset($matches[2]) ? $matches[2] : '';
        $options = array('text' => $text);
        $opener = isset($matches[0]) ? $matches[0] : '';
        // REFCORR85: live's stored-html digest covers the exact authored body
        // span between the opener's `]]` and the final `[[/html]]`, boundary
        // newlines included (probe page
        // ftml-batch-verify-20261207-085913-a1a102d6 revision 0 vs the
        // REFCORR46/REFCORR51 captures). `$text` is the trimmed body used by
        // the grammar, so keep the raw span separately for the renderer's
        // digest.
        $rawBody = null;
        if (preg_match('/^\[\[html(?:\s+[^\]\n]*)?\]\]/i', $opener, $om)) {
            $openLen = strlen($om[0]);
            $closePos = strripos($opener, '[[/html]]');
            if ($closePos !== false && $closePos >= $openLen) {
                $rawBody = substr($opener, $openLen, $closePos - $openLen);
            }
        }
        if ($rawBody !== null) {
            $options['raw_text'] = $rawBody;
        }
        if (preg_match('/\[\[html\s+([^\]\n]*)\]\]/i', $opener, $am)) {
            $attr = $this->getAttrs(trim($am[1]));
            if (array_key_exists('class', $attr)) {
                $options['class'] = $attr['class'];
            }
            if (array_key_exists('style', $attr)) {
                $options['style'] = $attr['style'];
            }
        }
        return "\n" . $this->wiki->addToken($this->rule, $options) . $trailer;
    }
}

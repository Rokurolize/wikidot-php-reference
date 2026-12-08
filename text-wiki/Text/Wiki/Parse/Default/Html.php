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
    
    // REFCORR94 (#2462): live Wikidot accepts multiline attributes in [[html ...]].
    public $regex = '/^\[\[html(?:\s+[^\]]*)?\]\][ \t]*\n?(.*?)\n?[ \t]*\[\[\/html\]\](\s|$)/msi';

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
    
    /**
    * REFCORR95 (#2518): restore original authored source for earlier Raw/Rawold
    * placeholders inside [[html]] before hashing the stored iframe body.
    */
    private function restoreRawSources($bytes, $depth = 0)
    {
        if ($depth > 32 || strpos($bytes, $this->wiki->delim) === false) {
            return $bytes;
        }
        $d = preg_quote($this->wiki->delim, '/');
        return preg_replace_callback('/' . $d . '(\d+)' . $d . '/', function ($m) use ($depth) {
            $tid = (int)$m[1];
            // REFCORR96 (#2567): restrict restoration to Raw/Rawold tokens so
            // earlier Code token delimiters remain intact in the hashed payload.
            if (isset($this->wiki->tokenSource[$tid])
                && isset($this->wiki->tokens[$tid][0])
                && ($this->wiki->tokens[$tid][0] === 'Raw' || $this->wiki->tokens[$tid][0] === 'Rawold')) {
                return $this->restoreRawSources($this->wiki->tokenSource[$tid], $depth + 1);
            }
            return $m[0];
        }, $bytes);
    }

    function process($matches)
    {
        $text = isset($matches[1]) ? $matches[1] : '';
        $trailer = isset($matches[2]) ? $matches[2] : '';
        $options = array('text' => $text);
        $opener = isset($matches[0]) ? $matches[0] : '';
        // REFCORR85: live's stored-html digest covers the exact authored body
        // span between the opener's `]]` and the final `[[/html]]`.
        $rawBody = null;
        if (preg_match('/^\[\[html(?:\s+[^\]]*)?\]\]/is', $opener, $om)) {
            $openLen = strlen($om[0]);
            $closePos = strripos($opener, '[[/html]]');
            if ($closePos !== false && $closePos >= $openLen) {
                $rawBody = substr($opener, $openLen, $closePos - $openLen);
            }
        }
        if ($rawBody !== null) {
            $options['raw_text'] = $this->restoreRawSources($rawBody);
        }
        if (preg_match('/\[\[html\s+([^\]]*)\]\]/is', $opener, $am)) {
            $attr = $this->getAttrs(trim($am[1]));
            if (array_key_exists('class', $attr)) {
                $options['class'] = preg_replace('/\s+/', ' ', trim($attr['class']));
            }
            if (array_key_exists('style', $attr)) {
                $options['style'] = preg_replace('/\s+/', ' ', trim($attr['style']));
            }
        }
        return "\n" . $this->wiki->addToken($this->rule, $options) . $trailer;
    }
}

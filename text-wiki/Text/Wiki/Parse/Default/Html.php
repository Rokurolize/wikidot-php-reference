<?php
require_once __DIR__ . '/../../Internal/OpaqueBodyInspector.php';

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
    * REFCORR95 (#2518) / REFCORR96 (#2567): restore original authored source
    * for earlier Raw/Rawold placeholders inside [[html]] before hashing the
    * stored iframe body, leaving earlier Code token delimiters intact.
    */
    private function restoreRawSources($bytes, $depth = 0)
    {
        return Text_Wiki_Internal_OpaqueBodyInspector::restoreAllowedSources(
            $this->wiki,
            $bytes,
            Text_Wiki_Internal_OpaqueBodyInspector::HTML_RESTORE_RULES,
            32,
            $depth
        );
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

    /**
     * REFCORR343: live does not recognize [[html]] immediately after a
     * Code block whose single trailing newline separates the Code token
     * placeholder from the opener (`[[code]]...[[/code]]\n[[html]]...`
     * stays literal, including the newline, which later rules render as
     * `<br />`), while ordinary text on the preceding line and a blank
     * line after the Code block still recognize [[html]]. Scanning the
     * base regex's matches and vetoing only that exact Code-placeholder
     * + single-LF seam preserves every other match, token allocation,
     * and the retained newline for the later Newline/Paragraph rules.
     */
    function parse()
    {
        $src = $this->wiki->source;
        if (!$this->regex || !is_string($src) || stripos($src, '[[html') === false) {
            return;
        }
        if (!preg_match_all($this->regex, $src, $found, PREG_OFFSET_CAPTURE)) {
            return;
        }
        $out = '';
        $last = 0;
        $count = count($found[0]);
        $ngroups = count($found);
        for ($i = 0; $i < $count; $i++) {
            $full = $found[0][$i][0];
            $start = $found[0][$i][1];
            if ($start < 0 || $this->precededByCodeTokenNewline($src, $start)) {
                continue;
            }
            $matches = array();
            for ($g = 0; $g < $ngroups; $g++) {
                $matches[$g] = $found[$g][$i][0];
            }
            $out .= substr($src, $last, $start - $last);
            $out .= $this->process($matches);
            $last = $start + strlen($full);
        }
        $this->wiki->source = $out . substr($src, $last);
    }

    private function precededByCodeTokenNewline($src, $start)
    {
        if ($start < 4 || $src[$start - 1] !== "\n") {
            return false;
        }
        $delim = $this->wiki->delim;
        if (!is_string($delim) || strlen($delim) !== 1) {
            return false;
        }
        $close = $start - 2;
        if ($src[$close] !== $delim) {
            return false;
        }
        $p = $close - 1;
        while ($p >= 0 && $src[$p] >= '0' && $src[$p] <= '9') {
            $p--;
        }
        if ($p === $close - 1 || $p < 0 || $src[$p] !== $delim) {
            return false;
        }
        $id = (int) substr($src, $p + 1, $close - 1 - $p);
        return isset($this->wiki->tokens[$id])
            && $this->wiki->tokens[$id][0] === 'Code';
    }
}

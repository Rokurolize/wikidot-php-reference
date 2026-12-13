<?php

// vim: set expandtab tabstop=4 shiftwidth=4 softtabstop=4:
/**
 * Defaultoved anchor rule parser for Text_Wiki.
 *
 * PHP versions 4 and 5
 *
 * @category   Text
 * @package    Text_Wiki
 * @author     Paul M. Jones <pmjones@php.net>
 * @license    http://www.gnu.org/copyleft/lesser.html  LGPL License 2.1
 * @version    $Id$
 * @link       http://pear.php.net/package/Text_Wiki
 */

/**
 * Parses for anchor targets ([[# name]]) and anchor elements ([[a ...]]...[[/a]], [[a_ ...]]...[[/a]]).
 *
 * @category   Text
 * @package    Text_Wiki
 * @author     Paul M. Jones <pmjones@php.net>
 * @license    http://www.gnu.org/copyleft/lesser.html  LGPL License 2.1
 * @version    Release: @package_version@
 * @link       http://pear.php.net/package/Text_Wiki
 */
class Text_Wiki_Parse_Anchor extends Text_Wiki_Parse {
    
    /**
    *
    * The regular expression used to parse the source text for named anchors.
    *
    * @access public
    *
    * @var string
    *
    * @see parse()
    *
    */
    public $regex = '/(\[\[# )([-_A-Za-z0-9.%]+?)(\]\])/i';
    
    /**
    *
    * Parses both named anchors ([[# name]]) and block/inline anchor pairs
    * ([[a ...]]...[[/a]] and [[a_ ...]]...[[/a]]).
    *
    * @access public
    *
    */
    function parse()
    {
        // 1. Named anchors [[# name]] and invalid-name [[# ...]] fallback
        $this->parseNamedAnchors();

    }

    /**
    *
    * Generates a replacement for the matched named anchor text.
    *
    * @access public
    *
    * @param array $matches The array of matches from parse().
    *
    * @return string A delimited token to be used as a placeholder in
    * the source text.
    *
    */
    function process($matches)
    {
        $name = $matches[2];
        return $this->wiki->addToken($this->rule, array('name' => $name));
    }

    /**
    *
    * Scans for [[# ...]] named anchors on a single line.
    * Valid names (^[-_A-Za-z0-9.%]+$) emit a named Anchor token (<a name="..."></a>).
    * Invalid names are left literal so downstream rules (Anchor [[a]], Div, Span,
    * Size, Deflist, and Url's [# ...] -> javascript:; handling) run in pass order.
    *
    */
    function parseNamedAnchors()
    {
        $source = $this->wiki->source;
        if (strpos($source, '[[#') === false) {
            return;
        }

        $pattern = '/\[\[#[ \t]([^\n\]]*)\]\](\])?/';
        if (!preg_match_all($pattern, $source, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            return;
        }

        $out = '';
        $cursor = 0;

        foreach ($matches as $m) {
            $fullStart = $m[0][1];
            $fullLen = strlen($m[0][0]);
            $name = $m[1][0];
            $residualCloser = isset($m[2][0]) && $m[2][0] === ']';

            $out .= substr($source, $cursor, $fullStart - $cursor);

            // C-SUSPECT-XRULE-6: an earlier rule's placeholder in the name
            // leaves the whole bracket form literal on live, with the inner
            // token resolving in place.
            if (strpos($name, $this->wiki->delim) !== false) {
                $out .= $m[0][0];
                $cursor = $fullStart + $fullLen;
                continue;
            }

            if (trim($name) === '') {
                $out .= $m[0][0];
                $cursor = $fullStart + $fullLen;
                continue;
            }

            if (preg_match('/^[-_A-Za-z0-9.%]+$/', $name)) {
                $tok = $this->process(array($m[0][0], '[[# ', $name, ']]'));
                $out .= $tok . ($residualCloser ? ']' : '');
                $cursor = $fullStart + $fullLen;
                continue;
            }

            // REFCORR281 (#792): leave invalid-name [[# ...]] literal at pass 32
            // so downstream rules (Span at pass 41, Url at pass 63, Deflist, etc.)
            // see the raw bracket text in live Wikidot's natural pass order.
            $out .= $m[0][0];
            $cursor = $fullStart + $fullLen;
        }

        if ($cursor < strlen($source)) {
            $out .= substr($source, $cursor);
        }

        $this->wiki->source = $out;
    }
}

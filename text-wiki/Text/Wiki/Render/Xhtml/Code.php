<?php
require_once(WIKIDOT_ROOT."/lib/Text_Highlighter/Text/Highlighter.php");
ini_set('include_path',ini_get('include_path').':'.WIKIDOT_ROOT.'/lib/Text_Highlighter/');

/**
 * Code rule end renderer for Xhtml
 *
 * PHP versions 4 and 5
 *
 * @category   Text
 * @package    Text_Wiki
 * @author     Paul M. Jones <pmjones@php.net>
 * @author Michal Frackowiak
 * @license    http://www.gnu.org/copyleft/lesser.html  LGPL License 2.1
 * @version    $Id$
 * @link       http://pear.php.net/package/Text_Wiki
 */

/**
 * This class renders code blocks in XHTML.
 *
 * @category   Text
 * @package    Text_Wiki
 * @author     Paul M. Jones <pmjones@php.net>
 * @author Michal Frackowiak
 * @license    http://www.gnu.org/copyleft/lesser.html  LGPL License 2.1
 * @version    Release: @package_version@
 * @link       http://pear.php.net/package/Text_Wiki
 */
class Text_Wiki_Render_Xhtml_Code extends Text_Wiki_Render {

    public $conf = array(
        'css'      => null, // class for <pre>
        'css_code' => null // class for generic <code>
    );

    /**
    *
    * Renders a token into text matching the requested format.
    *
    * @access public
    *
    * @param array $options The "options" portion of the token (second
    * element).
    *
    * @return string The text rendered from the token options.
    *
    */

    function token($options)
    {
        $text = $options['text'];
        $attr = $options['attr'];
        $type = strtolower($attr['type']);

        $css      = $this->formatConf(' class="%s"', 'css');
        $css_code = $this->formatConf(' class="%s"', 'css_code');

        // Drop the blank lines in front and the whitespace at the end, but keep the indentation of the first line.
        $text = rtrim(preg_replace('/^\s*\n/', '', $text));

        $languages = array('php', 'cpp', 'css', 'html', 'xhtml', 'diff', 'dtd',
            'java', 'javascript', 'sql', 'perl', 'python', 'ruby', 'xml');
        if (in_array($type, $languages, true)) {
            $text = (new Text_Highlighter())->factory($type === 'xhtml' ? 'html' : $type)->highlight($text);
        } else {
            $text = str_replace("\t", "    ", $text);
            $text = htmlspecialchars($text, ENT_COMPAT);
            $text = "<pre$css><code$css_code>$text</code></pre>";
        }

        return "\n<div class=\"code\">$text</div>\n\n";
    }
}

<?php
/**
 * @category   Text
 * @package    Text_Wiki
 * @author     Michal Frackowiak
 * @license    http://www.gnu.org/copyleft/lesser.html  LGPL License 2.1
 * @version    $Id$
 * @link       http://pear.php.net/package/Text_Wiki
 */

/**
 * Iframe element.
 *
 * @category   Text
 * @package    Text_Wiki
 * @author     Michal Frackowiak
 * @license    http://www.gnu.org/copyleft/lesser.html  LGPL License 2.1
 * @version    Release: @package_version@
 * @link       http://pear.php.net/package/Text_Wiki
 */
class Text_Wiki_Render_Xhtml_Iframe extends Text_Wiki_Render {

    function token($options){
       
        $parts = array();
        foreach($options as $k => $o){
            $value = ($k === 'src') ? $this->percentEncodeNonAscii((string)$o) : (string)$o;
            // ENT_COMPAT restores the pre-8.1 default so a single quote stays literal, as live emits it.
            $escaped = htmlspecialchars($value, ENT_COMPAT | ENT_HTML401, 'UTF-8');
            if ($k !== 'src') {
                // REFCORR87 (#2195): live's purifyHtml/tidy XHTML serialization
                // spells U+00A0 in whitelisted iframe attributes as &nbsp;.
                $escaped = str_replace("\xC2\xA0", '&nbsp;', $escaped);
            }
            $parts[] = $k.'="'.$escaped.'"';
        }
        return '<iframe '.implode(' ', $parts).'></iframe>';
    }

    function percentEncodeNonAscii($value){
        return preg_replace_callback('/[\x80-\xFF]/', function($m){
            return sprintf('%%%02X', ord($m[0]));
        }, $value);
    }
}

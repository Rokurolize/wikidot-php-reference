<?php
require_once __DIR__ . '/../../Internal/ActiveContent.php';

// vim: set expandtab tabstop=4 shiftwidth=4 softtabstop=4:
/**
 * Html rule end renderer for Xhtml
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
 * This class renders preformated html in XHTML.
 *
 * @category   Text
 * @package    Text_Wiki
 * @author     Paul M. Jones <pmjones@php.net>
 * @license    http://www.gnu.org/copyleft/lesser.html  LGPL License 2.1
 * @version    Release: @package_version@
 * @link       http://pear.php.net/package/Text_Wiki
 */
class Text_Wiki_Render_Xhtml_Html extends Text_Wiki_Render {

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

    public $conf = array(
        // REFCORR85: live stores the block body in its snippet service and
        // embeds `/<page-fullname>/html/<sha1(body)>-<token>`.
        'src' => null,
        'class' => 'html-block-iframe'
    );

    private function storedHtmlSrc($body)
    {
        $digest = sha1($body);
        $token = (string) hexdec(substr(hash('sha256', $body), 0, 15));
        $segment = $this->resolvePageSegment();
        return '/' . ($segment !== '' ? $segment . '/' : '') . 'html/' . $digest . '-' . $token;
    }

    // Attributes are quoted, without a value, or a plain number.
    const SINGLE_IFRAME = ';^<iframe(?:\s+[a-z0-9]+(?:=(?:"[^"<>]*"|\'[^\'<>]*\'|[0-9]+))?)+>\s*</iframe>$;Di';

    function token($options)
    {
        // REFCORR418: a body that is one <iframe> is printed as it is. There is
        // no page to store for it. One that can run a script is stored after
        // all (REFCORR426).
        $body = trim($options['text'], " \n\r\t\v\0");
        if (preg_match(self::SINGLE_IFRAME, $body)
            && !Text_Wiki_Internal_ActiveContent::hasEventHandler($body)
            && !Text_Wiki_Internal_ActiveContent::hasScriptSource($body)
        ) {
            return $body;
        }
        // REFCORR19 F2: live (and FTML) render [[html]] as an iframe with the
        // html-block-iframe class, not as literal source text.
        $src = $this->getConf('src');
        if ($src === null || $src === '') {
            $body = isset($options['raw_text'])
                ? $options['raw_text']
                : (isset($options['text']) ? $options['text'] : '');
            $src = $this->storedHtmlSrc($body);
        }
        $class = $this->getConf('class');
        if (!empty($options['class'])) {
            $class = trim($options['class'] . ' ' . $class);
        }
        $parts = array(
            'src="' . htmlspecialchars($src, ENT_COMPAT, 'UTF-8') . '"',
            'allowtransparency="true"',
            'frameborder="0"'
        );
        // REFCORR95 (#2497, #2518): when class is authored, live emits
        // class="... html-block-iframe" before style; when only style is
        // authored, live emits style before default class="html-block-iframe".
        if (!empty($options['class'])) {
            $parts[] = 'class="' . htmlspecialchars($class, ENT_COMPAT, 'UTF-8') . '"';
            if (!empty($options['style'])) {
                $parts[] = 'style="' . htmlspecialchars($options['style'], ENT_COMPAT, 'UTF-8') . '"';
            }
        } else {
            if (!empty($options['style'])) {
                $parts[] = 'style="' . htmlspecialchars($options['style'], ENT_COMPAT, 'UTF-8') . '"';
            }
            $parts[] = 'class="' . htmlspecialchars($class, ENT_COMPAT, 'UTF-8') . '"';
        }
        return '<iframe ' . implode(' ', $parts) . '></iframe>';
    }
}

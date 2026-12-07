<?php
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
        // embeds the page-scoped stored-html URL
        // `/<page-fullname>/html/<sha1(body)>-<token>`. Leaving `src` null
        // makes token() build that shape; a production/harness override may
        // still set a literal URL here. Probe page
        // ftml-batch-verify-20261207-085913-a1a102d6 revision 0
        // (1967-wikidot-code-html-reemit) shows
        // `/ftml-batch-verify-.../html/99942e96c7967d45f878e4a00f0b1a5f8598e85a-12738483311215016431`.
        'src' => null,
        'class' => 'html-block-iframe'
    );

    // The current page's unix-name segment, the same lookup Image/File use:
    // production fills vars['pageName']; the offline harness supplies a page
    // object through vars['page'].
    private function pageSegment()
    {
        if (isset($this->wiki->vars['pageName']) && $this->wiki->vars['pageName'] !== '') {
            return $this->wiki->vars['pageName'];
        }
        $page = isset($this->wiki->vars['page']) ? $this->wiki->vars['page'] : null;
        if (is_object($page)) {
            foreach (array('getName', 'getUnixName', 'getPageName') as $method) {
                if (method_exists($page, $method)) {
                    $name = $page->$method();
                    if ($name !== null && $name !== '') {
                        return $name;
                    }
                }
            }
            if (method_exists($page, 'getTitleOrUnixName')) {
                $name = $page->getTitleOrUnixName();
                if ($name !== null && $name !== '') {
                    return $name;
                }
            }
            if (isset($page->name) && $page->name !== '') {
                return $page->name;
            }
        }
        return '';
    }

    // REFCORR85: the live digest is SHA-1 over the exact authored body bytes
    // between the opener and `[[/html]]`, boundary newlines included. The live
    // token is a per-store random 64-bit id (the same body stored twice gets
    // two different tokens), so the offline reference uses a deterministic
    // stand-in: the first 15 hex digits of SHA-256(body) as a decimal integer.
    // That is always a 1-to-19-digit unsigned token, matching the live token's
    // digit-only, zero-free-leading shape without inventing per-page state.
    // The offline caveat is that identical bodies on one page reuse a token
    // where live would mint a fresh one.
    private function storedHtmlSrc($body)
    {
        $digest = sha1($body);
        $token = (string) hexdec(substr(hash('sha256', $body), 0, 15));
        $segment = $this->pageSegment();
        return '/' . ($segment !== '' ? $segment . '/' : '') . 'html/' . $digest . '-' . $token;
    }

    function token($options)
    {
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
        if (!empty($options['style'])) {
            $parts[] = 'style="' . htmlspecialchars($options['style'], ENT_COMPAT, 'UTF-8') . '"';
        }
        $parts[] = 'class="' . htmlspecialchars($class, ENT_COMPAT, 'UTF-8') . '"';
        return '<iframe ' . implode(' ', $parts) . '></iframe>';
    }
}

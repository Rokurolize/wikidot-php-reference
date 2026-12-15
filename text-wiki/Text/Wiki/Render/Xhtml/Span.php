<?php
require_once __DIR__ . '/../../Internal/WikidotAttrNormalizer.php';
/**
 *
 * @category   Text
 * @package    Text_Wiki
 * @author     Michal Frackowiak
 * @license    http://www.gnu.org/copyleft/lesser.html  LGPL License 2.1
 * @version    $Id$
 * @link       http://pear.php.net/package/Text_Wiki
 */

/**
 * Text span.
 *
 * Live Wikidot emits a bare <span> when the attribute set is empty. The
 * original Wikidot template prefixed every attribute with a space on top of the space
 * already present after "<span", producing "<span  ...>", and it rendered
 * even an empty attribute set; live probes muse-probe-r2contain-span-p01
 * through p34 settle the corrected form. Attribute values are escaped as
 * live escapes them (p32 and p34).
 *
 * @category   Text
 * @package    Text_Wiki
 * @author     Michal Frackowiak
 * @license    http://www.gnu.org/copyleft/lesser.html  LGPL License 2.1
 * @version    Release: @package_version@
 * @link       http://pear.php.net/package/Text_Wiki
 */
class Text_Wiki_Render_Xhtml_Span extends Text_Wiki_Render {

    public $conf = array();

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

    function token($options) {
        if (isset($options['ws_pair'])) {
            return $options['ws_pair'] === 'start' ? '<span>' : '</span>';
        }
        if ($options['type'] == 'start') {
            $argstr = Text_Wiki_Internal_WikidotAttrNormalizer::renderAttrs($options['args']);
            return '<span' . $argstr . '>';
        }

        if ($options['type'] == 'end') {
            return "</span>";
        }

    }
}

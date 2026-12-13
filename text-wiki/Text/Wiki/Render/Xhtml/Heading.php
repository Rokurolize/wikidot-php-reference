<?php
// vim: set expandtab tabstop=4 shiftwidth=4 softtabstop=4:
/**
 * Heading rule end renderer for Xhtml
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
 * This class renders headings in XHTML.
 *
 * @category   Text
 * @package    Text_Wiki
 * @author     Paul M. Jones <pmjones@php.net>
 * @license    http://www.gnu.org/copyleft/lesser.html  LGPL License 2.1
 * @version    Release: @package_version@
 * @link       http://pear.php.net/package/Text_Wiki
 */
class Text_Wiki_Render_Xhtml_Heading extends Text_Wiki_Render {

    public $conf = array(
        'css_h1' => null,
        'css_h2' => null,
        'css_h3' => null,
        'css_h4' => null,
        'css_h5' => null,
        'css_h6' => null,
        'use_id' => true,
    );

    function token($options)
    {
        // get nice variable names (id, type, level)
        extract($options);

        switch($type) {
        case 'start':
            $useId = $this->getConf('use_id');
            $css = $this->formatConf(' class="%s"', "css_h$level");
            // Live emits the space before the id only when an id is present.
            // An anchored heading keeps <hN id="tocN">; the no-toc form below
            // emits a bare <hN> with no stray space.
            $idAttr = ($useId && isset($id) && $id !== '') ? ' id="'.$id.'"' : '';
            $spanOpen = !empty($empty) ? '' : '<span>';
            return "
<h".$level.$idAttr.$css.'>'.$spanOpen;

        case 'start-notoc':
            $css = $this->formatConf(' class="%s"', "css_h$level");
            return "
<h".$level.$css.'><span>';

        case 'end':
            $spanClose = !empty($empty) ? '' : '</span>';
            return $spanClose.'</h'.$level.">
";
        }
    }
}

<?php
require_once __DIR__ . '/../../Internal/WikidotXhtml.php';
// vim: set expandtab tabstop=4 shiftwidth=4 softtabstop=4:
/**
 * Horiz rule end renderer for Xhtml
 *
 * PHP versions 4 and 5
 *
 * @category   Text
 * @package    Text_Wiki
 * @author     Michal Frackowiak
 * @license    http://www.gnu.org/copyleft/lesser.html  LGPL License 2.1
 * @version    $Id$
 * @link       http://pear.php.net/package/Text_Wiki
 */

/**
 * This class renders a user info.
 *
 * @category   Text
 * @package    Text_Wiki
 * @author     Michal Frackowiak
 * @license    http://www.gnu.org/copyleft/lesser.html  LGPL License 2.1
 * @version    Release: @package_version@
 * @link       http://pear.php.net/package/Text_Wiki
 */
class Text_Wiki_Render_Xhtml_User extends Text_Wiki_Render {
    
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
        $userName = $options['userName'];
        $unixName = WDStringUtils::toUnixName($userName);
        // REFCORR94 (#2452): live Wikidot special-cases `anonymous` for both
        // [[user ...]] and [[*user ...]], rendering plain text `Anonymous`.
        if ($unixName === 'anonymous') {
            return 'Anonymous';
        }
        $c = new Criteria();
        $c->add("unix_name", $unixName);
        $user = DB_OzoneUserPeer::instance()->selectOne($c);
        
        if ($user == null) {
            return '<span class="error-inline">' . sprintf(_('<em>%s</em> does not match any existing user name'), wikidotXhtmlEscape($userName)) . '</span>';
        } else {
            $o = array();
            if (!empty($options['image'])) {
                $o['image'] = true;
            }
            return WDRenderUtils::renderUser($user, $o);
        }
    
    }
}

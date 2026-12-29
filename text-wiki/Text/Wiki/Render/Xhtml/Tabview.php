<?php
require_once __DIR__ . '/../../Internal/WikidotXhtml.php';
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
 * Tabs.
 *
 * @category   Text
 * @package    Text_Wiki
 * @author     Michal Frackowiak
 * @license    http://www.gnu.org/copyleft/lesser.html  LGPL License 2.1
 * @version    Release: @package_version@
 * @link       http://pear.php.net/package/Text_Wiki
 */
class Text_Wiki_Render_Xhtml_Tabview extends Text_Wiki_Render {
    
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
        
        if ($options['type'] == 'start') {
            $out = '<script type="text/javascript" src="/common--javascript/yahooui/tabview-min.js"></script>';
            $out .= '<div id="wiki-tabview-' . $options['tabviewId'] . '" class="yui-navset"><ul class="yui-nav">';
            foreach ($options['tabs'] as $tabId => $title) {
                $out .= '<li' . ($tabId == 0 ? ' class="selected"' : '') . '><a href="javascript:;"><em>' . wikidotXhtmlEscape($title) . '</em></a></li>';
            }
            return $out . '</ul><div class="yui-content">';
        }

        if ($options['type'] == 'tabStart') {
            // The number of the tabview is always 0 here.
            return '<div id="wiki-tab-0-' . $options['tabId'] . '"' . ($options['tabId'] != 0 ? ' style="display:none"' : '') . '>';
        }

        if ($options['type'] == 'tabEnd') {
            return '</div>';
        }

        $id = $options['tabviewId'];
        return <<<EOT
</div></div><script type="text/javascript">
OZONE.dom.onDomReady(function(){
	var tabView$id = new YAHOO.widget.TabView('wiki-tabview-$id');
		}, "dummy-ondomready-block");
	
</script>
EOT;
    }
}

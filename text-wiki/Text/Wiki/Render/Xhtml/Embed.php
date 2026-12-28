<?php
require_once __DIR__ . '/../../Internal/ActiveContent.php';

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
 * Renders embedded code.
 *
 * @category   Text
 * @package    Text_Wiki
 * @author     Michal Frackowiak
 * @license    http://www.gnu.org/copyleft/lesser.html  LGPL License 2.1
 * @version    Release: @package_version@
 * @link       http://pear.php.net/package/Text_Wiki
 */
class Text_Wiki_Render_Xhtml_Embed extends Text_Wiki_Render {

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
    
    public $_patterns = array();

    public function __construct($obj) {
        parent::__construct($obj);
        
        $patternDir = WIKIDOT_ROOT . '/conf/wikiparser/embed';
        $files = glob($patternDir . '/*.php');
        foreach ($files as $f) {
            require $f;
            $this->_patterns = array_merge($this->_patterns, $patterns);
        }
    
    }

    function token($options) {
        
        $content = trim($options['content']);
        
        foreach ($this->_patterns as $pattern) {
            if (preg_match($pattern, $content)) {
                $content = preg_replace('/language="JavaScript[^"]*"/i', '', $content);
                // C-SUSPECT-CODEEMBED-2: the event check precedes the src
                // check, so content with both fires the error block.
                if (Text_Wiki_Internal_ActiveContent::hasEventHandler($content)) {
                    break;
                }
                if (Text_Wiki_Internal_ActiveContent::hasScriptSource($content)) {
                    // REFCORR107 (S02): rejected javascript:/vbscript: embed leaves an
                    // empty <p></p> in Stage 1; live's purifyHtml strips it to "".
                    return '';
                }
                // REFCORR88 (#2216): generic <iframe> embeds are normalized by
                // live's purifyHtml/libtidy pass rather than pre-trimming
                // quoted attribute edge whitespace.
                // REFCORR393: live starts an accepted embed on a new line. Tidy
                // drops it at the start of a block and keeps it as one space
                // after inline content, as between the two <iframe>s of a
                // scored [[div_]].
                return "\n" . $content;
            }
        }
        
        //no match...
        return '<div class="error-block">Sorry, no match for the embedded content.</div>';
    
    }
}

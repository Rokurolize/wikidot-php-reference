<?php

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

    /**
     * Indicates this render rule explicitly sets $this->wiki->requiresPurify
     * when emitting content that needs Stage 2 Tidy purification.
     */
    public const SIGNALS_REQUIRES_PURIFY = true;
    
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
    
    public $patterns = array();
    public $_patterns = array();

    public function __construct($obj) {
        parent::__construct($obj);
        
        $patternDir = WIKIDOT_ROOT . '/conf/wikiparser/embed';
        $files = glob($patternDir . '/*.php');
        foreach ($files as $f) {
            require $f;
            $this->_patterns = array_merge($this->patterns, $patterns);
        }
    
    }

    function token($options) {
        
        $content = trim($options['content']);
        
        foreach ($this->_patterns as $pattern) {
            if (preg_match($pattern, $content)) {
                $content = preg_replace('/language="JavaScript[^"]*"/i', '', $content);
                // C-SUSPECT-CODEEMBED-6: an event handler is rejected even
                // when glued to the preceding attribute with no whitespace.
                // C-SUSPECT-CODEEMBED-2: the event check precedes the src
                // check, so content with both fires the error block.
                $eventpattern = 'on[a-z]+';
                // REFCORR13 D01: the event name must start at a word
                // boundary. Live accepts longdesc, content and
                // 1onclick (their `on` is glued to a preceding word
                // byte) while still rejecting an `onclick` glued to a
                // closing quote. PHP `\b` at the leading `o` is exactly
                // the negative lookbehind (?<![A-Za-z0-9_]).
                $eventpattern = ';<[^>]*?(?<![A-Za-z0-9])' . $eventpattern . '\s*=[^>]+>;si';
                if (preg_match($eventpattern, $content)) {
                    break;
                }
                // C-SUSPECT-CODEEMBED-3/4: src accepts either quote style,
                // and a word boundary that excludes '-' keeps data-src out;
                // a real script-scheme src still renders empty (se02/se06).
                if (preg_match("/(?<![a-zA-Z0-9_-])src\s*=\s*([\"'])([^\"']*)\\1/i", $content, $sm)) {
                    // REFCORR93 (#2401): live Wikidot decodes HTML character references
                    // in iframe src before checking javascript:/vbscript: schemes.
                    $decodedSrc = html_entity_decode($sm[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    $srcScheme = strtolower(trim($decodedSrc));
                    if (strpos($srcScheme, 'javascript:') === 0 || strpos($srcScheme, 'vbscript:') === 0) {
                        // REFCORR107 (S02): rejected javascript:/vbscript: embed leaves an
                        // empty <p></p> in Stage 1; live's purifyHtml strips it to "".
                        $this->wiki->requiresPurify = true;
                        return '';
                    }
                }
                // REFCORR28 R28-EMBED-1: live does not suppress a generic
                // iframe merely because a non-src attribute contains a
                // javascript:, vbscript: or data: spelling. Five fresh
                // probes (foo/action/data/name/href on
                // muse-probe-refprobe-r28x-embed-non-src-schemes) all pass
                // verbatim; the real src check above remains the only
                // scheme-specific suppression arm.
                // REFCORR88 (#2216): generic <iframe> embeds are normalized by
                // live's purifyHtml/libtidy pass (Wiki.php $requiresPurify)
                // rather than pre-trimming quoted attribute edge whitespace.
                if (stripos($content, '<iframe') === 0) {
                    $this->wiki->requiresPurify = true;
                }
                return $content;
            }
        }
        
        //no match...
        return '<div class="error-block">Sorry, no match for the embedded content.</div>';
    
    }
}

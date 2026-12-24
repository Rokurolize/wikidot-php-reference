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
 * Module.
 *
 * @category   Text
 * @package    Text_Wiki
 * @author     Michal Frackowiak
 * @license    http://www.gnu.org/copyleft/lesser.html  LGPL License 2.1
 * @version    Release: @package_version@
 * @link       http://pear.php.net/package/Text_Wiki
 */
class Text_Wiki_Render_Xhtml_Module extends Text_Wiki_Render {
    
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
        $moduleName = $options['moduleName'];
        // REFCORR19 F3: these modules' bodies are caller-runtime output on
        // live Wikidot (user lists, mail forms, comment threads, theme
        // previews). The offline census driver emits no body for them; the
        // reference therefore emits nothing instead of a "No such module"
        // error block. Email dispatch is a no-op by programme ruling.
        $callerRuntime = array(
            'listusers', 'mailform', 'comments', 'themepreviewer',
            'whoinvited', 'recentthreads', 'recentposts', 'managesite',
            'forumcategory', 'forumnewthread', 'forumstart', 'forumthread',
            'frontforum', 'membershipapply', 'sitechanges', 'userinfo',
            'listdrafts', 'watchers', 'miniactivethreads', 'minirecentposts',
            'minirecentthreads',
            'pages', 'pagesbytag', 'ratedpages',
            'previouspage', 'nextpage', 'searchusers',
            'searchall', 'sendinvitations', 'adsenseunit',
            'membershipbypassword', 'clone', 'forumminirecentthreads',
            'forumminirecentposts', 'forumminiactivethreads',
        );
        if (in_array(strtolower($moduleName), $callerRuntime, true)) {
            return '';
        }
        $siteName = $GLOBALS['site']->getUnixName();
        // check if the site is allowed to use this module
        $mm = ModuleManager::instance();
        if ($mm->canWikiUseModule($siteName, $moduleName) == false) {
            // R2 MODULE CORRECTION (2026-11-20): original Wikidot's "does not exist
            // or can not be used within this site" wording is a legacy Wikidot
            // artifact. Live Wikidot (saved anonymous page view, probes
            // muse-probe-r2mod-module-mod-unknown, -mod-attr-on-unknown,
            // -mod-name-leading-digit, -mod-name-leading-underscore and
            // -mod-name-slash) renders the "No such module" error block with
            // a doc:modules link and no rel attribute, byte-for-byte as
            // below; ftml's wikidot_unknown_module_error matches it.
            $message = sprintf(_('[[module <em>%s</em>]] No such module, please <a href="https://www.wikidot.com/doc:modules" target="_blank">check available modules</a> and fix this page.'), $moduleName);
            return $this->renderError($message);
        }
        
        $attr = $options['attr'];
        if ($options['module_body']) {
            $attr .= ' module_body="' . urlencode($options['module_body']) . '"';
        }
        $templateName = $mm->resolveWikiModuleName($moduleName);
        $d = "\xC3\xBE";
        $out = $d . "module \"" . $templateName . "\"";
        if ($attr !== null && $attr !== '') {
            $out .= " " . urlencode($attr) . " ";
        }
        $out .= $d;
        
        return $out;
    }
}

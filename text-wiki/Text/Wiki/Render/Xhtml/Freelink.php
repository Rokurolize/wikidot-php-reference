<?php
// vim: set expandtab tabstop=4 shiftwidth=4 softtabstop=4:
/**
  * Freelink rule end renderer for Xhtml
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
 * This class renders free links in XHTML.
 *
 * Two live-settled differences from the historical Wikilink renderer are
 * handled here (see conformance-refphp/link/freelink/SECTION.md): the
 * Wikilink new-page branch omitted the anchor from the href, whereas live and
 * ftml keep it, and a bare external URL target renders as an external href
 * rather than a local page slug.
 *
 * @category   Text
 * @package    Text_Wiki
 * @author     Paul M. Jones <pmjones@php.net>
 * @license    http://www.gnu.org/copyleft/lesser.html  LGPL License 2.1
 * @version    Release: @package_version@
 * @link       http://pear.php.net/package/Text_Wiki
 */
class Text_Wiki_Render_Xhtml_Freelink extends Text_Wiki_Render {

    public $conf = array(
        'pages' => array(), // set to null or false to turn off page checks
        'view_url' => 'http://example.com/index.php?page=%s',
        'new_url'  => 'http://example.com/new.php?page=%s',
        'new_text' => '?',
        'new_text_pos' => 'after', // 'before', 'after', or null/false
        'css' => null,
        'css_new' => null,
        'exists_callback' => null // call_user_func() callback
    );

    function token($options)
    {
        $page = $options['page'];
        $text = $options['text'];
        $textFromTitle = $options['textFromTitle'];

        // An address elsewhere, or one that starts with "/".
        if (isset($options['url'])) {
            $text = htmlspecialchars(trim($textFromTitle ? $page : $text), ENT_COMPAT, 'UTF-8');
            $target = isset($options['target']) ? ' target="_blank"' : '';
            // Live escapes what follows the "#" twice.
            $href = htmlspecialchars($options['url'] . htmlspecialchars($options['anchor'] . $options['extra'], ENT_COMPAT, 'UTF-8'), ENT_COMPAT, 'UTF-8');
            return '<a' . $target . ' href="' . $href . '">' . $text . '</a>';
        }

        // Existence check, identical to the parent Wikilink renderer.
        $callback = isset($this->conf['exists_callback']) ? $this->conf['exists_callback'] : null;
        if ($callback) {
            $exists = call_user_func($callback, $page);
        } else {
            $list = $this->getConf('pages');
            $exists = is_array($list) ? in_array($page, $list) : true;
        }

        if ($exists && $textFromTitle) {
            // Serving-layer lookup still owned by original Wikidot; a harness stub
            // need is reported to root rather than edited by this rule owner.
            $pageObj = DB_PagePeer::instance()->selectByPrimaryKey($exists);
            $text = $pageObj->getTitleOrUnixName();
        } elseif (! $exists && $textFromTitle) {
            $text = $page;
        }

        $page = htmlspecialchars($page, ENT_COMPAT, 'UTF-8');
        $suffix = htmlspecialchars($options['anchor'] . $options['extra'], ENT_COMPAT, 'UTF-8');
        $text = htmlspecialchars(trim($text), ENT_COMPAT, 'UTF-8');

        if ($exists) {
            $wiki = $this->wiki;
            if (empty($wiki->vars['internalLinksExist'])) {
                $wiki->vars['internalLinksExist'] = array();
            }
            $wiki->vars['internalLinksExist'][$exists] = $exists;

            $href = $this->getConf('view_url');
            if (strpos($href, '%s') === false) {
                $href = $href . $page . $suffix;
            } else {
                $href = sprintf($href, $page . $suffix);
            }
            $css = $this->formatConf(' class="%s"', 'css');
            return "<a$css href=\"$href\">$text</a>";
        }

        $wiki = $this->wiki;
        if (empty($wiki->vars['internalLinksNotExist'])) {
            $wiki->vars['internalLinksNotExist'] = array();
        }
        $wiki->vars['internalLinksNotExist'][$page] = $page;

        $href = $this->getConf('new_url', null);
        if (! $href || trim($href) == '') {
            return $text;
        }
        if (strpos($href, '%s') === false) {
            $href = $href . $page . $suffix;
        } else {
            $href = sprintf($href, $page . $suffix);
        }
        $css = $this->formatConf(' class="%s"', 'css_new');
        $new = $this->getConf('new_text');
        $pos = $this->getConf('new_text_pos');
        if (! $pos || ! $new) {
            return "<a$css href=\"$href\">$text</a>";
        } elseif ($pos == 'before') {
            return "<a$css href=\"$href\">$new</a>$text";
        }
        return "$text<a$css href=\"$href\">$new</a>";
    }
}

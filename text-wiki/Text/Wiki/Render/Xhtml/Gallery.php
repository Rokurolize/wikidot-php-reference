<?php
require_once __DIR__ . '/../../Internal/WikidotXhtml.php';
require_once __DIR__ . '/../../Parse.php';
require_once __DIR__ . '/../../Internal/WikidotMedia.php';

/**
 * @category   Text
 * @package    Text_Wiki
 * @author     Michal Frackowiak
 * @license    http://www.gnu.org/copyleft/lesser.html  LGPL License 2.1
 * @version    $Id$
 * @link       http://pear.php.net/package/Text_Wiki
 */

/**
 * Gallery.
 *
 * @category   Text
 * @package    Text_Wiki
 * @author     Michal Frackowiak
 * @license    http://www.gnu.org/copyleft/lesser.html  LGPL License 2.1
 * @version    Release: @package_version@
 * @link       http://pear.php.net/package/Text_Wiki
 */
class Text_Wiki_Render_Xhtml_Gallery extends Text_Wiki_Render {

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
 
    function token($options)
    {
        $pageName = $this->wiki->vars['pageName'] ?? '';
        $noLocal = $this->getConf('no_local');
        $size = $options['size'] ?? null;
        if (!in_array($size, array('small', 'medium', 'thumbnail', 'square', 'original'))) {
            $size = 'thumbnail';
        }
        $this->wiki->vars['gallery_id'] = ($this->wiki->vars['gallery_id'] ?? -1) + 1;

        if (empty($options['sources'])) {
            if ($noLocal) {
                return '<div class="error-block">Sorry, can not load files attached to the page in this mode. You should specify sources for each image.</div>';
            }
            return $this->attached($pageName, $size, $options);
        }

        $items = '';
        // Each line is ": source attributes".
        foreach (explode("\n", trim($options['sources'], "\n")) as $row) {
            $row = trim(substr($row, 2));
            list($src, $text) = explode(' ', $row, 2) + array('', '');
            $attr = Text_Wiki_Parse::getAttrs($text);
            $isNewWindow = strpos($src, '*') === 0;
            if ($isNewWindow) {
                $src = substr($src, 1);
            }

            $file = null;
            if (strpos($src, 'flickr:') !== false) {
                preg_match(Text_Wiki_Internal_WikidotMedia::FLICKR_SOURCE, $src, $m);
                $flickr = FlickrHandler::instance();
                $photo = $flickr->photos_getInfo($m[1] ?? '', $m[2] ?? null);
                if ($photo == null) {
                    // Live prints the "$s" as it is.
                    return '<div class="error-block">Error fetching flickr image (id: $s) info. The file does not exist, is private or other problem.</div>';
                }
                $src = $flickr->buildPhotoURL($photo, $size);
                $attr['link'] = $photo['urls']['url'][0]['_value'];
            } elseif (strpos($src, '://') !== false) {
                $attr['link'] = $src;
            } else {
                if (strpos($src, '/') === false) {
                    if ($noLocal) {
                        return '<div class="error-block">Error fetching local image (: ' . $row . ').Sorry, can not load files attached to this page in this mode. You should specify source page for each local image.</div>';
                    }
                    $src = "$pageName/$src";
                } elseif ($src[0] === '/') {
                    $src = substr($src, 1);
                }
                $paths = Text_Wiki_Internal_WikidotMedia::localPaths($src, $size == 'original' ? null : $size, null, false);
                $file = $paths['file'];
                $src = $paths['render'];
            }

            $href = $attr['link'] ?? $file;
            if (isset($attr['link'])) {
                if (strpos($href, '*') === 0) {
                    $href = substr($href, 1);
                    $isNewWindow = true;
                }
                if (!strpos($href, '://')) {
                    $href = $this->wiki->getRenderConf('xhtml', 'wikilink', 'view_url') . $href;
                }
            }
            if (preg_match('/^\s*(javascript|vbscript|data):/i', $href)) {
                $href = '#';
            }

            $items .= $this->item($size, $href, $isNewWindow ? ' target="_blank"' : ' class="with-lb"', $src, $attr['alt'] ?? '', " class=\"gallery-image-size-$size\"");
        }
        return $this->box($items, ' a.with-lb', $options);
    }

    // The images attached to the page.
    private function attached($pageName, $size, $options)
    {
        $page = DB_PagePeer::instance()->selectByName($GLOBALS['site']->getSiteId(), $pageName);
        if ($page == null) {
            return '<div class="error-block">Error selecting page.</div>';
        }
        $c = new Criteria();
        $c->add('page_id', $page->getPageId());
        $c->add('mimetype', '^image', '~*');
        $c->add('has_resized', true);
        $files = DB_FilePeer::instance()->select($c);
        if (count($files) == 0) {
            return '<div class="error-block">Sorry, we couldn\'t find any images attached to this page.</div>';
        }

        $items = '';
        foreach ($files as $file) {
            // The link is to the medium size, which also stands in for the original.
            $base = Text_Wiki_Internal_WikidotMedia::localPaths($file->getFilename(), 'medium', $pageName)['render'];
            $base = substr($base, 0, strrpos($base, '/') + 1);
            $items .= $this->item($size, $base . 'medium.jpg', '', $base . ($size == 'original' ? 'medium' : $size) . '.jpg', '', '');
        }
        return $this->box($items, ' a', $options);
    }

    private function item($size, $href, $linkAttr, $src, $alt, $imageAttr)
    {
        list($href, $src, $alt) = array_map('wikidotXhtmlEscape', array($href, $src, $alt));
        return "<div class=\"gallery-item $size\"><table><tr><td><a href=\"$href\"$linkAttr><img src=\"$src\" alt=\"$alt\"$imageAttr/></a></td></tr></table></div>";
    }

    private function box($items, $links, $options)
    {
        $id = 'gallery-box-' . $this->wiki->vars['gallery_id'];
        $out = "<div class=\"gallery-box\" id=\"$id\">$items</div>";
        if (($options['viewer'] ?? null) !== 'false') {
            $out .= '<script type="text/javascript" src="/common--javascript/lightbox-jquery.js"></script>'
                . "<script type=\"text/javascript\">\njQuery(function(){\njQuery('#$id$links').lightBox();    \n});         \n</script>";
        }
        return $out;
    }
}

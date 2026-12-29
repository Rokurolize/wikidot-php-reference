<?php
require_once __DIR__ . '/../../Internal/WikidotPageName.php';

/**
*
* Includes the contents of another PHP script into the source text.
*
* @category Text
*
* @package Text_Wiki
*
* @author Paul M. Jones <pmjones@php.net>
*
* @license LGPL
*
* @version $Id$
*
*/

/**
*
* This class implements a Text_Wiki_Parse to include the results of a
* script directly into the source at parse-time; thus, the output of the
* script will be parsed by Text_Wiki.  This differs from the 'embed'
* rule, which incorporates the results at render-time, meaning that the
* 'embed' content is not parsed by Text_Wiki.
*
* DANGER!
*
* This rule is inherently not secure; it allows cross-site scripting to
* occur if the embedded output has <script> or other similar tags.  Be
* careful.
*
* @category Text
*
* @package Text_Wiki
*
* @author Paul M. Jones <pmjones@php.net>
*
*/

class Text_Wiki_Parse_Include extends Text_Wiki_Parse {

    // REFCORR433: live accepts one or more spaces before an optional site prefix.
    public $regex = '/^\[\[include(?:\s+|(?=\t))(?::([a-z0-9.\-]+):(?=\S))?([a-z0-9\s\-:_]+?)(\s+.*?)?\]\]$/ims';

    // Included text may include other pages, up to ten levels.
    function parse()
    {
        $level = 0;
        do {
            $before = $this->wiki->source;
            parent::parse();
        } while ($before !== $this->wiki->source && ++$level < 10);
    }

    function process($matches)
    {
        preg_match_all('/(?:^|\|)\s*([a-z0-9\-_]+)\s*=\s*([^|]*[^|\s])/i', trim($matches[3] ?? ''), $args, PREG_SET_ORDER);
        $siteName = preg_replace('/^([a-z0-9\-]+)\.wikidot\.com$/i', '$1', $matches[1]);
        if ($siteName !== '') {
            $site = DB_SitePeer::instance()->selectByUnixName($siteName);
            if ($site === null) {
                return $this->error('Site '.$matches[1].' cannot be found.');
            }
            if ($site->isPrivate()) {
                return $this->error('Site '.$matches[1].' is private and you cannot include pages from it.');
            }
        }
        return $this->fetch(
            $siteName,
            Text_Wiki_Internal_WikidotPageName::normalizePageName(trim($matches[2])),
            $args
        );
    }

    private function error($text)
    {
        return "\n\n".'[[div class="error-block"]]'."\n".$text."\n".'[[/div]]'."\n\n";
    }

    private function fetch($siteName, $pageName, $args)
    {
        $display = $siteName !== '' ? ':'.$siteName.':'.$pageName : $pageName;

        if ($siteName !== '') {
            $page = DB_PagePeer::instance()->selectBySiteAndName($siteName, $pageName);
        } else {
            $runData = Ozone::getRunData();
            $site = $runData->getTemp("site");
            $page = DB_PagePeer::instance()->selectByName($site->getSiteId(), $pageName);
        }

        if ($page == null) {
            $createHref = $siteName !== '' ? 'https://' . $siteName . '.wikidot.com/' . $pageName . '/edit/true' : '/' . $pageName . '/edit/true';
            $output = $this->error(sprintf(_('Included page "%s" does not exist ([%s create it now])'), htmlspecialchars($pageName), $createHref));
            $wiki = $this->wiki;
            if (empty($wiki->vars['inclusionsNotExist'])) {
                $wiki->vars['inclusionsNotExist'] = array();
            }
            $wiki->vars['inclusionsNotExist'][$display] = $display;
            return $output;
        }

        $output = $page->getSource();
        $wiki = $this->wiki;
        if (empty($wiki->vars['inclusions'])) {
            $wiki->vars['inclusions'] = array();
        }
        $wiki->vars['inclusions'][$page->getPageId()] = $page->getPageId();

        foreach ($args as $arg) {
            $output = str_replace('{$'.$arg[1].'}', $arg[2], $output);
        }
        return "\n\n".$output."\n\n";
    }
}

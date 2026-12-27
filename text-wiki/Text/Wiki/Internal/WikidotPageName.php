<?php

/**
 * What a link or include target means: an address elsewhere, or a page of the site.
 */
class Text_Wiki_Internal_WikidotPageName
{
    public static function isUrl($target)
    {
        return preg_match('~^(?:(?:https?|ftp|gopher|news|mms|ssh|git|sftp|svn|telnet|cvs)://|mailto:)~', $target) === 1;
    }

    public static function normalizePageName($name)
    {
        $page = WDStringUtils::toUnixName($name);
        // The default category is not part of the address, unless nothing else is.
        if (strncmp($page, '_default:', 9) === 0) {
            $page = $page === '_default:_' && $name !== '_default:_' ? '_default' : substr($page, 9);
        }
        return strlen($page) > 60 ? rtrim(substr($page, 0, 60), '-:') : $page;
    }
}

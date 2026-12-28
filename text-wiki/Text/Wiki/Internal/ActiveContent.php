<?php
/**
 * What live does not print as authored HTML. [[embed]] and a single <iframe>
 * in [[html]] share these checks (REFCORR426).
 */
class Text_Wiki_Internal_ActiveContent
{
    /**
     * Whether a tag has an event handler. The name starts at a word boundary:
     * live accepts longdesc, content and 1onclick, but not an onclick right
     * after a closing quote (C-SUSPECT-CODEEMBED-6, REFCORR13 D01).
     */
    public static function hasEventHandler($html)
    {
        return (bool) preg_match(';<[^>]*?(?<![A-Za-z0-9])on[a-z]+\s*=[^>]+>;si', $html);
    }

    /**
     * Whether the src address is a script. Live decodes character references
     * first (REFCORR93). Either quote counts, data-src does not
     * (C-SUSPECT-CODEEMBED-3/4), and neither does a script address in another
     * attribute (REFCORR28 R28-EMBED-1).
     */
    public static function hasScriptSource($html)
    {
        return preg_match("/(?<![a-zA-Z0-9_-])src\s*=\s*([\"'])([^\"']*)\\1/i", $html, $src)
            && preg_match('/^(?:javascript|vbscript):/i', trim(html_entity_decode($src[2], ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }
}

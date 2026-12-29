<?php
require_once __DIR__ . '/WikidotXhtml.php';

/** Shared URL assembly boundaries used by link renderers. */
class Text_Wiki_Internal_WikidotUrl
{
    public static function assemble($template, $value)
    {
        return strpos($template, '%s') === false
            ? $template . $value
            : sprintf($template, $value);
    }

    public static function escape($value)
    {
        return wikidotXhtmlEscape($value);
    }
}

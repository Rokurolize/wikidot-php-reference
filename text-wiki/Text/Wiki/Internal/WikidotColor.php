<?php

/** Shared color grammar for parser and XHTML renderer. */
class Text_Wiki_Internal_WikidotColor
{
    public const SOURCE_PATTERN = '[A-Za-z0-9#(),\\- \\t]+';

    /** Return the live color value, or null when the value is invalid. */
    public static function normalize($value)
    {
        $color = strtolower(implode(' ', preg_split('/[ \t]+/', (string) $value, -1, PREG_SPLIT_NO_EMPTY)));
        if (preg_match('/^#?([0-9a-f]{3}|[0-9a-f]{6})$/D', $color, $hex)) {
            return '#' . $hex[1];
        }
        if (preg_match('/^[a-z]+$/D', $color)) {
            return $color;
        }
        return null;
    }
}

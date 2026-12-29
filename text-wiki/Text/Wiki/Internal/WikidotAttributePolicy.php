<?php
/** Shared byte-oriented attribute boundary helpers. */
if (!function_exists('wikidotAttributeTrim')) {
    function wikidotAttributeTrim($value)
    {
        return wikidotTrimAscii($value);
    }
}

class Text_Wiki_Internal_WikidotAttributePolicy
{
    public const BUTTON = array('text', 'class', 'style');
    public const IFRAME = array('align', 'frameborder', 'height', 'scrolling', 'width', 'class', 'style');

    public static function select(array $attributes, array $allowed)
    {
        $selected = array();
        foreach ($allowed as $name) {
            if (array_key_exists($name, $attributes)) {
                $selected[$name] = $attributes[$name];
            }
        }
        return $selected;
    }

    public static function collapse($value)
    {
        return trim(preg_replace('/[ \t\r\n]+/', ' ', (string) $value));
    }
}

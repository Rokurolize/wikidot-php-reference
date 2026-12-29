<?php

/**
 * Protects the three iframe boolean names that differ between Tidy versions.
 * Both [[html]] and [[embed]] output passes through Stage 2, so the shared
 * helper is applied once at that boundary before and after Tidy.
 */
class Text_Wiki_Internal_WikidotIframeAttributeHelper
{
    private const BOOLEAN_NAMES = '(muted|open|playsinline)';

    /**
     * Rename boolean iframe attributes without touching attribute values or
     * markup outside iframe start tags.
     */
    public static function rename($html, $from, $to)
    {
        $value = '=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)';
        $name = '/' . $value . '(*SKIP)(*FAIL)|\s\K' . $from . self::BOOLEAN_NAMES . '(?=[\s=\/>])/i';
        return preg_replace_callback(
            '/<iframe\b(?:' . $value . '|[^>])*+>/i',
            fn($tag) => preg_replace($name, $to . '$1', $tag[0]),
            $html
        );
    }
}

<?php
/**
 * Small byte-oriented helpers shared by the parser and render rules.
 *
 * Wikidot ran on a PHP version whose default trim mask did not include form
 * feed (0x0C). Keep that mask explicit so a PHP upgrade cannot change the
 * parser's byte-level behavior.
 */
if (!function_exists('wikidotTrimAscii')) {
    /**
     * Trim Wikidot's legacy ASCII whitespace set.
     *
     * This intentionally includes vertical tab (0x0B) and excludes form feed
     * (0x0C), matching the saved-page compatibility notes.
     */
    function wikidotTrimAscii($value)
    {
        return trim((string) $value, " \t\n\r\0\x0B");
    }
}

if (!function_exists('wikidotNormalizeUrlSegment')) {
    /**
     * Normalize a URL segment as Wikidot does: backslashes become slashes.
     * Iframe source matching also discards embedded CR/LF bytes; callers opt
     * into that legacy URL-only step with the second argument.
     */
    function wikidotNormalizeUrlSegment($value, $stripLineBreaks = false)
    {
        $value = (string) $value;
        if ($stripLineBreaks) {
            $value = str_replace(array("\r", "\n"), '', $value);
        }
        return str_replace('\\', '/', $value);
    }
}

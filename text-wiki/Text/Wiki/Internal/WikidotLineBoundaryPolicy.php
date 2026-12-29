<?php
/**
 * Shared line-boundary operations used by block and line-break rules.
 *
 * The operations intentionally preserve the native byte-oriented behavior of
 * the callers. They centralize the operation while leaving each rule's
 * acceptance and token policy independent.
 */
if (!function_exists('wikidotLineBoundaryTrim')) {
    function wikidotLineBoundaryTrim($value)
    {
        return trim((string) $value);
    }
}

if (!function_exists('wikidotLineBoundaryIsBlank')) {
    function wikidotLineBoundaryIsBlank($value)
    {
        return wikidotLineBoundaryTrim($value) === '';
    }
}

if (!function_exists('wikidotLineBoundaryStripPlaceholders')) {
    function wikidotLineBoundaryStripPlaceholders($value, $delimiter)
    {
        $delimiter = preg_quote((string) $delimiter, '/');
        return preg_replace('/' . $delimiter . '\d+' . $delimiter . '/', '', (string) $value);
    }
}

if (!function_exists('wikidotLineBoundarySplit')) {
    function wikidotLineBoundarySplit($value)
    {
        return explode("\n", (string) $value);
    }
}

if (!function_exists('wikidotLineBoundaryRemoveNewlines')) {
    function wikidotLineBoundaryRemoveNewlines($value)
    {
        return str_replace("\n", '', (string) $value);
    }
}

if (!function_exists('wikidotLineBoundarySingleNewlinePattern')) {
    function wikidotLineBoundarySingleNewlinePattern()
    {
        return '/([^\\n])\\n(?!\\n)/m';
    }
}

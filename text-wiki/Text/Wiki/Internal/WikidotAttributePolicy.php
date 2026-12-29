<?php
// @codeCoverageIgnoreStart
/** Shared byte-oriented attribute boundary helpers. */
if (!function_exists('wikidotAttributeTrim')) {
    function wikidotAttributeTrim($value)
    {
        return wikidotTrimAscii($value);
    }
}
if (!function_exists('wikidotAttributeCollapseWhitespace')) {
    function wikidotAttributeCollapseWhitespace($value)
    {
        return preg_replace('/\s+/', ' ', wikidotAttributeTrim($value));
    }
}

// @codeCoverageIgnoreEnd

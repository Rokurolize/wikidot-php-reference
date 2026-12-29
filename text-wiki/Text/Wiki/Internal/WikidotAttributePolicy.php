<?php
/** Shared byte-oriented attribute boundary helpers. */
if (!function_exists('wikidotAttributeTrim')) {
    function wikidotAttributeTrim($value)
    {
        return wikidotTrimAscii($value);
    }
}

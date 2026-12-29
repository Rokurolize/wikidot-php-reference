<?php
// @codeCoverageIgnoreStart
/**
 * Compose the standard separator layout used by block token parsers.
 * Callers still decide acceptance, token allocation, and body ownership.
 */
if (!function_exists('wikidotBlockPlacement')) {
    function wikidotBlockPlacement($leading, $start, $body, $end, $trailing = '')
    {
        return $leading . $start . "\n\n" . $body . "\n\n" . $end . $trailing;
    }
}

// @codeCoverageIgnoreEnd

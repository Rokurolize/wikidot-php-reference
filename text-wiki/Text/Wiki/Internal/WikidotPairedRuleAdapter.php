<?php
require_once __DIR__ . '/WikidotRecursiveScanner.php';

/**
 * Lifecycle adapter for scanner-backed paired rules.
 *
 * The scanner owns pairing and demotion semantics. This adapter owns the
 * common lifecycle around it: callbacks receive only the normalized match
 * array, and rules that historically made repeated passes continue until the
 * source reaches a fixed point. All grammar and whitespace policy remains in
 * each caller's configuration array.
 */
class Text_Wiki_Internal_WikidotPairedRuleAdapter
{
    /** Scan one pass and normalize the callback's argument list. */
    public static function scan($source, $config, $callback)
    {
        return Text_Wiki_Internal_WikidotRecursiveScanner::scanPaired(
            $source,
            $config,
            function ($matches) use ($callback) {
                return call_user_func($callback, $matches);
            }
        );
    }

    /** Repeat scanner passes until no byte changes, as the legacy rules do. */
    public static function repeat($source, $config, $callback)
    {
        do {
            $before = $source;
            $source = self::scan($source, $config, $callback);
        } while ($source !== $before);
        return $source;
    }
}

<?php
// @codeCoverageIgnoreStart
/**
 * Shared extraction for line-oriented block rules.
 *
 * Matchers retain their own opener, closer, and ownership policy. This helper
 * only supplies the optional body capture and applies the caller's existing
 * normalization callback.
 */
class Text_Wiki_Internal_WikidotLineBodyScanner
{
    public static function body(array $matches, $index, callable $normalizer)
    {
        $raw = isset($matches[$index]) ? $matches[$index] : '';
        return $normalizer($raw);
    }
}

// @codeCoverageIgnoreEnd

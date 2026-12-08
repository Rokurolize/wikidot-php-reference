<?php

/**
 * Typed placeholder stream helper for `\xFF(\d+)\xFF` delimited token references.
 *
 * Additive internal helper introduced for Tier 2b Core: centralizes repeated
 * placeholder scanning, splitting, filtering, and pair-matching over Text_Wiki
 * source strings while preserving exact byte semantics.
 *
 * @category Text
 * @package  Text_Wiki
 */
class Text_Wiki_Internal_TokenStream
{
    /**
     * Format a token id as a delimited placeholder.
     *
     * @param int|string $id
     * @param string     $delim
     * @return string
     */
    public static function placeholder($id, $delim = "\xFF")
    {
        return $delim . $id . $delim;
    }

    /**
     * Return a regex matching a single placeholder with group 1 = digits.
     *
     * @param string $delim
     * @return string
     */
    public static function pattern($delim = "\xFF")
    {
        $d = preg_quote($delim, '/');
        return '/' . $d . '([0-9]+)' . $d . '/';
    }

    /**
     * Parse one token placeholder at a byte offset.
     * Returns array(int $id, int $byteLength), or null when no placeholder starts there.
     *
     * @param string $text
     * @param int    $offset
     * @param string $delim
     * @return array|null
     */
    public static function placeholderAt($text, $offset = 0, $delim = "\xFF")
    {
        $d = preg_quote($delim, '/');
        if (!preg_match('/\A' . $d . '([0-9]+)' . $d . '/', substr($text, $offset, 64), $m)) {
            return null;
        }
        return array((int)$m[1], strlen($m[0]));
    }

    /**
     * Return the integer token id when `$text` starts with a placeholder at byte 0,
     * or null otherwise.
     *
     * @param string $text
     * @param string $delim
     * @return int|null
     */
    public static function leadingPlaceholderId($text, $delim = "\xFF")
    {
        $parsed = self::placeholderAt($text, 0, $delim);
        return $parsed === null ? null : $parsed[0];
    }

    /**
     * Return the integer token id when `$text` consists of exactly one placeholder,
     * or null otherwise.
     *
     * @param string $text
     * @param string $delim
     * @return int|null
     */
    public static function singlePlaceholderId($text, $delim = "\xFF")
    {
        $parsed = self::placeholderAt($text, 0, $delim);
        if ($parsed === null || $parsed[1] !== strlen($text)) {
            return null;
        }
        return $parsed[0];
    }

    /**
     * Find all token placeholders in `$text` with byte offsets and lengths.
     * Each entry is array('id' => int, 'offset' => int, 'length' => int, 'raw' => string).
     *
     * @param string $text
     * @param string $delim
     * @return array
     */
    public static function findAll($text, $delim = "\xFF")
    {
        if (strpos($text, $delim) === false) {
            return array();
        }
        if (!preg_match_all(self::pattern($delim), $text, $ms, PREG_OFFSET_CAPTURE)) {
            return array();
        }
        $out = array();
        foreach ($ms[0] as $i => $wholem) {
            $out[] = array(
                'id'     => (int)$ms[1][$i][0],
                'offset' => $wholem[1],
                'length' => strlen($wholem[0]),
                'raw'    => $wholem[0],
            );
        }
        return $out;
    }

    /**
     * Return all integer token ids referenced by placeholders in `$text`.
     *
     * @param string $text
     * @param string $delim
     * @return int[]
     */
    public static function findAllIds($text, $delim = "\xFF")
    {
        if (strpos($text, $delim) === false) {
            return array();
        }
        if (!preg_match_all(self::pattern($delim), $text, $ms)) {
            return array();
        }
        $ids = array();
        foreach ($ms[1] as $id) {
            $ids[] = (int)$id;
        }
        return $ids;
    }

    /**
     * Return true if any placeholder in `$text` resolves to a token in `$tokens`
     * satisfying `$predicate($tok, $id)`.
     *
     * @param string   $text
     * @param array    $tokens
     * @param callable $predicate
     * @param string   $delim
     * @return bool
     */
    public static function anyToken($text, array $tokens, $predicate, $delim = "\xFF")
    {
        foreach (self::findAllIds($text, $delim) as $id) {
            if (isset($tokens[$id]) && call_user_func($predicate, $tokens[$id], $id)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Split `$text` into typed segments:
     *   - array('token' => int) for token placeholders
     *   - array('text'  => string) for non-empty text runs
     *
     * @param string $text
     * @param string $delim
     * @return array
     */
    public static function splitSegments($text, $delim = "\xFF")
    {
        $parts = preg_split(self::pattern($delim), $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        $segments = array();
        $count = count($parts);
        for ($i = 0; $i < $count; $i++) {
            if ($i % 2 === 1) {
                $segments[] = array('token' => (int)$parts[$i]);
            } elseif ($parts[$i] !== '') {
                $segments[] = array('text' => $parts[$i]);
            }
        }
        return $segments;
    }

    /**
     * Reassemble segments produced by `splitSegments()`, skipping any indices
     * present in `$removeIndices`.
     *
     * @param array  $segments
     * @param array  $removeIndices
     * @param string $delim
     * @return string
     */
    public static function joinSegments(array $segments, array $removeIndices = array(), $delim = "\xFF")
    {
        $parts = array();
        $count = count($segments);
        for ($i = 0; $i < $count; $i++) {
            if (isset($removeIndices[$i])) {
                continue;
            }
            if (isset($segments[$i]['text'])) {
                $parts[] = $segments[$i]['text'];
            } else {
                $parts[] = $delim . $segments[$i]['token'] . $delim;
            }
        }
        return implode('', $parts);
    }

    /**
     * Resolve the token array for a segment index, or null if text/missing.
     *
     * @param array $segments
     * @param int   $index
     * @param array $tokens
     * @return array|null
     */
    public static function tokenAt(array $segments, $index, array $tokens)
    {
        if (!isset($segments[$index]['token'])) {
            return null;
        }
        $tid = $segments[$index]['token'];
        return isset($tokens[$tid]) ? $tokens[$tid] : null;
    }

    /**
     * Find the owned end token (id === startTid + 1, same rule, type === 'end')
     * for a start token at `$startIndex` within `$segments[$startIndex..$limitIndex]`.
     *
     * @param array $segments
     * @param int   $startIndex
     * @param int   $limitIndex
     * @param array $tokens
     * @return int|null
     */
    public static function findOwnedPairEnd(array $segments, $startIndex, $limitIndex, array $tokens)
    {
        if (!isset($segments[$startIndex]['token'])) {
            return null;
        }
        $startTid = $segments[$startIndex]['token'];
        $startTok = self::tokenAt($segments, $startIndex, $tokens);
        if ($startTok === null) {
            return null;
        }
        for ($i = $startIndex + 1; $i <= $limitIndex; $i++) {
            if (!isset($segments[$i]['token']) || $segments[$i]['token'] !== $startTid + 1) {
                continue;
            }
            $tok = self::tokenAt($segments, $i, $tokens);
            if ($tok !== null && $tok[0] === $startTok[0]
                && isset($tok[1]['type']) && $tok[1]['type'] === 'end') {
                return $i;
            }
            return null;
        }
        return null;
    }

    /**
     * Remove all token placeholders from `$text`.
     *
     * @param string $text
     * @param string $delim
     * @return string
     */
    public static function stripAllPlaceholders($text, $delim = "\xFF")
    {
        if (strpos($text, $delim) === false) {
            return $text;
        }
        return preg_replace(self::pattern($delim), '', $text);
    }

    /**
     * Remove placeholders whose integer token id is a key in `$removeIds`
     * using left-to-right token-boundary scanning (REFCORR22 R1 safe).
     *
     * @param string $text
     * @param array  $removeIds Map of (int)$id => true.
     * @param string $delim
     * @return string
     */
    public static function stripPlaceholderIds($text, array $removeIds, $delim = "\xFF")
    {
        if (empty($removeIds) || strpos($text, $delim) === false) {
            return $text;
        }
        return preg_replace_callback(
            self::pattern($delim),
            function ($m) use ($removeIds) {
                return isset($removeIds[(int)$m[1]]) ? '' : $m[0];
            },
            $text
        );
    }
}

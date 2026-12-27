<?php
/**
 * Shared linear-time memoized recursive (?R) + demotion-backtrack paired-tag
 * scanner for Wikidot block and inline tags.
 *
 * Replaces PCRE recursive (?R) patterns that exhaust the JIT stack on large
 * documents (REFCORR15 / REFCORR16) while preserving exact PCRE pairing and
 * demotion-backtrack semantics.
 *
 * @category Text
 * @package  Text_Wiki
 */
class Text_Wiki_Internal_WikidotRecursiveScanner
{
    /**
     * Single-pass linear-time memoized scan reproducing PCRE recursive (?R)
     * pairing with demotion backtrack (closer first, then nested block, then
     * next `[[` candidate).
     *
     * Config keys:
     * - 'open_prefix' (string): case-insensitive needle for candidate openers (e.g. '[[span').
     * - 'open_regex' (string): \G-anchored opener regex capturing group 1 (attrs/arg).
     * - 'close_needle' (string): case-insensitive closer needle for fast fail (e.g. '[[/span]]').
     * - 'close_regex' (string): \G-anchored closer regex (e.g. '/\G\[\[\/span\]\]/i').
     *   A `\1` in the needle or the regex stands for the opener's group 1.
     * - 'lead_regex' (string, optional): \z-anchored regex for text before the opener that belongs to the match.
     * - 'tail_regex' (string, optional): \G-anchored regex for text after the closer that belongs to the match.
     *
     * @param string   $src
     * @param array    $config
     * @param callable $callback Receives array($fullMatch, $group1, $body, $openerGroups, $closerGroups, $lead, $tail) and the byte offset of the opener.
     * @return string
     */
    public static function scanPaired($src, $config, $callback)
    {
        $n = strlen($src);
        $out = '';
        $last = 0;
        $pos = 0;
        $memo = array();
        $openPrefix = $config['open_prefix'];

        while ($pos < $n) {
            $cand = stripos($src, $openPrefix, $pos);
            if ($cand === false) {
                break;
            }
            $m = self::scanBlock($src, $cand, $config, $memo);
            if ($m === false) {
                $pos = $cand + 1;
                continue;
            }
            $before = substr($src, $last, $cand - $last);
            $lead = isset($config['lead_regex']) && preg_match($config['lead_regex'], $before, $edge) ? $edge[0] : '';
            $tail = isset($config['tail_regex']) && preg_match($config['tail_regex'], $src, $edge, 0, $m[0]) ? $edge[0] : '';
            $out .= substr($before, 0, strlen($before) - strlen($lead));
            $out .= $callback(array_merge($m[1], array($lead, $tail)), $cand);
            $last = $pos = $m[0] + strlen($tail);
        }

        return $out . substr($src, $last);
    }

    /**
     * Matches one complete outermost/nested paired block starting at $p.
     *
     * @param string $src
     * @param int    $p
     * @param array  $config
     * @param array  &$memo
     * @return array|false array($endOffset, $matches) or false
     */
    private static function scanBlock($src, $p, $config, &$memo)
    {
        $bk = 'b' . $p;
        if (array_key_exists($bk, $memo)) {
            return $memo[$bk];
        }
        if (!preg_match($config['open_regex'], $src, $om, 0, $p)) {
            return $memo[$bk] = false;
        }
        $bodyStart = $p + strlen($om[0]);
        $group = $om[1] ?? '';
        if (stripos($src, str_replace('\1', $group, $config['close_needle']), $bodyStart) === false) {
            return $memo[$bk] = false;
        }
        $close = str_replace('\1', preg_quote($group, '/'), $config['close_regex']);
        $c = self::scanBody($src, $bodyStart, $config, $close, $memo);
        if ($c === false) {
            return $memo[$bk] = false;
        }
        $matches = array(
            substr($src, $p, $c[1] - $p),
            $group,
            substr($src, $bodyStart, $c[0] - $bodyStart),
            $om,
            $c[2],
        );
        return $memo[$bk] = array($c[1], $matches);
    }

    /**
     * Finds the matching closer position for an open block body starting at $pos.
     *
     * @param string $src
     * @param int    $pos
     * @param array  $config
     * @param string $close  Closer regex of the block.
     * @param array  &$memo
     * @return array|false array($closeStart, $closeEnd, $closerGroups) or false
     */
    private static function scanBody($src, $pos, $config, $close, &$memo)
    {
        // A nested match can end at the last byte of a trimmed cell.
        // Let its parent try the same closer after demoting that opener.
        if ($pos >= strlen($src)) {
            return false;
        }
        $sk = 's' . $pos . $close;
        if (array_key_exists($sk, $memo)) {
            return $memo[$sk];
        }
        if (preg_match($close, $src, $cm, 0, $pos)) {
            return $memo[$sk] = array($pos, $pos + strlen($cm[0]), $cm);
        }
        $prefix = $config['open_prefix'];
        if (substr_compare($src, $prefix, $pos, strlen($prefix), true) === 0) {
            $sub = self::scanBlock($src, $pos, $config, $memo);
            if ($sub !== false) {
                $rest = self::scanBody($src, $sub[0], $config, $close, $memo);
                if ($rest !== false) {
                    return $memo[$sk] = $rest;
                }
            }
        }
        // A closer may start with the line break before it.
        if (!preg_match('/\n?\[\[/', $src, $next, PREG_OFFSET_CAPTURE, $pos + 1)) {
            return $memo[$sk] = false;
        }
        return $memo[$sk] = self::scanBody($src, $next[0][1], $config, $close, $memo);
    }
}

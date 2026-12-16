<?php
/**
 * Shared linear-time memoized recursive (?R) + demotion-backtrack paired-tag
 * scanner for Wikidot block/inline tags (Span, Size, Div, Tableadv).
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
     *
     * @param string   $src
     * @param array    $config
     * @param callable $callback Receives array($fullMatch, $group1, $body).
     * @param bool $withOffset Pass the match byte offset as a second argument.
     * @return string
     */
    public static function scanPaired($src, $config, $callback, $withOffset = false)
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
            $out .= substr($src, $last, $cand - $last);
            $out .= $withOffset ? $callback($m[1], $cand) : $callback($m[1]);
            $last = $m[0];
            $pos = $m[0];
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
        if (stripos($src, $config['close_needle'], $bodyStart) === false) {
            return $memo[$bk] = false;
        }
        $c = self::scanBody($src, $bodyStart, $config, $memo);
        if ($c === false) {
            return $memo[$bk] = false;
        }
        $matches = array(
            substr($src, $p, $c[1] - $p),
            isset($om[1]) ? $om[1] : '',
            substr($src, $bodyStart, $c[0] - $bodyStart),
        );
        return $memo[$bk] = array($c[1], $matches);
    }

    /**
     * Finds the matching closer position for an open block body starting at $pos.
     *
     * @param string $src
     * @param int    $pos
     * @param array  $config
     * @param array  &$memo
     * @return array|false array($closeStart, $closeEnd) or false
     */
    private static function scanBody($src, $pos, $config, &$memo)
    {
        // A nested match can end at the last byte of a trimmed cell.
        // Let its parent try the same closer after demoting that opener.
        if ($pos >= strlen($src)) {
            return false;
        }
        $sk = 's' . $pos;
        if (array_key_exists($sk, $memo)) {
            return $memo[$sk];
        }
        if (preg_match($config['close_regex'], $src, $cm, 0, $pos)) {
            return $memo[$sk] = array($pos, $pos + strlen($cm[0]));
        }
        $prefix = $config['open_prefix'];
        if (substr_compare($src, $prefix, $pos, strlen($prefix), true) === 0) {
            $sub = self::scanBlock($src, $pos, $config, $memo);
            if ($sub !== false) {
                $rest = self::scanBody($src, $sub[0], $config, $memo);
                if ($rest !== false) {
                    return $memo[$sk] = $rest;
                }
            }
        }
        $next = strpos($src, '[[', $pos + 1);
        if ($next === false) {
            return $memo[$sk] = false;
        }
        return $memo[$sk] = self::scanBody($src, $next, $config, $memo);
    }

    /**
     * Pairs an ordered list of opener ('O') and closer ('C') events into
     * outermost matched (openEv, closeEv) pairs in linear time using suffix
     * closer counts to demote unclosable nested openers (REFCORR15 Div scanner).
     *
     * @param array $events List of arrays with at least 'type' => 'O'|'C'.
     * @return array List of array($openEv, $closeEv) pairs.
     */
    public static function pairEvents($events)
    {
        $nEv = count($events);
        if ($nEv < 2) {
            return array();
        }
        $closersFrom = array_fill(0, $nEv + 1, 0);
        for ($k = $nEv - 1; $k >= 0; $k--) {
            $closersFrom[$k] = $closersFrom[$k + 1] + ($events[$k]['type'] === 'C' ? 1 : 0);
        }
        $pairs = array();
        $idx = 0;
        while ($idx < $nEv) {
            $openEv = $events[$idx];
            if ($openEv['type'] !== 'O' || $closersFrom[$idx + 1] < 1) {
                $idx++;
                continue;
            }
            $depth = 0;
            $matchCloseIdx = -1;
            for ($j = $idx + 1; $j < $nEv; $j++) {
                if ($events[$j]['type'] === 'O') {
                    if ($closersFrom[$j + 1] >= $depth + 2) {
                        $depth++;
                    }
                } else {
                    if ($depth === 0) {
                        $matchCloseIdx = $j;
                        break;
                    }
                    $depth--;
                }
            }
            if ($matchCloseIdx === -1) {
                $idx++;
                continue;
            }
            $pairs[] = array($openEv, $events[$matchCloseIdx]);
            $idx = $matchCloseIdx + 1;
        }
        return $pairs;
    }
}

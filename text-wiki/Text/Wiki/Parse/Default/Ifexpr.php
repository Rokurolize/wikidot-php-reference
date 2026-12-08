<?php
/**
 * REFCORR89: Live-Wikidot parity [[#ifexpr]] evaluation.
 *
 * Unified single-pass left-to-right expansion with `[[#if]]` and `[[#expr]]`
 * runs in `Iftags::evalHashIf()` before `Comment`, so `Ifexpr::parse()` is a
 * no-op when invoked later.
 */
require_once dirname(__FILE__) . '/Expr.php';

class Text_Wiki_Parse_Ifexpr extends Text_Wiki_Parse {

    public $regex = '/\[\[#ifexpr[ \t](.*?)\]\]/s';

    function parse()
    {
        // Unified single-pass [[#if]] / [[#ifexpr]] / [[#expr]] expansion
        // runs in Iftags::evalHashIf() before Comment.
    }

    function process($matches)
    {
        return self::evalBody($matches[1]);
    }

    /**
     * Evaluate the interior of [[#ifexpr <interior>]] (after consuming the
     * single [ \t] separator after `#ifexpr`).
     */
    public static function evalBody($body)
    {
        // Greedy left-to-right split on `[ \t]\|[ \t]`. Only the first two
        // separators define true (parts[1]) and false (parts[2]) branches;
        // trailing spaces/tabs before `]]` are trimmed on the final segment.
        $parts = preg_split('/[ \t]\|[ \t]/', $body);
        $lastIdx = count($parts) - 1;
        $parts[$lastIdx] = rtrim($parts[$lastIdx], " \t");
        $condition = $parts[0];
        list($value, $truth) = Text_Wiki_Parse_Expr::condition($condition);
        if ($truth === null) {
            return $value;
        }
        if ($truth) {
            return isset($parts[1]) ? $parts[1] : '';
        }
        return isset($parts[2]) ? $parts[2] : '';
    }
}

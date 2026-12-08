<?php
/**
 * REFCORR89: Live-Wikidot parity [[#expr]] / [[#ifexpr]] expression evaluator.
 *
 * Delegates RPN evaluation to `Text_Wiki_Internal_ExprEvaluator`. Unified
 * single-pass left-to-right expansion with `[[#if]]` and `[[#ifexpr]]` runs in
 * `Iftags::evalHashIf()` before `Comment`, so `Expr::parse()` is a no-op when invoked later.
 */
require_once dirname(__FILE__) . '/../../Internal/ExprEvaluator.php';

class Text_Wiki_Parse_Expr extends Text_Wiki_Parse {

    public $regex = '/\[\[#expr[ \t](.*?)\]\]/s';

    function parse()
    {
        // Unified single-pass [[#if]] / [[#ifexpr]] / [[#expr]] expansion
        // runs in Iftags::evalHashIf() before Comment.
    }

    function process($matches)
    {
        // REFCORR92 (#2348 Case 2): trim trailing spaces, tabs, and newlines before `]]`.
        return self::evaluate(rtrim($matches[1], " \t\n\r"));
    }

    /** Public entry point shared with the Ifexpr rule. */
    public static function evaluate($expression)
    {
        return Text_Wiki_Internal_ExprEvaluator::evaluate($expression);
    }

    /**
     * Evaluate a condition for [[#ifexpr]].
     * Returns array($errorString, null) on error, or array($val, (bool)$truth).
     */
    public static function condition($expression)
    {
        return Text_Wiki_Internal_ExprEvaluator::condition($expression);
    }
}

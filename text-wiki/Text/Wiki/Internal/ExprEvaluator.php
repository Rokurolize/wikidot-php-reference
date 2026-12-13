<?php
/**
 * Live-Wikidot parity [[#expr]] / [[#ifexpr]] RPN expression evaluator and
 * shared [[#if]] / [[#ifexpr]] pipe branch splitter.
 *
 * Models Wikidot's PHP shunting-yard / RPN evaluator (`evalMath`):
 * - Space/tab-only tokenizer whitespace (newlines, VT, FF are syntax errors)
 * - Decimal literals with leading or trailing dot (`.5`, `5.`), no scientific/hex/underscore
 * - Operators: `||`, `&&`, `==`, `!=`, `<`, `>`, `<=`, `>=`, `+`, `-`, `*`, `/`, `%`,
 *   right-associative `^`, unary `+`/`-`/`!` binding tighter than `^`
 * - Implicit multiplication before `(` (`2(3)`, `(2)(3)`) and after `)` (`(2)3`)
 * - Case-sensitive functions (`abs`, `min`, `max`, parens required) and constants (`true`, `false`, `null`, `NULL`, `PI`)
 * - Exact `syntax error near \`...\``, `parser error: ...`, and `run-time error: ...` diagnostics
 */
class Text_Wiki_Internal_ExprEvaluator
{
    /**
     * Split the interior of [[#if ...]] or [[#ifexpr ...]] on `[ \t]|[ \t]`
     * and right-trim spaces/tabs before `]]` on the final segment.
     *
     * @param string $interior
     * @return array
     */
    public static function splitBranches($interior)
    {
        $parts = preg_split('/[ \t]\|[ \t]/', $interior);
        $lastIdx = count($parts) - 1;
        $parts[$lastIdx] = rtrim($parts[$lastIdx], " \t");
        return $parts;
    }

    /**
     * Evaluate an expression to its formatted string output (or error string).
     *
     * @param string $expression
     * @return string
     */
    public static function evaluate($expression)
    {
        $res = self::evalValue($expression);
        if (is_string($res)) {
            return $res;
        }
        list($val, $hasVal) = $res;
        if (!$hasVal) {
            return '';
        }
        if ($val === null) {
            return '';
        }
        if (is_bool($val)) {
            return $val ? 'true' : 'false';
        }
        if (is_float($val)) {
            if (is_nan($val)) {
                return 'NAN';
            }
            if (is_infinite($val)) {
                return $val > 0 ? 'INF' : '-INF';
            }
            // REFCORR91 (#2342 j7-06, j7-12) + REFCORR290 (#832): format floats
            // with Wikidot's 12-significant-digit PHP precision while preserving
            // IEEE -0.0 produced by arithmetic (unary `-` yields +0.0 via `0 - $a`).
            $prevPrec = ini_set('precision', '12');
            try {
                return (string) $val;
            } finally {
                if ($prevPrec !== false) {
                    ini_set('precision', $prevPrec);
                }
            }
        }
        return (string) $val;
    }

    /**
     * Evaluate a condition for [[#ifexpr]].
     * Returns array($errorString, null) on error, or array($val, (bool)$truth).
     *
     * @param string $expression
     * @return array
     */
    public static function condition($expression)
    {
        $res = self::evalValue($expression);
        if (is_string($res)) {
            return array($res, null);
        }
        list($val, $hasVal) = $res;
        if (!$hasVal) {
            return array(false, false);
        }
        return array($val, (is_float($val) && is_nan($val)) ? true : (bool) $val);
    }

    /**
     * Internal evaluator returning either an error string or array($value, $hasValue).
     */
    private static function evalValue($expression)
    {
        $tokens = self::tokenize($expression);
        if (is_string($tokens)) {
            return $tokens;
        }
        if (count($tokens) === 0) {
            return array(false, false);
        }
        $rpn = self::toRpn($tokens);
        if (is_string($rpn)) {
            return $rpn;
        }
        return self::evalRpn($rpn);
    }

    private static function tokenize($text)
    {
        $out = array();
        $i = 0;
        $len = strlen($text);
        while ($i < $len) {
            $c = $text[$i];
            if ($c === ' ' || $c === "\t") {
                $i++;
                continue;
            }
            if (ctype_digit($c) || ($c === '.' && $i + 1 < $len && ctype_digit($text[$i + 1]))) {
                preg_match('/^(?:[0-9]+\.?[0-9]*|\.[0-9]+)/', substr($text, $i), $m);
                $out[] = array('num', (float) $m[0]);
                $i += strlen($m[0]);
                continue;
            }
            if ($i + 1 < $len) {
                $two = $c . $text[$i + 1];
                if ($two === '&&' || $two === '||' || $two === '==' || $two === '!='
                    || $two === '<=' || $two === '>=') {
                    $out[] = array('op', $two);
                    $i += 2;
                    continue;
                }
            }
            if (strpos('+-*/%^<>!(),', $c) !== false) {
                $out[] = array('op', $c);
                $i++;
                continue;
            }
            if (ctype_alpha($c) || $c === '_') {
                preg_match('/^[A-Za-z_][A-Za-z0-9_]*/', substr($text, $i), $m);
                $name = $m[0];
                $i += strlen($name);
                $j = $i;
                while ($j < $len && ($text[$j] === ' ' || $text[$j] === "\t")) {
                    $j++;
                }
                if ($j < $len && $text[$j] === '(') {
                    $out[] = array('func', $name);
                } else {
                    $out[] = array('const', $name);
                }
                continue;
            }
            $near = str_replace(array("\x0b", "\x0c"), '', substr($text, $i, 10));
            return 'syntax error near `' . $near . '`';
        }
        return $out;
    }

    private static function opInfo($sym, $isUnary)
    {
        if ($isUnary) {
            if ($sym === '+') {
                return array('type' => 'op', 'code' => 'u+', 'sym' => '+', 'arity' => 1, 'prec' => 7, 'right' => true);
            }
            if ($sym === '-') {
                return array('type' => 'op', 'code' => 'u-', 'sym' => '-', 'arity' => 1, 'prec' => 7, 'right' => true);
            }
            if ($sym === '!') {
                return array('type' => 'op', 'code' => 'u!', 'sym' => '!', 'arity' => 1, 'prec' => 7, 'right' => true);
            }
        }
        switch ($sym) {
            case '||': return array('type' => 'op', 'code' => '||', 'sym' => '||', 'arity' => 2, 'prec' => 1, 'right' => false);
            case '&&': return array('type' => 'op', 'code' => '&&', 'sym' => '&&', 'arity' => 2, 'prec' => 2, 'right' => false);
            case '==':
            case '!=':
            case '<':
            case '>':
            case '<=':
            case '>=':
                return array('type' => 'op', 'code' => $sym, 'sym' => $sym, 'arity' => 2, 'prec' => 3, 'right' => false);
            case '+':
            case '-':
                return array('type' => 'op', 'code' => $sym, 'sym' => $sym, 'arity' => 2, 'prec' => 4, 'right' => false);
            case '*':
            case '/':
            case '%':
                return array('type' => 'op', 'code' => $sym, 'sym' => $sym, 'arity' => 2, 'prec' => 5, 'right' => false);
            case '^':
                return array('type' => 'op', 'code' => '^', 'sym' => '^', 'arity' => 2, 'prec' => 6, 'right' => true);
        }
        return null;
    }

    private static function pushOp($op, &$opStack, &$output)
    {
        while (count($opStack) > 0) {
            $top = $opStack[count($opStack) - 1];
            if ($top['type'] !== 'op') {
                break;
            }
            if ((!$op['right'] && $top['prec'] >= $op['prec'])
                || ($op['right'] && $top['prec'] > $op['prec'])) {
                $output[] = array_pop($opStack);
            } else {
                break;
            }
        }
        $opStack[] = $op;
    }

    private static function toRpn($tokens)
    {
        $output = array();
        $opStack = array();
        $prevKind = null; // null, 'val', 'rparen', 'op', 'lparen', 'comma', 'func'
        $count = count($tokens);

        for ($i = 0; $i < $count; $i++) {
            $tok = $tokens[$i];
            $kind = $tok[0];
            $val = $tok[1];

            if ($kind === 'num') {
                if ($prevKind === 'rparen') {
                    // REFCORR91 (#2342 j7-17): implicit multiplication after `)` e.g. (2)3
                    self::pushOp(self::opInfo('*', false), $opStack, $output);
                }
                $output[] = array('type' => 'num', 'val' => $val);
                $prevKind = 'val';
                continue;
            }
            if ($kind === 'const') {
                // REFCORR102 (#130): live Wikidot does NOT insert implicit `*`
                // between `)` and constants (e.g. `(2)PI` yields stack error).
                $output[] = array('type' => 'const', 'name' => $val);
                $prevKind = 'val';
                continue;
            }
            if ($kind === 'func') {
                // REFCORR290 (#833): live Wikidot does NOT insert implicit `*`
                // between `)` and function calls (e.g. `(2)abs(-3)` yields stack error).
                $opStack[] = array('type' => 'func', 'name' => $val, 'argc' => 0);
                $prevKind = 'func';
                continue;
            }
            if ($val === '(') {
                if ($prevKind === 'val' || $prevKind === 'rparen') {
                    // Implicit multiplication: 2(3), (2)(3)
                    self::pushOp(self::opInfo('*', false), $opStack, $output);
                }
                if ($prevKind === 'func' && count($opStack) > 0) {
                    $isEmptyCall = ($i + 1 < $count && $tokens[$i + 1][0] === 'op' && $tokens[$i + 1][1] === ')');
                    $opStack[count($opStack) - 1]['argc'] = $isEmptyCall ? 0 : 1;
                }
                $opStack[] = array('type' => 'lparen');
                $prevKind = 'lparen';
                continue;
            }
            if ($val === ',') {
                if ($prevKind === 'lparen' || $prevKind === 'comma') {
                    // REFCORR91 (#2339): empty comma slot evaluates to 0.
                    $output[] = array('type' => 'num', 'val' => 0.0);
                }
                $found = false;
                while (count($opStack) > 0) {
                    $top = $opStack[count($opStack) - 1];
                    if ($top['type'] === 'lparen') {
                        $found = true;
                        break;
                    }
                    $output[] = array_pop($opStack);
                }
                if (!$found) {
                    // REFCORR95 (#2527): exact live diagnostic for misplaced comma.
                    return 'parser error: missing token `(` or misplaced token `,`';
                }
                $sCount = count($opStack);
                if ($sCount >= 2 && $opStack[$sCount - 2]['type'] === 'func') {
                    $opStack[$sCount - 2]['argc']++;
                }
                $prevKind = 'comma';
                continue;
            }
            if ($val === ')') {
                if ($prevKind === 'comma') {
                    // REFCORR91 (#2339): trailing comma argument (e.g. min(1,)) supplies 0.
                    $output[] = array('type' => 'num', 'val' => 0.0);
                }
                $found = false;
                while (count($opStack) > 0) {
                    $top = $opStack[count($opStack) - 1];
                    if ($top['type'] === 'lparen') {
                        array_pop($opStack);
                        $found = true;
                        break;
                    }
                    $output[] = array_pop($opStack);
                }
                if (!$found) {
                    return 'parser error: unexpected token `)`';
                }
                if (count($opStack) > 0 && $opStack[count($opStack) - 1]['type'] === 'func') {
                    $output[] = array_pop($opStack);
                }
                $prevKind = 'rparen';
                continue;
            }
            $isUnary = ($val === '!')
                || (($val === '+' || $val === '-')
                    && ($prevKind === null || $prevKind === 'op' || $prevKind === 'lparen' || $prevKind === 'comma'));
            $op = self::opInfo($val, $isUnary);
            if ($op === null) {
                return 'syntax error near `' . $val . '`';
            }
            self::pushOp($op, $opStack, $output);
            $prevKind = 'op';
        }

        while (count($opStack) > 0) {
            $top = array_pop($opStack);
            if ($top['type'] === 'lparen') {
                return 'parser error: incorrect nesting of `(` and `)`';
            }
            $output[] = $top;
        }
        return $output;
    }

    private static function evalRpn($rpn)
    {
        $stack = array();
        foreach ($rpn as $tok) {
            $type = $tok['type'];
            if ($type === 'num') {
                $stack[] = $tok['val'];
                continue;
            }
            if ($type === 'const') {
                $name = $tok['name'];
                if ($name === 'true') {
                    $stack[] = true;
                } elseif ($name === 'false') {
                    $stack[] = false;
                } elseif (strtolower($name) === 'null') {
                    // REFCORR91 (#2342 j7-14, j7-15) + REFCORR290 (#831): live matches
                    // `null` case-insensitively (`null`, `NULL`, `Null`, `nUlL`).
                    $stack[] = null;
                } elseif ($name === 'PI') {
                    $stack[] = M_PI;
                } else {
                    return 'run-time error: undefined constant "' . $name . '"';
                }
                continue;
            }
            if ($type === 'func') {
                $name = $tok['name'];
                $argc = $tok['argc'];
                if ($name !== 'abs' && $name !== 'min' && $name !== 'max') {
                    return 'run-time error: undefined function "' . $name . '"';
                }
                // REFCORR91 (#2339, #2342 j7-01, j7-04): exact live function
                // arity (abs=1, min/max>=2) and wording (`arguments` with no
                // space before `(expected -> got)`).
                $minArity = ($name === 'abs') ? 1 : 2;
                if ($argc < $minArity) {
                    return 'run-time error: too few arguments for function "' . $name . '"(' . $minArity . ' -> ' . $argc . ')';
                }
                if ($name === 'abs' && $argc > 1) {
                    return 'run-time error: too many arguments for function "abs"(1 -> ' . $argc . ')';
                }
                if (count($stack) < $argc) {
                    return 'run-time error: too few arguments for function "' . $name . '"(' . $argc . ' -> ' . count($stack) . ')';
                }
                $args = array();
                for ($k = 0; $k < $argc; $k++) {
                    array_unshift($args, array_pop($stack));
                }
                if ($name === 'abs') {
                    $stack[] = abs($args[0]);
                } elseif ($name === 'min') {
                    // REFCORR102 (#131): cast min()/max() result to float so
                    // min(null, -1) -> 0 while max(false, -1) -> -1 on live.
                    $stack[] = (float) min($args);
                } else {
                    $stack[] = (float) max($args);
                }
                continue;
            }
            $arity = $tok['arity'];
            if (count($stack) < $arity) {
                return 'run-time error: too few parameters for operator "' . $tok['sym'] . '" (' . $arity . ' -> ' . count($stack) . ')';
            }
            if ($arity === 1) {
                $a = array_pop($stack);
                if ($a === null) {
                    // REFCORR285 (#807): live propagates null through unary
                    // operators (!, +, -) rather than coercing to 1/0.
                    $stack[] = null;
                    continue;
                }
                switch ($tok['code']) {
                    case 'u+': $stack[] = 0 + $a; break;
                    // REFCORR290 (#832): compute unary `-` as `0 - $a` so `-0`,
                    // `-0.0`, and `-(0 * -1)` produce `+0.0` (`0`) on live Wikidot.
                    case 'u-': $stack[] = 0 - $a; break;
                    // REFCORR91 (#2342 j7-13): unary `!` returns 1/0 on live Wikidot.
                    case 'u!': $stack[] = $a ? 0 : 1; break;
                }
                continue;
            }
            $b = array_pop($stack);
            $a = array_pop($stack);
            switch ($tok['code']) {
                case '+':  $stack[] = $a + $b; break;
                case '-':  $stack[] = $a - $b; break;
                case '*':  $stack[] = $a * $b; break;
                case '/':
                    // REFCORR285 (#807): live only raises division-by-zero for
                    // numeric 0/0.0; non-numeric falsy divisors (null, false)
                    // return false instead of a run-time error.
                    if ($b === null || $b === false) {
                        $stack[] = false;
                        break;
                    }
                    if ((float) $b == 0.0) {
                        return 'run-time error: division by zero';
                    }
                    $stack[] = $a / $b;
                    break;
                case '%':
                    // REFCORR91 (#2342 j7-09, j7-10) + REFCORR95 (#2526): live
                    // checks `$b == 0` before integer coercion, so `5 % 0` raises
                    // `rest-division by zero` while `5 % 0.5` yields `false`.
                    // REFCORR285 (#807): non-numeric falsy divisors (null, false)
                    // return false instead of rest-division by zero.
                    if ($b === null || $b === false) {
                        $stack[] = false;
                        break;
                    }
                    if ((float) $b == 0.0) {
                        return 'run-time error: rest-division by zero';
                    }
                    $ib = (int) $b;
                    if ($ib === 0) {
                        $stack[] = false;
                    } else {
                        $stack[] = (int) $a % $ib;
                    }
                    break;
                case '^':  $stack[] = pow($a, $b); break;
                case '==': $stack[] = ($a == $b); break;
                case '!=': $stack[] = ($a != $b); break;
                case '<':  $stack[] = ($a < $b); break;
                case '>':  $stack[] = ($a > $b); break;
                case '<=': $stack[] = ($a <= $b); break;
                case '>=': $stack[] = ($a >= $b); break;
                case '&&': $stack[] = ($a && $b); break;
                case '||': $stack[] = ($a || $b); break;
            }
        }
        if (count($stack) === 0) {
            return array(false, false);
        }
        if (count($stack) > 1) {
            return 'run-time error: too many values in the stack';
        }
        return array($stack[0], true);
    }
}

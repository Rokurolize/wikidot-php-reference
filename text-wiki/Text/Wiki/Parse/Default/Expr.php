<?php
/**
 * REFCORR89: Live-Wikidot parity [[#expr]] / [[#ifexpr]] expression evaluator.
 *
 * Models Wikidot's PHP shunting-yard / RPN evaluator (`evalMath`):
 * - Space/tab-only tokenizer whitespace (newlines, VT, FF are syntax errors)
 * - Decimal literals with leading or trailing dot (`.5`, `5.`), no scientific/hex/underscore
 * - Operators: `||`, `&&`, `==`, `!=`, `<`, `>`, `<=`, `>=`, `+`, `-`, `*`, `/`, `%`,
 *   right-associative `^`, unary `+`/`-`/`!` binding tighter than `^`
 * - Implicit multiplication before `(` (`2(3)`, `(2)(3)`)
 * - Case-sensitive functions (`abs`, `min`, `max`, parens required) and constants (`true`, `false`, `PI`)
 * - Exact `syntax error near \`...\``, `parser error: ...`, and `run-time error: ...` diagnostics
 * - Unified single-pass left-to-right expansion with `[[#if]]` and `[[#ifexpr]]` runs in
 *   `Iftags::evalHashIf()` before `Comment`, so `Expr::parse()` is a no-op when invoked later.
 */

class Text_Wiki_Parse_Expr extends Text_Wiki_Parse {

    public $regex = '/\[\[#expr[ \t](.*?)\]\]/s';

    function parse()
    {
        // Unified single-pass [[#if]] / [[#ifexpr]] / [[#expr]] expansion
        // runs in Iftags::evalHashIf() before Comment.
    }

    function process($matches)
    {
        return self::evaluate(rtrim($matches[1], " \t"));
    }

    /** Public entry point shared with the Ifexpr rule. */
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
        if (is_bool($val)) {
            return $val ? 'true' : 'false';
        }
        if (is_float($val) && is_infinite($val)) {
            return $val > 0 ? 'INF' : '-INF';
        }
        return (string) $val;
    }

    /**
     * Evaluate a condition for [[#ifexpr]].
     * Returns array($errorString, null) on error, or array($val, (bool)$truth).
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
        return array($val, (bool) $val);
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
        $prevKind = null; // null, 'val', 'op', 'lparen', 'comma', 'func'
        $count = count($tokens);

        for ($i = 0; $i < $count; $i++) {
            $tok = $tokens[$i];
            $kind = $tok[0];
            $val = $tok[1];

            if ($kind === 'num') {
                $output[] = array('type' => 'num', 'val' => $val);
                $prevKind = 'val';
                continue;
            }
            if ($kind === 'const') {
                $output[] = array('type' => 'const', 'name' => $val);
                $prevKind = 'val';
                continue;
            }
            if ($kind === 'func') {
                $opStack[] = array('type' => 'func', 'name' => $val, 'argc' => 0);
                $prevKind = 'func';
                continue;
            }
            if ($val === '(') {
                if ($prevKind === 'val') {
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
                    return 'parser error: unexpected token `,`';
                }
                $sCount = count($opStack);
                if ($sCount >= 2 && $opStack[$sCount - 2]['type'] === 'func') {
                    $opStack[$sCount - 2]['argc']++;
                }
                $prevKind = 'comma';
                continue;
            }
            if ($val === ')') {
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
                $prevKind = 'val';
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
                if (count($stack) < $argc) {
                    return 'run-time error: too few parameters for function "' . $name . '" (' . $argc . ' -> ' . count($stack) . ')';
                }
                $args = array();
                for ($k = 0; $k < $argc; $k++) {
                    array_unshift($args, array_pop($stack));
                }
                if ($name === 'abs') {
                    if ($argc !== 1) {
                        return 'run-time error: too few parameters for function "abs" (1 -> ' . $argc . ')';
                    }
                    $stack[] = abs($args[0]);
                } elseif ($name === 'min') {
                    if ($argc < 1) {
                        return 'run-time error: too few parameters for function "min" (1 -> 0)';
                    }
                    $stack[] = min($args);
                } else {
                    if ($argc < 1) {
                        return 'run-time error: too few parameters for function "max" (1 -> 0)';
                    }
                    $stack[] = max($args);
                }
                continue;
            }
            $arity = $tok['arity'];
            if (count($stack) < $arity) {
                return 'run-time error: too few parameters for operator "' . $tok['sym'] . '" (' . $arity . ' -> ' . count($stack) . ')';
            }
            if ($arity === 1) {
                $a = array_pop($stack);
                switch ($tok['code']) {
                    case 'u+': $stack[] = +$a; break;
                    case 'u-': $stack[] = -$a; break;
                    case 'u!': $stack[] = !$a; break;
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
                    if ((float) $b == 0.0) {
                        return 'run-time error: division by zero';
                    }
                    $stack[] = $a / $b;
                    break;
                case '%':
                    if ((float) $b == 0.0) {
                        return 'run-time error: division by zero';
                    }
                    $stack[] = fmod((float) $a, (float) $b);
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

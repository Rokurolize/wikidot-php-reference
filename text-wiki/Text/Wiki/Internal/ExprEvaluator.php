<?php
/**
 * The expression language of [[#expr]] and [[#ifexpr]].
 *
 * Like live, it turns the expression into reverse Polish notation and then
 * runs that. An error is thrown as a RuntimeException with live's message.
 * Two numbers, or a number and a bracket, are multiplied where one side of
 * the seam is a bracket: 2(3), (2)3 and (2)(3).
 */
class Text_Wiki_Internal_ExprEvaluator
{
    // Operators of precedence 6 and up take their right side first.
    private const PRECEDENCE = array(
        '||' => 1, '&&' => 2,
        '==' => 3, '!=' => 3, '<' => 3, '>' => 3, '<=' => 3, '>=' => 3,
        '+' => 4, '-' => 4, '*' => 5, '/' => 5, '%' => 5, '^' => 6,
        'unary +' => 7, 'unary -' => 7, 'unary !' => 7,
    );

    // The fewest arguments of each function. abs() takes no more than that.
    private const FUNCTIONS = array('abs' => 1, 'min' => 2, 'max' => 2);

    /**
     * The value of an expression. An empty one is null.
     */
    public static function value($expression)
    {
        return self::run(self::toRpn(self::tokenize($expression)));
    }

    /**
     * The text live prints for a value: numbers have 12 digits, null has none.
     */
    public static function format($value)
    {
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        $precision = ini_set('precision', '12');
        $text = (string) $value;
        ini_set('precision', $precision);
        return $text;
    }

    private static function tokenize($text)
    {
        $tokens = array();
        $text = rtrim($text, ' ');
        for ($at = 0; $at < strlen($text); $at += strlen($m[0])) {
            if (!preg_match('~\G *(?:(?<number>\d+\.?\d*|\.\d+)|(?<operator>&&|\|\||[=!<>]=|[-+*/%^<>!(),])|(?<function>[a-z_]\w*)(?= *\()|(?<constant>[a-z_]\w*))~i', $text, $m, PREG_UNMATCHED_AS_NULL, $at)) {
                throw new RuntimeException('syntax error near `' . substr(ltrim(substr($text, $at), ' '), 0, 10) . '`');
            }
            foreach (array('number', 'operator', 'function', 'constant') as $kind) {
                if (isset($m[$kind])) {
                    $tokens[] = array($kind, $m[$kind]);
                }
            }
        }
        return $tokens;
    }

    private static function toRpn($tokens)
    {
        $output = array();
        $stack = array();
        $last = null;

        foreach ($tokens as $i => list($kind, $text)) {
            $afterValue = in_array($last, array('number', 'constant', ')'), true);

            if ($kind === 'number') {
                if ($last === ')') {
                    self::pushOperator('*', $stack, $output);
                }
                $output[] = array('number', (float) $text);
            } elseif ($kind === 'constant') {
                $output[] = array('constant', $text);
            } elseif ($kind === 'function') {
                // The third part counts the arguments. The bracket is the next token.
                $isEmpty = ($tokens[$i + 2] ?? null) === array('operator', ')');
                $stack[] = array('function', $text, $isEmpty ? 0 : 1);
            } elseif ($text === '(') {
                if ($afterValue) {
                    self::pushOperator('*', $stack, $output);
                }
                $stack[] = array('(', '(');
            } elseif ($text === ',' || $text === ')') {
                while ($stack && end($stack)[0] !== '(') {
                    $output[] = array_pop($stack);
                }
                if (!$stack) {
                    throw new RuntimeException($text === ','
                        ? 'parser error: missing token `(` or misplaced token `,`'
                        : 'parser error: unexpected token `)`');
                }
                $call = count($stack) - 2;
                $isCall = ($stack[$call][0] ?? null) === 'function';
                if ($text === ',' && $isCall) {
                    $stack[$call][2]++;
                }
                if ($text === ')') {
                    array_pop($stack);
                    if ($isCall) {
                        $output[] = array_pop($stack);
                    }
                }
            } else {
                $unary = $text === '!' || (($text === '+' || $text === '-') && !$afterValue);
                self::pushOperator($unary ? "unary $text" : $text, $stack, $output);
            }
            $last = $kind === 'operator' ? $text : $kind;
        }

        while ($stack) {
            $output[] = $top = array_pop($stack);
            if ($top[0] === '(') {
                throw new RuntimeException('parser error: incorrect nesting of `(` and `)`');
            }
        }
        return $output;
    }

    private static function pushOperator($operator, &$stack, &$output)
    {
        $level = self::PRECEDENCE[$operator];
        while ($stack && end($stack)[0] === 'operator') {
            $top = self::PRECEDENCE[end($stack)[1]];
            if ($top < $level || ($top === $level && $level >= 6)) {
                break;
            }
            $output[] = array_pop($stack);
        }
        $stack[] = array('operator', $operator);
    }

    private static function run($rpn)
    {
        $stack = array();
        foreach ($rpn as $token) {
            list($kind, $text) = $token;
            if ($kind === 'number') {
                $stack[] = $text;
            } elseif ($kind === 'constant') {
                $stack[] = self::constant($text);
            } elseif ($kind === 'function') {
                $stack[] = self::call($text, $token[2], $stack);
            } else {
                $unary = strncmp($text, 'unary ', 6) === 0;
                $symbol = $unary ? substr($text, 6) : $text;
                $needed = $unary ? 1 : 2;
                if (count($stack) < $needed) {
                    throw new RuntimeException("run-time error: too few parameters for operator \"$symbol\" ($needed -> " . count($stack) . ')');
                }
                $b = array_pop($stack);
                $stack[] = $unary ? self::unary($symbol, $b) : self::binary($symbol, array_pop($stack), $b);
            }
        }
        if (count($stack) > 1) {
            throw new RuntimeException('run-time error: too many values in the stack');
        }
        return $stack[0] ?? null;
    }

    private static function constant($name)
    {
        switch (true) {
            case $name === 'true': return true;
            case $name === 'false': return false;
            case $name === 'PI': return M_PI;
            case strtolower($name) === 'null': return null;
        }
        throw new RuntimeException("run-time error: undefined constant \"$name\"");
    }

    private static function call($name, $count, &$stack)
    {
        $least = self::FUNCTIONS[$name] ?? null;
        if ($least === null) {
            throw new RuntimeException("run-time error: undefined function \"$name\"");
        }
        if ($count < $least || ($name === 'abs' && $count > 1)) {
            throw new RuntimeException('run-time error: too ' . ($count < $least ? 'few' : 'many') . " arguments for function \"$name\"($least -> $count)");
        }
        // An argument left empty takes a value from in front of the call, or is null.
        $arguments = array();
        while ($count-- > 0) {
            array_unshift($arguments, array_pop($stack));
        }
        return $name === 'abs' ? abs($arguments[0]) : (float) $name($arguments);
    }

    private static function unary($symbol, $a)
    {
        // Null stays null.
        return $a === null ? null : match ($symbol) {
            '+' => 0 + $a,
            '-' => 0 - $a,
            '!' => $a ? 0 : 1,
        };
    }

    private static function binary($symbol, $a, $b)
    {
        switch ($symbol) {
            case '+': return $a + $b;
            case '-': return $a - $b;
            case '*': return $a * $b;
            case '^': return pow($a, $b);
            case '==': return $a == $b;
            case '!=': return $a != $b;
            case '<': return $a < $b;
            case '>': return $a > $b;
            case '<=': return $a <= $b;
            case '>=': return $a >= $b;
            case '&&': return $a && $b;
            case '||': return $a || $b;
        }
        // Only the number zero is an error. Dividing by null, false or a remainder below one gives false.
        if ($b === 0.0 || $b === -0.0 || $b === 0) {
            throw new RuntimeException('run-time error: ' . ($symbol === '%' ? 'rest-' : '') . 'division by zero');
        }
        if ($symbol === '/') {
            return $b ? $a / $b : false;
        }
        return (int) $b ? (int) $a % (int) $b : false;
    }
}

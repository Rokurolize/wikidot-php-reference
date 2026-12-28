<?php
/**
 * The parser functions [[#if a | b | c]], [[#ifexpr a | b | c]] and [[#expr a]].
 *
 * One pass from left to right, before Iftags and Comment. Each ends at the
 * first "]]", and a name with a capital letter prints nothing.
 */
require_once __DIR__ . '/../../Internal/ExprEvaluator.php';

class Text_Wiki_Parse_Expr extends Text_Wiki_Parse {

    public $regex = '/\[\[#(ifexpr|expr|if) (.*?)\]\]/si';

    function process($matches)
    {
        list(, $name, $text) = $matches;
        if ($name === 'if' || $name === 'ifexpr') {
            $parts = explode(' | ', $text);
            $parts[] = rtrim(array_pop($parts), ' ');
            $parts += array('', '', '');
        }

        try {
            switch ($name) {
                case 'expr':
                    return Text_Wiki_Internal_ExprEvaluator::format(Text_Wiki_Internal_ExprEvaluator::value(rtrim($text)));
                case 'ifexpr':
                    return Text_Wiki_Internal_ExprEvaluator::value(rtrim($parts[0])) != 0 ? $parts[1] : $parts[2];
                case 'if':
                    return in_array($parts[0], array('', '0', 'null', 'false'), true) ? $parts[2] : $parts[1];
            }
        } catch (RuntimeException $error) {
            return $error->getMessage();
        }
        return '';
    }
}

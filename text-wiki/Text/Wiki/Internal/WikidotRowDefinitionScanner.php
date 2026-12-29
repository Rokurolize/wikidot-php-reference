<?php

/**
 * Shared mechanics for the line and tag scanners used by table-like rules.
 * Rule callbacks retain ownership of all syntax and token policies.
 */
class Text_Wiki_Internal_WikidotRowDefinitionScanner
{
    public static function rowLines($text)
    {
        return explode("\n", $text);
    }

    public static function cellValues($row)
    {
        return array_slice(explode('||', $row), 1, -1);
    }

    public static function definitions($text, $callback)
    {
        $matches = array();
        preg_match_all('/^: (.*)? : (.*)?$/Ums', $text, $matches, PREG_SET_ORDER);
        $return = '';
        foreach ($matches as $match) {
            $return .= $callback($match);
        }
        return $return;
    }
}

<?php
require_once __DIR__ . '/../../Internal/WikidotLineBoundaryPolicy.php';

/**
 * Finds single newlines, which become line breaks. Blank lines are left for Paragraph.
 *
 * @category Text
 * @package Text_Wiki
 * @author Paul M. Jones <pmjones@php.net>
 * @license LGPL
 */
class Text_Wiki_Parse_Newline extends Text_Wiki_Parse {

    public $regex;

    function __construct(&$obj)
    {
        parent::__construct($obj);
        $this->regex = wikidotLineBoundarySingleNewlinePattern();
    }

    /**
     * Linear equivalent of the single-newline regex; token order is the
     * same left-to-right order as preg_replace_callback().
     */
    function parse()
    {
        $source = $this->wiki->source;
        $length = strlen($source);
        $out = '';
        $copyFrom = 0;
        $pos = 0;
        while (($pos = strpos($source, "\n", $pos)) !== false) {
            if ($pos > 0 && $source[$pos - 1] !== "\n" && ($pos + 1 === $length || $source[$pos + 1] !== "\n")) {
                $out .= substr($source, $copyFrom, $pos - $copyFrom);
                $out .= $this->wiki->addToken($this->rule, array());
                $copyFrom = $pos + 1;
            }
            $pos++;
        }
        $this->wiki->source = $out . substr($source, $copyFrom);
    }

    function process($matches)
    {
        return $matches[1] . $this->wiki->addToken($this->rule, array());
    }
}

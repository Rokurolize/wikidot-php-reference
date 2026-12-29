<?php
require_once __DIR__ . '/../../Internal/WikidotLineBoundaryPolicy.php';

/**
 * Removes all remaining newlines. The renderers write their own.
 *
 * @category Text
 * @package Text_Wiki
 * @author Paul M. Jones <pmjones@php.net>
 * @license LGPL
 */
class Text_Wiki_Parse_Tighten extends Text_Wiki_Parse {

    function parse()
    {
        $this->wiki->source = wikidotLineBoundaryRemoveNewlines($this->wiki->source);
    }
}

<?php
require_once __DIR__ . '/../../Internal/TableadvHelper.php';
require_once __DIR__ . '/../../Internal/WikidotRecursiveScanner.php';

/**
 *
 * Parses for advanced table.
 *
 * @category Text
 * @package Text_Wiki
 * @author Paul M. Jones <pmjones@php.net>
 * @author Michal Frackowiak
 * @license LGPL
 *
 */

/**
 * REFCORR358: match the table, then its rows, then the cells of each row.
 * Each pass sees the remaining literal syntax after the previous pass.
 */
class Text_Wiki_Parse_Tableadv extends Text_Wiki_Parse {

    // The table head can extend past an earlier ]] only after whitespace.
    // Like the original recursive grammar, require a first row and cell and
    // a complete final cell/row/table tail. Intermediate boundaries can be
    // swallowed by a lazy cell body, so do not commit to them in this pass.
    private const TABLE = array(
        'open_prefix' => '[[table',
        'open_regex' => '~
            \G\[\[table(\s.*?)?\]\]\s*
            \[\[row(?:\s[^\]]*)?\]\]\s*\[\[h?cell(?:\s[^\]]*)?\]\]
        ~six',
        'close_needle' => '[[/table]]',
        'close_regex' => '~\G\[\[/h?cell\]\]\s*\[\[/row\]\]\s*\[\[/table\]\]~i',
    );

    // A row can likewise absorb apparent cell closures until a row
    // closer follows. Only the last pass splits at every cell closer.
    private const ROW = '~
        \s*\[\[row(\s[^\]]*)?\]\]\s*
        (\[\[h?cell(?:\s[^\]]*)?\]\].*?\[\[/h?cell\]\]\s*)
        \[\[/row\]\]\n?
    ~six';

    private const CELL = '~
        \s*\[\[h?cell(\s[^\]]*)?\]\](.*?)\[\[/(h?cell)\]\]\n?
    ~six';

    function parse()
    {
        $this->wiki->source = $this->tables($this->wiki->source, false);
    }

    private function tables($text, $inside)
    {
        return Text_Wiki_Internal_WikidotRecursiveScanner::scanPaired(
            $text,
            self::TABLE,
            function ($m, $offset) use ($text, $inside) {
                list($full, $head) = $m;
                $attrs = $this->buildAttrs($head, 'table');

                // Include the first and last row/cell tags in the next pass.
                // Resolve complete inner tables before splitting outer rows.
                $body = substr($full, strlen('[[table]]') + strlen($head), -strlen('[[/table]]'));
                $nested = $this->tables(trim($body), true);
                $rows = preg_replace_callback(self::ROW, array($this, 'row'), $nested);
                $result = $this->wiki->addToken($this->rule, array('type' => 'start', 'attrs' => $attrs))
                    . $rows . $this->wiki->addToken($this->rule, array('type' => 'end'));
                if ($inside) {
                    return "\n\n" . $result . "\n\n";
                }
                return Text_Wiki_Internal_TableadvHelper::applyOuterBoundary($result, $full, $text, $offset);
            },
            true
        );
    }

    private function row($m)
    {
        $attrs = $this->buildAttrs($m[1], 'row');
        $cells = preg_replace_callback(self::CELL, array($this, 'cell'), trim($m[2]));
        return $this->wiki->addToken($this->rule, array('type' => 'rowStart', 'attrs' => $attrs))
            . $cells . $this->wiki->addToken($this->rule, array('type' => 'rowEnd'));
    }

    private function cell($m)
    {
        $attrs = $this->buildAttrs($m[1], 'cell');
        // REFCORR3: only a lowercase header closer produces a th.
        $header = $m[3] === 'hcell';
        // A multi-paragraph body keeps the original edge whitespace,
        // including indentation around a nested table (cf13).
        $content = strpos($m[2], "\n\n") === false ? trim($m[2]) : "\n\n" . $m[2] . "\n\n";
        return $this->wiki->addToken($this->rule, array('type' => 'cellStart', 'header' => $header, 'attrs' => $attrs))
            . $content . $this->wiki->addToken($this->rule, array('type' => 'cellEnd', 'header' => $header));
    }

    private function buildAttrs($text, $owner)
    {
        return Text_Wiki_Internal_TableadvHelper::buildAttrs($this->getAttrs(trim($text)), $owner);
    }
}

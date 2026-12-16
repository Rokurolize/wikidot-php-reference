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
        $this->releaseNestedCellSuppression();
    }

    private function tables($text, $inside)
    {
        return Text_Wiki_Internal_WikidotRecursiveScanner::scanPaired(
            $text,
            self::TABLE,
            function ($m, $offset) use ($text, $inside) {
                list($full, $head) = $m;
                if (!$inside) {
                    $this->clearPrecedingScoredAnchor($text, $offset);
                }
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

    private function releaseNestedCellSuppression()
    {
        $source = $this->wiki->source;
        $delim = $this->wiki->delim;
        if (strpos($source, $delim) === false) {
            return;
        }
        $d = preg_quote($delim, '/');
        if (!preg_match_all('/' . $d . '(\d+)' . $d . '/', $source, $tm, PREG_OFFSET_CAPTURE)) {
            return;
        }
        $count = count($tm[0]);
        $cellStack = array();
        for ($i = 0; $i < $count; $i++) {
            $tid = (int) $tm[1][$i][0];
            $tokOff = $tm[0][$i][1];
            $tokEnd = $tokOff + strlen($tm[0][$i][0]);
            $tok = isset($this->wiki->tokens[$tid]) ? $this->wiki->tokens[$tid] : null;
            if ($tok === null || $tok[0] !== $this->rule) {
                continue;
            }
            $type = isset($tok[1]['type']) ? $tok[1]['type'] : '';
            if ($type === 'cellStart') {
                $cellStack[] = array(
                    'content_start' => $tokEnd,
                    'table_depth' => 0,
                    'last_nested_end' => -1,
                );
            } elseif ($type === 'cellEnd' && !empty($cellStack)) {
                $frame = array_pop($cellStack);
                if ($frame['last_nested_end'] >= 0) {
                    $this->releaseGapSuppression($source, $frame['last_nested_end'], $tokOff, $d, true);
                }
            } elseif ($type === 'start' && !empty($cellStack)) {
                $topIdx = count($cellStack) - 1;
                if ($cellStack[$topIdx]['table_depth'] === 0) {
                    $segStart = ($cellStack[$topIdx]['last_nested_end'] >= 0)
                        ? $cellStack[$topIdx]['last_nested_end']
                        : $cellStack[$topIdx]['content_start'];
                    $this->releaseGapSuppression($source, $segStart, $tokOff, $d, false);
                }
                $cellStack[$topIdx]['table_depth']++;
            } elseif ($type === 'end' && !empty($cellStack)) {
                $topIdx = count($cellStack) - 1;
                if ($cellStack[$topIdx]['table_depth'] > 0) {
                    $cellStack[$topIdx]['table_depth']--;
                    if ($cellStack[$topIdx]['table_depth'] === 0) {
                        $cellStack[$topIdx]['last_nested_end'] = $tokEnd;
                    }
                }
            }
        }
    }

    private function releaseGapSuppression($source, $start, $end, $d, $skipResidual)
    {
        if ($start >= $end) {
            return;
        }
        $span = substr($source, $start, $end - $start);
        $trim = trim($span);
        if ($trim === '' || strpos($trim, "\n\n") !== false
            || ($skipResidual && preg_match('~\[\[/(?:h)?cell\]\]\s*\[\[/row\]\]\s*\z~i', $trim) === 1)
            || $this->spanHasBlockToken($span, $d)) {
            return;
        }
        // REFCORR274 and REFCORR278: nested tables already supply the
        // paragraph boundaries. Release suppression on adjacent scored
        // inline elements without changing the surrounding text.
        if (!empty($this->wiki->vars['scored_anchors']) && is_array($this->wiki->vars['scored_anchors'])) {
            foreach ($this->wiki->vars['scored_anchors'] as $saEnd => $saStart) {
                if ($saEnd !== '' && substr($trim, -strlen($saEnd)) === $saEnd) {
                    unset($this->wiki->vars['scored_anchors'][$saEnd]);
                    break;
                }
            }
        }
        $d = preg_quote($this->wiki->delim, '/');
        if (preg_match('/^' . $d . '(\d+)' . $d . '.*' . $d . '(\d+)' . $d . '\z/s', $trim, $sm) === 1) {
            $sTok = isset($this->wiki->tokens[(int)$sm[1]]) ? $this->wiki->tokens[(int)$sm[1]] : null;
            $eTok = isset($this->wiki->tokens[(int)$sm[2]]) ? $this->wiki->tokens[(int)$sm[2]] : null;
            if ($sTok !== null && $eTok !== null
                && $sTok[0] === 'Span' && !empty($sTok[1]['scored'])
                && $eTok[0] === 'Span' && !empty($eTok[1]['scored'])) {
                unset($this->wiki->tokens[(int)$sm[1]][1]['scored']);
                unset($this->wiki->tokens[(int)$sm[2]][1]['scored']);
            }
        }
    }

    private function spanHasBlockToken($span, $d)
    {
        if (strpos($span, $this->wiki->delim) === false) {
            return false;
        }
        if (preg_match_all('/' . $d . '(\d+)' . $d . '/', $span, $m)) {
            foreach ($m[1] as $tid) {
                $t = isset($this->wiki->tokens[(int) $tid]) ? $this->wiki->tokens[(int) $tid] : null;
                if ($t !== null && in_array($t[0], array($this->rule, 'List', 'Div', 'Blockquote', 'Heading', 'Note', 'Collapsible', 'Tabview', 'Code', 'Math'), true)) {
                    return true;
                }
            }
        }
        return false;
    }

    private function clearPrecedingScoredAnchor($source, $offset)
    {
        if ($offset <= 0 || empty($this->wiki->vars['scored_anchors']) || !is_array($this->wiki->vars['scored_anchors'])) {
            return;
        }
        $before = rtrim(substr($source, 0, $offset), "\n");
        if ($before === '') {
            return;
        }
        $d = preg_quote($this->wiki->delim, '/');
        foreach ($this->wiki->vars['scored_anchors'] as $endTok => $startTok) {
            $endLen = strlen($endTok);
            if ($endLen > 0 && substr($before, -$endLen) === $endTok) {
                // REFCORR300 (#871): when the scored [[a_]] is the very first item
                // inside a `>` blockquote right before `> [[table]]`, live Wikidot
                // keeps `<a>` bare (no `<p>` wrapper) inside `<blockquote>`.
                $startPos = ($startTok !== '') ? strrpos($before, $startTok) : false;
                if ($startPos !== false
                    && preg_match('/' . $d . '(\d+)' . $d . '\n\n\z/', substr($before, 0, $startPos), $bm) === 1
                    && isset($this->wiki->tokens[(int)$bm[1]])
                    && $this->wiki->tokens[(int)$bm[1]][0] === 'Blockquote'
                    && isset($this->wiki->tokens[(int)$bm[1]][1]['type'])
                    && $this->wiki->tokens[(int)$bm[1]][1]['type'] === 'start') {
                    break;
                }
                unset($this->wiki->vars['scored_anchors'][$endTok]);
                break;
            }
        }
    }

    private function buildAttrs($text, $owner)
    {
        return Text_Wiki_Internal_TableadvHelper::buildAttrs(
            $this->getAttrs(trim($text)),
            $owner
        );
    }
}

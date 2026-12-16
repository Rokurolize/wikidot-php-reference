<?php
require_once __DIR__ . '/../../Internal/TableadvHelper.php';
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
 * Advanced table block rule, corrected against live Wikidot behavior.
 *
 * An advanced table is a [[table ...]] block whose body is a run of
 * [[row ...]] blocks and each row's body is a run of [[cell ...]] or
 * [[hcell ...]] blocks. Whitespace between the blocks is discarded. A table
 * with no row, a row with no cell, or any non-row or non-cell text in those
 * bodies is not a table at all and stays literal. The closer name decides
 * whether a cell renders as a header cell, but only the exact lower-case
 * [[/hcell]] does: [[cell]]X[[/HCELL]] is a plain cell on live (REFCORR3
 * C-SUSPECT-LISTTABLE-2). Attribute heads tolerate a quoted ]] on a
 * table, while row and cell heads use the plain token grammar. Nested tables
 * are handled recursively before the enclosing rows and cells are split.
 *
 * REFCORR35: a terminal doubled quote in a table head (`style="a;""`) is
 * salvaged on live as a quoted value plus one literal quote inside that
 * value; it is not an unbalanced opener that may consume a quote from a
 * later block. The doubled-quote alternative is tried first so the head
 * ends at the real `]]`. REFCORR35 also keeps line breaks inside attribute
 * values as whitespace for normalizeValue() instead of deleting them as
 * control bytes: live serializes a newline in a style value as one space.
 */
class Text_Wiki_Parse_Tableadv extends Text_Wiki_Parse {

    public $regex = '~\[\[table((?:"[^"]*""|"[^"]*"|[^\]])*)\]\]((?:(?R)|.)*?)\[\[/table\]\]~si';
    private $nestedDepth = 0;

    function process($matches, $allowNestedScan = true) {
        $head = $matches[1];
        $body = $matches[2];
        // REFCORR90 (#2296): live requires either an empty head or leading
        // ASCII whitespace after `[[table`; non-space and Unicode suffixes
        // (U+200B, U+3000, U+FEFF, U+200E, U+00A0, `tablefoo`) reject the
        // table and stay literal. Checking in process() keeps the recursive
        // (?R) head grammar intact for REFCORR24 nested quoted-head tables.
        if ($head !== '' && !preg_match('/^\s/', $head)) {
            return $this->rejectOuterOrFallback($matches, $allowNestedScan);
        }
        // REFCORR85 / REFCORR97 (#2617): two adjacent or horizontally-spaced
        // plain [[table]] openers are not a nested
        // table. Live keeps the FIRST opener literal, opens the table on the
        // SECOND, parses its row/cell, closes on the first [[/table]] and
        // leaves the second closer literal. The seam may also contain a
        // single newline (live ftml pin newline-duplicate-openers-last-opens:
        // whitespace run with at most one LF); two-newline seams stay literal.
        // REFCORR340: attributed inner openers demote too, via the shared
        // seam invariant in TableadvHelper::isConsecutiveOpenerSeam()
        // (also used by TableadvHelper::scanBlock()). Once triggered, the
        // loop below consumes any run of consecutive plain or attributed
        // openers, demoting all but the last. The method_exists fallback
        // mirrors the shared regexes for frozen before-render replays that
        // pair this file with a pre-REFCORR340 Helper snapshot.
        $isSeam = method_exists('Text_Wiki_Internal_TableadvHelper', 'isConsecutiveOpenerSeam')
            ? Text_Wiki_Internal_TableadvHelper::isConsecutiveOpenerSeam($head, $body)
            : (($head === '' && preg_match('/^[ \t]*(?:\n[ \t]*)?\[\[table\]\]/i', $body) === 1)
                || preg_match('/^(?:[ \t]*\n[ \t]*)?\[\[table\s(?:"[^"]*""|"[^"]*"|[^\]])*\]\]/i', $body) === 1);
        if ($allowNestedScan && $isSeam) {
            $closerLen = strlen('[[/table]]');
            $opener = substr($matches[0], 0, strlen($matches[0]) - strlen($body) - $closerLen);
            $closer = substr($matches[0], -$closerLen);
            // REFCORR202 (#470): consume all consecutive leading plain
            // [[table]] openers separated by horizontal spaces or at most one
            // newline so 3+ openers stay in one leading paragraph and the last
            // opener parses the inner table (REFCORR340: attributed too).
            $prefix = $opener;
            $rest = $body;
            $lastSeam = '';
            $openerRunRe = '/^([ \t]*(?:\n[ \t]*)*)(\[\[table(?:\s(?:"[^"]*""|"[^"]*"|[^\]])*)?\]\])/i';
            while (preg_match($openerRunRe, $rest, $dm)) {
                $nextRest = substr($rest, strlen($dm[0]));
                if (preg_match($openerRunRe, $nextRest)) {
                    $prefix .= $dm[1] . $dm[2];
                    $rest = $nextRest;
                } else {
                    $lastSeam = $dm[1];
                    $rest = substr($rest, strlen($dm[1]));
                    break;
                }
            }
            $trimmedBody = $rest;
            $inner = $this->_scanTableadv($trimmedBody);
            if ($inner === $trimmedBody) {
                if (stripos($trimmedBody, '[[/table]]') === false) {
                    $withCloser = $trimmedBody . $closer;
                    $innerWithCloser = $this->_scanTableadv($withCloser);
                    if ($innerWithCloser !== $withCloser) {
                        $sep = ($lastSeam !== '') ? "\n\n" : '';
                        return $prefix . $sep . $innerWithCloser;
                    }
                }
                return $this->rejectOuterOrFallback($matches, $allowNestedScan);
            }
            if ($lastSeam !== '') {
                // REFCORR199 (#461): only separate $closer with "\n\n" when
                // $inner ends directly at the inner table token (no trailing
                // content or newline before the outer [[/table]]).
                $closerSep = (substr($inner, -1) === $this->wiki->delim) ? "\n\n" : '';
                return $prefix . "\n\n" . $inner . $closerSep . $closer;
            }
            return $prefix . $inner . $closer;
        }
        // REFCORR27 C1: comments are invisible to the advanced-table grammar.
        $body = Text_Wiki_Internal_TableadvHelper::stripCommentTokens($body, $this->wiki);

        // REFCORR95 (#2498): when a [[cell]] contains a Blockquote followed by
        // a nested [[table]]...[[/table]] and a trailing native List, live leaves
        // the inner [[table]]/[[row]] literal in cell 1, promotes the inner
        // [[cell]] to a sibling <td> in the outer row, closes the outer table at
        // the inner [[/row]][[/table]], and ejects the trailing List outside.
        if ($allowNestedScan) {
            $promoted = Text_Wiki_Internal_TableadvHelper::tryPromoteNestedTableAfterBlockquote(
                $head,
                $body,
                $this->wiki,
                $this->rule,
                function ($text, $owner) {
                    return $this->buildAttrs($text, $owner);
                }
            );
            if ($promoted !== null) {
                return $promoted;
            }
        }

        // Nested tables are converted to opaque tokens before the enclosing
        // body is split into rows, so inner [[row]] and [[cell]] never leak
        // into the outer row or cell grammar.
        $nestedTableMap = array();
        if ($allowNestedScan) {
            $this->nestedDepth++;
            $body = $this->_scanTableadv($body, true);
            // REFCORR269 (#741): when a nested [[table]]...stray[[/table]]
            // inside an outer cell has no rejected [[table_]] prefix, retry
            // pairing it with a subsequent [[/cell]][[/row]][[/table]] closer.
            if (stripos($body, '[[table') !== false && stripos($body, '[[/table]]') !== false) {
                $body = preg_replace_callback(
                    '~(\[\[table((?:"[^"]*""|"[^"]*"|[^\]])*)\]\])((?:(?!\[\[table(?:\s|\]\])).)*?\[\[/table\]\]\s*\[\[/(?:h)?cell\]\]\s*\[\[/row\]\]\s*)(\[\[/table\]\])~si',
                    function ($m) {
                        $candFull = $m[1] . $m[3] . $m[4];
                        $res = $this->process(array($candFull, $m[2], $m[3]), false);
                        if ($res !== $candFull) {
                            return "
" . $res;
                        }
                        return $m[0];
                    },
                    $body
                );
            }
            $this->nestedDepth--;
            $body = $this->maskParsedNestedTables($body, $nestedTableMap);
        }

        $rowRe = '~\[\[row((?:\s[^\]]*)?)\]\](.*?)\[\[/row\]\]~si';
        preg_match_all($rowRe, $body, $rows, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        if (count($rows) === 0) {
            return $this->rejectOuterOrFallback($matches, $allowNestedScan);
        }
        $cellRe = '~\[\[(cell|hcell)((?:\s[^\]]*)?)\]\](.*?)\[\[/(cell|hcell)\]\]~si';
        // REFCORR251 (#675): when an outer [[row...]] wraps a nested
        // [[row...]][[cell]]...[[/cell]][[/row]] (so $rowRe captured from the
        // outer opener to the first [[/row]] and the body is invalid), unwrap
        // to the inner valid [[row...]]...[[/row]] so the outer [[row...]] and
        // trailing [[/row]] stay in the surrounding gaps for foster-parenting.
        foreach ($rows as $rowIdx => $row) {
            if ($this->isValidRowBody($row[2][0], $cellRe)
                || stripos($row[2][0], '[[row') === false) {
                continue;
            }
            if (preg_match_all('~\[\[row((?:\s[^\]]*)?)\]\]~si', $row[2][0], $innerOpens, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
                $rowEndPos = $row[0][1] + strlen($row[0][0]);
                $rowBodyEnd = $row[2][1] + strlen($row[2][0]);
                foreach ($innerOpens as $io) {
                    $innerStart = $row[2][1] + $io[0][1];
                    $innerBodyStart = $innerStart + strlen($io[0][0]);
                    $innerBody = substr($body, $innerBodyStart, $rowBodyEnd - $innerBodyStart);
                    if ($this->isValidRowBody($innerBody, $cellRe)) {
                        $rows[$rowIdx] = array(
                            0 => array(substr($body, $innerStart, $rowEndPos - $innerStart), $innerStart),
                            1 => array($io[1][0], $row[2][1] + $io[1][1]),
                            2 => array($innerBody, $innerBodyStart),
                        );
                        break;
                    }
                }
            }
        }
        $rawLeadingRows = substr($body, 0, $rows[0][0][1]);
        $leadingRows = $rawLeadingRows;
        if ($allowNestedScan) {
            $leadingRows = preg_replace('~\[\[table(?:\s(?:"[^"]*""|"[^"]*"|[^\]])*)?\]\]~si', '', $leadingRows);
        }
        $hasLeadingBacktrack = false;
        if (trim($leadingRows) !== '') {
            // REFCORR156 (#302): like REFCORR148 (#271), an attributed table
            // opener ($head !== '') can backtrack across `]]` through leading
            // non-matching row blocks (e.g. `[[row_]]...[[/row]]`) when the
            // skipped prefix terminates in `]]`.
            if ($head === '' || substr(rtrim($rawLeadingRows), -2) !== ']]') {
                return $this->rejectOuterOrFallback($matches, $allowNestedScan);
            }
            $hasLeadingBacktrack = true;
        }

        // REFCORR153 (#290): an unclosed [[cell]]/[[hcell]] before [[/row]] can
        // pair across row boundaries with a later [[/cell]]/[[/hcell]] (e.g.
        // inside a following [[row]] containing [[hcell_]]...[[/hcell]]),
        // consuming the intermediate [[/row]]/[[row]] into the cell body and
        // merging those rows into one <tr>.
        $mergedRows = array();
        $rowCount = count($rows);
        for ($i = 0; $i < $rowCount; ) {
            if ($this->isValidRowBody($rows[$i][2][0], $cellRe)) {
                $mergedRows[] = $rows[$i];
                $i++;
                continue;
            }
            $merged = false;
            $startPos = $rows[$i][0][1];
            $bodyStart = $rows[$i][2][1];
            // REFCORR176 (#387): an unclosed [[cell]]/[[hcell]] before [[/row]]
            // can also pair with a later [[/cell]]/[[/hcell]] followed by an
            // unmatched [[/row]] (e.g. crossed [[cell]]...[[/row]][[/table]]
            // [[/cell]][[/row]][[/table]]) before the next [[row]] opener.
            $gapStart = $rows[$i][0][1] + strlen($rows[$i][0][0]);
            $gapLimit = ($i + 1 < $rowCount) ? $rows[$i + 1][0][1] : strlen($body);
            if ($gapLimit > $gapStart
                && preg_match_all('~\[\[/row\]\]~i', substr($body, $gapStart, $gapLimit - $gapStart), $extraCloses, PREG_OFFSET_CAPTURE)) {
                foreach ($extraCloses[0] as $ec) {
                    $bodyEnd = $gapStart + $ec[1];
                    $endPos = $bodyEnd + strlen($ec[0]);
                    $candidateBody = substr($body, $bodyStart, $bodyEnd - $bodyStart);
                    if ($this->isValidRowBody($candidateBody, $cellRe)) {
                        $mergedRows[] = array(
                            0 => array(substr($body, $startPos, $endPos - $startPos), $startPos),
                            1 => $rows[$i][1],
                            2 => array($candidateBody, $bodyStart),
                        );
                        $i++;
                        $merged = true;
                        break;
                    }
                }
            }
            if ($merged) {
                continue;
            }
            for ($j = $i + 1; $j < $rowCount; $j++) {
                $endPos = $rows[$j][0][1] + strlen($rows[$j][0][0]);
                $bodyEnd = $rows[$j][2][1] + strlen($rows[$j][2][0]);
                $candidateBody = substr($body, $bodyStart, $bodyEnd - $bodyStart);
                if ($this->isValidRowBody($candidateBody, $cellRe)) {
                    $mergedRows[] = array(
                        0 => array(substr($body, $startPos, $endPos - $startPos), $startPos),
                        1 => $rows[$i][1],
                        2 => array($candidateBody, $bodyStart),
                    );
                    $i = $j + 1;
                    $merged = true;
                    break;
                }
            }
            if (!$merged) {
                $mergedRows[] = $rows[$i];
                $i++;
            }
        }
        $rows = $mergedRows;

        // REFCORR148 (#271): live's `[[table(\s.*?)?]]` head grammar can
        // backtrack across `]]` through one or more invalid leading `[[row]]`
        // blocks (e.g. scored `[[cell_ ...]]` with no valid `[[cell]]`/`[[hcell]]`)
        // to reach a subsequent valid `[[row]]` when the opener carries leading
        // ASCII whitespace ($head !== ''). Fold the skipped prefix up to its
        // closing `]]` into $head so getAttrs()/buildAttrs() reproduces live's
        // attribute hoisting (e.g. `[[cell_ rowspan="1" class="r1"]]` -> `class="r1"`
        // on `<table>`), while keeping attributeless `[[table]]` literal.
        // REFCORR160 (#320, #326): trailing invalid [[row]] blocks after at
        // least one valid row (e.g. `[[row]][[hcell_]]c[[/hcell]][[/row]]`)
        // still satisfy live's outer table grammar when the final row body ends
        // with `[[/cell]]` or `[[/hcell]]`; peel them off so they stay literal
        // in the trailing gap and get foster-parented before `<table>`.
        // REFCORR251 (#674): as long as the original final row before [[/table]]
        // is valid or ends with [[/cell]]/[[/hcell]], peel all trailing invalid
        // rows (including any preceding empty/non-cell-closer [[row]]...[[/row]]
        // exposed after popping the final row) into the trailing gap.
        $lastRowBody = $rows[count($rows) - 1][2][0];
        $lastRowOk = $this->isValidRowBody($lastRowBody, $cellRe)
            || preg_match('~\[\[/(?:cell|hcell)\]\]\s*\z~i', $lastRowBody) === 1;
        if (!$lastRowOk) {
            return $this->rejectOuterOrFallback($matches, $allowNestedScan);
        }
        while (count($rows) > 1
            && !$this->isValidRowBody($rows[count($rows) - 1][2][0], $cellRe)) {
            array_pop($rows);
        }
        // REFCORR248 (#663): the final remaining row must be valid (trailing
        // empty/non-cell-closer rows fail live's outer table grammar), leading
        // invalid rows before the first valid row require $head !== '' backtrack
        // (REFCORR148 #271), and any interior invalid [[row]]...[[/row]] between
        // valid rows is dropped from $rows so it falls into the inter-row $gap
        // and gets foster-parented before <table> by Stage 2 Tidy.
        // REFCORR251 (#673): never backtrack $head past $firstValidRow; an
        // interior invalid row ending in [[/cell]]/[[/hcell]] on an attributed
        // table stays in the inter-row $gap instead of swallowing valid row 0.
        if (!$this->isValidRowBody($rows[count($rows) - 1][2][0], $cellRe)) {
            return $this->rejectOuterOrFallback($matches, $allowNestedScan);
        }
        $firstValidRow = -1;
        $lastBacktrackInvalidRow = -1;
        foreach ($rows as $rowIdx => $row) {
            if ($this->isValidRowBody($row[2][0], $cellRe)) {
                if ($firstValidRow < 0) {
                    $firstValidRow = $rowIdx;
                }
            } elseif ($firstValidRow < 0) {
                $lastBacktrackInvalidRow = $rowIdx;
            }
        }
        if ($firstValidRow < 0) {
            return $this->rejectOuterOrFallback($matches, $allowNestedScan);
        }
        if ($lastBacktrackInvalidRow >= 0 || $hasLeadingBacktrack) {
            $startRowIdx = ($lastBacktrackInvalidRow >= 0) ? ($lastBacktrackInvalidRow + 1) : 0;
            if ($head === '' || $startRowIdx >= count($rows)) {
                return $this->rejectOuterOrFallback($matches, $allowNestedScan);
            }
            $skippedPrefix = rtrim(substr($body, 0, $rows[$startRowIdx][0][1]));
            if (substr($skippedPrefix, -2) !== ']]') {
                return $this->rejectOuterOrFallback($matches, $allowNestedScan);
            }
            $head = $head . ']]' . substr($skippedPrefix, 0, -2);
            $rows = array_slice($rows, $startRowIdx);
        }
        $validRows = array();
        foreach ($rows as $row) {
            if ($this->isValidRowBody($row[2][0], $cellRe)) {
                $validRows[] = $row;
            }
        }
        $rows = $validRows;
        // REFCORR355: the outer match must include the end of the
        // final row. A rejected tail cannot reserve row or cell IDs.
        $lastRow = $rows[count($rows) - 1][0];
        $gap = substr($body, $lastRow[1] + strlen($lastRow[0]));
        $innerCloseTail = null;
        $afterRows = $this->trailingRowContent($gap, $matches[0], $innerCloseTail);
        if ($afterRows === null) {
            return $this->rejectOuterOrFallback($matches, $allowNestedScan);
        }

        $rowsOut = '';
        $rowCursor = $rows[0][0][1];
        foreach ($rows as $row) {
            $this->appendGap($rowsOut, substr($body, $rowCursor, $row[0][1] - $rowCursor));
            $rowBody = $row[2][0];
            preg_match_all($cellRe, $rowBody, $cells, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
            if (count($cells) === 0) {
                return $this->rejectOuterOrFallback($matches, $allowNestedScan);
            }
            $leadingCells = substr($rowBody, 0, $cells[0][0][1]);
            if (trim($leadingCells) !== '') {
                return $this->rejectOuterOrFallback($matches, $allowNestedScan);
            }
            $cellsOut = '';
            $cellCursor = $cells[0][0][1];
            foreach ($cells as $cell) {
                // REFCORR127 (#203): preserve inter-cell text between [[/cell]]
                // and [[cell]] inside <tr> so Stage 2 Tidy foster-parents it
                // before <table> (matching inter-row gap handling).
                $this->appendGap($cellsOut, substr($rowBody, $cellCursor, $cell[0][1] - $cellCursor));
                // REFCORR3 C-SUSPECT-LISTTABLE-2: the opener grammar stays
                // case-insensitive, but header-ness comes only from the exact
                // lower-case closer. An upper-case [[/HCELL]] is a plain cell.
                // REFCORR278 (#778): when a cell body contains a crossed nested
                // [[table...]] or stray [[/table]], $cell[4][0] belongs to the crossed
                // inner/outer cell closer; preserve this cell's own opener tag ($cell[1][0]).
                if ($cell[1][0] !== $cell[4][0]
                    && stripos($cell[3][0], '[[/table]]') !== false) {
                    $isHeader = (strtolower($cell[1][0]) === 'hcell');
                } else {
                    $isHeader = ($cell[4][0] === 'hcell');
                }
                $attrs = $this->buildAttrs($cell[2][0], 'cell');
                // REFCORR95 (#2500 p26): balance crossed [[div]] tokens across cells.
                $content = Text_Wiki_Internal_TableadvHelper::balanceCrossedDivsInCell(
                    $cell[3][0],
                    $this->wiki
                );
                // Keep paragraph boundaries when the authored body carries
                // a blank line, otherwise trim the cell body to its text.
                // REFCORR269 (#741): when a cell contains a masked nested table
                // carrying a trailing [[/cell]][[/row]] (or [[/hcell]][[/row]])
                // residual, keep that residual at the very end of the cell
                // without a trailing "\n\n" so Paragraph leaves it bare before
                // </td>/</th> (matching live for both bare and post-table text).
                if (strpos($content, "\n\n") === false) {
                    $content = trim($content);
                } else {
                    $trimmedContent = trim($content);
                    $trailSep = "\n\n";
                    if (preg_match('/(__TW_TADV_NESTED_\d+X*__)(.*)\z/s', $trimmedContent, $nm) === 1
                        && isset($nestedTableMap[$nm[1]])
                        && preg_match('~(\[\[/(?:h)?cell\]\]\s*\[\[/row\]\])\z~i', $nestedTableMap[$nm[1]], $tm) === 1
                    ) {
                        $afterPh = trim($nm[2]);
                        if ($afterPh !== '') {
                            $nestedTableMap[$nm[1]] = substr($nestedTableMap[$nm[1]], 0, -strlen($tm[1]));
                            $prefixBeforePh = substr($trimmedContent, 0, strlen($trimmedContent) - strlen($nm[0]));
                            // REFCORR272 (#753): do not insert "\n" before [[/cell]][[/row]] when
                            // $afterPh ends with a scored Span end token or a sibling nested Tableadv
                            // placeholder/end token, avoiding a spurious <br />.
                            $tailNl = "\n";
                            $d = preg_quote($this->wiki->delim, '/');
                            if (preg_match('/__TW_TADV_NESTED_\d+X*__\z/', $afterPh) === 1) {
                                $tailNl = '';
                            } elseif (preg_match('/' . $d . '(\d+)' . $d . '\z/', $afterPh, $em) === 1) {
                                $etid = (int) $em[1];
                                if (isset($this->wiki->tokens[$etid])) {
                                    $erule = $this->wiki->tokens[$etid][0];
                                    $eopts = isset($this->wiki->tokens[$etid][1]) ? $this->wiki->tokens[$etid][1] : array();
                                    $etype = isset($eopts['type']) ? $eopts['type'] : '';
                                    if ($erule === $this->rule && $etype === 'end') {
                                        $tailNl = '';
                                    } elseif (in_array($erule, array('Span', 'Anchor'), true) && $etype === 'end' && !empty($eopts['scored'])) {
                                        $tailNl = '';
                                    }
                                }
                            }
                            $trimmedContent = $prefixBeforePh . $nm[1] . $afterPh . $tailNl . $tm[1];
                        }
                        $trailSep = '';
                    }
                    $content = "\n\n" . $trimmedContent . $trailSep;
                }
                $cellsOut .= $this->wiki->addToken($this->rule, array(
                    'type' => 'cellStart', 'header' => $isHeader, 'attrs' => $attrs))
                    . $content
                    . $this->wiki->addToken($this->rule, array(
                        'type' => 'cellEnd', 'header' => $isHeader));
                $cellCursor = $cell[0][1] + strlen($cell[0][0]);
            }
            $trailingCells = trim(substr($rowBody, $cellCursor));
            $rowTrailingResidual = '';
            if ($trailingCells !== '') {
                $rowTrailingResidual = $this->trailingCellResidual($trailingCells);
                if ($rowTrailingResidual === null) {
                    return $this->rejectOuterOrFallback($matches, $allowNestedScan);
                }
            }
            $rowAttrs = $this->buildAttrs($row[1][0], 'row');
            $rowsOut .= $this->wiki->addToken($this->rule, array(
                'type' => 'rowStart', 'attrs' => $rowAttrs))
                . $cellsOut
                . $rowTrailingResidual
                . $this->wiki->addToken($this->rule, array('type' => 'rowEnd'));
            $rowCursor = $row[0][1] + strlen($row[0][0]);
        }
        $rowsOut .= $afterRows;

        $tableAttrs = $this->buildAttrs($head, 'table');
        $startOpts = array('type' => 'start', 'attrs' => $tableAttrs);
        $start = $this->wiki->addToken($this->rule, $startOpts);
        $end = $this->wiki->addToken($this->rule, array('type' => 'end'));
        if (!empty($nestedTableMap)) {
            $rowsOut = strtr($rowsOut, $nestedTableMap);
            if ($innerCloseTail !== null) {
                $innerCloseTail = strtr($innerCloseTail, $nestedTableMap);
            }
        }
        if ($innerCloseTail !== null) {
            $sep = ($innerCloseTail !== '' && $innerCloseTail[0] === "\n") ? "\n" : '';
            return $start . $rowsOut . $end . $sep . $innerCloseTail;
        }
        return $start . $rowsOut . $end;
    }

    /** Return the fostered suffix, or null when the table cannot match. */
    private function trailingRowContent($gap, $full, &$innerCloseTail)
    {
        $afterRows = '';
        if (trim($gap) !== '') {
            // REFCORR153 (#289) + REFCORR156 (#301) + REFCORR160 (#320, #326) +
            // REFCORR186 (#417): when trailing non-row content after the final
            // valid [[row]]...[[/row]] consists of one or more trailing row
            // blocks (including scored [[row_]]...[[/row]] containing scored
            // [[cell_]]/[[hcell_]] or arbitrary text) whose inner bodies each
            // end with [[/cell]] or [[/hcell]], live's outer table grammar
            // still accepts the table and lets Stage 2 Tidy foster-parent the
            // trailing raw text before <table>. If any trailing row block does
            // not end with a cell closer (#301), reject the whole table.
            $trailingRowRe = '~\[\[row((?:\s[^\]]*)?|[^\s\]][^\]]*)\]\](.*?)\[\[/row\]\]~si';
            preg_match_all($trailingRowRe, $gap, $trailingRows, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
            $trailingRowCount = count($trailingRows);
            $validTrailingRows = ($trailingRowCount > 0);
            $trCursor = 0;
            foreach ($trailingRows as $trIdx => $tr) {
                $isLastTrailing = ($trIdx === $trailingRowCount - 1);
                $rowBodyOk = (!$isLastTrailing
                    || preg_match('~\[\[/(?:cell|hcell)\]\]\s*\z~i', $tr[2][0]) === 1);
                if (trim(substr($gap, $trCursor, $tr[0][1] - $trCursor)) !== ''
                    || !$rowBodyOk) {
                    $validTrailingRows = false;
                    break;
                }
                $trCursor = $tr[0][1] + strlen($tr[0][0]);
            }
            if ($validTrailingRows && trim(substr($gap, $trCursor)) === '') {
                $this->appendGap($afterRows, $gap);
            } elseif (Text_Wiki_Internal_TableadvHelper::isTrailingContainerAndCellRowClosers($gap, $this->wiki)) {
                // REFCORR199 (#460) + REFCORR202 (#471) + REFCORR292 (#841): when
                // an unclosed nested [[table]] or stray [[row]]/[[cell]] inside a
                // cell (optionally wrapped in [[div]]/[[div_]]/[[span_]]/[[a_]])
                // lets the non-greedy row/cell regexes close early, trailing text
                // and/or container + [[/cell]]/[[/hcell]] + [[/row]] closers remain
                // in $gap. At top level live foster-parents $gap before <table>;
                // inside a nested table ($this->nestedDepth > 0), leading text
                // before [[/cell]]\s*[[/row]] foster-parents before inner <table>
                // while [[/cell]]\s*[[/row]] trails inner </table> in the outer cell.
                $fosterPart = null;
                $tailPart = null;
                if ($this->nestedDepth > 0
                    && preg_match('~^(.*?)(\[\[/(?:h)?cell\]\]\s*\[\[/row\]\]\s*)\z~si', $gap, $nestedGapM) === 1
                ) {
                    $fosterPart = $nestedGapM[1];
                    $tailPart = $nestedGapM[2];
                }
                $this->appendFosterGapOrNestedTail($afterRows, $innerCloseTail, $gap, $fosterPart, $tailPart);
            } elseif (preg_match('~^\s*\[\[/table\]\](.*)$~si', $gap, $innerCloseMatch)) {
                // REFCORR167 (#350): when an inner [[table]]...[[/table]] inside
                // a cell failed to parse and stayed literal, live closes the outer
                // table at that inner [[/table]] and leaves the remaining suffix
                // plus the outer [[/table]] literal after the table.
                $outerCloser = substr($full, -strlen('[[/table]]'));
                $innerCloseTail = $innerCloseMatch[1] . $outerCloser;
            } elseif (preg_match('~^(.*\[\[/table\]\])(.*\[\[/(?:h)?cell\]\]\s*\[\[/row\]\]\s*)\z~si', $gap, $tadvGapM) === 1) {
                // REFCORR264 (#720) + REFCORR267 (#729, #730): when an invalid inner
                // [[table]]...[[/row]]stray[[/table]] inside an outer cell fails to parse
                // and stays literal, live still parses the enclosing table. At top level
                // the entire $gap foster-parents before <table>; inside a nested table
                // ($this->nestedDepth > 0), stray[[/table]] foster-parents before the inner
                // <table> while the outer [[/cell]][[/row]] follows inner </table> in <td>.
                $this->appendFosterGapOrNestedTail($afterRows, $innerCloseTail, $gap, $tadvGapM[1], $tadvGapM[2]);
            } else {
                return null;
            }
        }
        return $afterRows;
    }

    /**
     * REFCORR239 (#628): when an outer [[table...]]...[[/table]] fails
     * recursive validation but its body contains another [[table opener,
     * live Wikidot first tries non-greedy pairing from the outer opener to
     * the first inner [[/table]] (reproducing outer-prefix pairing and
     * attributed-head backtracking), and if that also fails, leaves the
     * outer opener literal and scans the remainder so valid inner tables
     * still parse.
     */
    /**
     * REFCORR267 (#730): mask already-parsed nested Tableadv token spans
     * (<Tableadv:start>...<Tableadv:end>) so foster-parented literal
     * [[/cell]]/[[/row]] inside an inner table cannot hijack the enclosing
     * table's row/cell regexes.
     */
    private function maskParsedNestedTables($body, &$map)
    {
        $delim = $this->wiki->delim;
        if (strpos($body, $delim) === false) {
            return $body;
        }
        $d = preg_quote($delim, '/');
        if (!preg_match_all('/' . $d . '(\d+)' . $d . '/', $body, $tokMatches, PREG_OFFSET_CAPTURE)) {
            return $body;
        }
        $depth = 0;
        $spanStart = -1;
        $spans = array();
        foreach ($tokMatches[0] as $idx => $m0) {
            $tid = (int) $tokMatches[1][$idx][0];
            if (!isset($this->wiki->tokens[$tid]) || $this->wiki->tokens[$tid][0] !== $this->rule) {
                continue;
            }
            $type = isset($this->wiki->tokens[$tid][1]['type']) ? $this->wiki->tokens[$tid][1]['type'] : '';
            if ($type === 'start') {
                if ($depth === 0) {
                    $spanStart = $m0[1];
                }
                $depth++;
            } elseif ($type === 'end' && $depth > 0) {
                $depth--;
                if ($depth === 0 && $spanStart >= 0) {
                    $spanEnd = $m0[1] + strlen($m0[0]);
                    if ($this->nestedDepth === 0
                        && preg_match('~^\[\[/(?:h)?cell\]\]\s*\[\[/row\]\](?=(?:(?!\[\[row(?:\s|\]\])).)*\[\[/(?:h)?cell\]\]\s*\[\[/row\]\])~si', substr($body, $spanEnd), $tailM) === 1) {
                        $spanEnd += strlen($tailM[0]);
                        // Strip duplicate trailing newline injected by applyOuterBoundary()
                        // after the nested table's [[/cell]][[/row]] tail so Paragraph does
                        // not wrap it in <p>.
                        $nlCount = strspn($body, "\n", $spanEnd);
                        if ($nlCount > 0 && preg_match('~^\[\[/(?:h)?cell\]\]~i', substr($body, $spanEnd + $nlCount)) === 1) {
                            $body = substr($body, 0, $spanEnd) . substr($body, $spanEnd + $nlCount);
                        }
                        // REFCORR272 (#754): when the nested table's [[/cell]][[/row]] tail is
                        // immediately followed by a sibling [[/cell]][[cell/hcell]]...[[/cell]][[/row]]
                        // in the same outer row, keep that sibling cell markup literal inside
                        // cell 1 and close the outer row/cell with one [[/cell]][[/row]].
                        if (preg_match('~^(\[\[/(?:h)?cell\]\]\s*\[\[(?:h)?cell(?:\s[^\]]*)?\]\](?:(?!\[\[/row\]\]).)*\[\[/(?:h)?cell\]\]\[\[/row\]\])~si', substr($body, $spanEnd), $sibM) === 1) {
                            $body = substr($body, 0, $spanEnd - strlen($tailM[0]))
                                . $sibM[1]
                                . $tailM[0]
                                . substr($body, $spanEnd + strlen($sibM[1]));
                            $spanEnd = ($spanEnd - strlen($tailM[0])) + strlen($sibM[1]);
                        }
                        if ($spanStart >= 2 && substr($body, $spanStart - 2, 2) === "\n\n") {
                            $spanStart--;
                        }
                    }
                    $spans[] = array($spanStart, $spanEnd);
                    $spanStart = -1;
                }
            }
        }
        if (empty($spans)) {
            return $body;
        }
        $out = '';
        $cursor = 0;
        $phIdx = 0;
        $strayCloserRe = '~(\[\[/(?:h)?cell\]\])(?=[^' . $d . ']*' . $d . '(\d+)' . $d . ')~i';
        foreach ($spans as $sp) {
            $out .= substr($body, $cursor, $sp[0] - $cursor);
            $spanText = substr($body, $sp[0], $sp[1] - $sp[0]);
            // REFCORR290 (#834): leave stray [[/cell]]/[[/hcell]] closers directly
            // before an inner rowEnd token unmasked so an enclosing [[cell]] can
            // pair with them at their real token-stream position (matching live).
            $exposeSpans = array();
            if (stripos($spanText, '[[/') !== false
                && preg_match_all($strayCloserRe, $spanText, $cm, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
                $seenRowEnds = array();
                foreach ($cm as $m) {
                    $rtid = (int) $m[2][0];
                    if (isset($seenRowEnds[$rtid])) {
                        continue;
                    }
                    if (isset($this->wiki->tokens[$rtid])
                        && $this->wiki->tokens[$rtid][0] === $this->rule
                        && isset($this->wiki->tokens[$rtid][1]['type'])
                        && $this->wiki->tokens[$rtid][1]['type'] === 'rowEnd') {
                        $seenRowEnds[$rtid] = true;
                        $exposeSpans[] = array($m[1][1], strlen($m[1][0]));
                    }
                }
            }
            if (empty($exposeSpans)) {
                $ph = '__TW_TADV_NESTED_' . ($phIdx++) . '__';
                while (strpos($body, $ph) !== false || isset($map[$ph])) {
                    $ph .= 'X';
                }
                $map[$ph] = $spanText;
                $out .= $ph;
            } else {
                $subCur = 0;
                foreach ($exposeSpans as $es) {
                    if ($es[0] > $subCur) {
                        $ph = '__TW_TADV_NESTED_' . ($phIdx++) . '__';
                        while (strpos($body, $ph) !== false || isset($map[$ph])) {
                            $ph .= 'X';
                        }
                        $map[$ph] = substr($spanText, $subCur, $es[0] - $subCur);
                        $out .= $ph;
                    }
                    $out .= substr($spanText, $es[0], $es[1]);
                    $subCur = $es[0] + $es[1];
                }
                if ($subCur < strlen($spanText)) {
                    $ph = '__TW_TADV_NESTED_' . ($phIdx++) . '__';
                    while (strpos($body, $ph) !== false || isset($map[$ph])) {
                        $ph .= 'X';
                    }
                    // REFCORR291 (#838) + REFCORR292 (#840): strip only a single
                    // leading newline immediately after the exposed stray closer
                    // so `[[/cell]]\n[[/cell]]` foster-parents without a spurious
                    // `<br />`, while `[[/cell]]\n\n[[/cell]]` preserves the
                    // remaining newline as `<br />\n[[/cell]]`.
                    $tailText = substr($spanText, $subCur);
                    if (substr($tailText, 0, 1) === "\n") {
                        $tailText = substr($tailText, 1);
                    }
                    $map[$ph] = $tailText;
                    $out .= $ph;
                }
            }
            $cursor = $sp[1];
        }
        $out .= substr($body, $cursor);
        return $out;
    }

    private function rejectOuterOrFallback($matches, $allowFallback)
    {
        if (!$allowFallback || stripos($matches[2], '[[table') === false) {
            return $matches[0];
        }
        $full = $matches[0];
        $head = $matches[1];
        $rawBody = $matches[2];
        $closerLen = strlen('[[/table]]');
        $openerLen = strlen($full) - strlen($rawBody) - $closerLen;
        if ($openerLen <= 0) {
            return $full;
        }
        $opener = substr($full, 0, $openerLen);
        $outerCloser = substr($full, -$closerLen);

        $firstClosePos = stripos($rawBody, '[[/table]]');
        if ($firstClosePos !== false) {
            $afterFirstClose = substr($rawBody, $firstClosePos + $closerLen);
            // Do not split glued `[[/table]][[/table]]` (REFCORR85/118 controls).
            if ($afterFirstClose === '' && ($head === '' || preg_match('~\[\[table\s~i', $rawBody) !== 1)) {
                return $full;
            }
            if ($afterFirstClose === '' || $afterFirstClose[0] === "\n" || stripos($afterFirstClose, '[[/table]]') !== false) {
                $innerCloser = substr($rawBody, $firstClosePos, $closerLen);
                $candBody = substr($rawBody, 0, $firstClosePos);
                $candFull = $opener . $candBody . $innerCloser;
                $flat = $this->process(array($candFull, $head, $candBody), false);
                if ($flat !== $candFull) {
                    $tail = $afterFirstClose . $outerCloser;
                    $scannedTail = $this->_scanTableadv($tail);
                    $sep = ($tail !== '' && $tail[0] === "\n") ? "\n" : '';
                    return $flat . $sep . $scannedTail;
                }
            }
        } else {
            // Unclosed outer [[table]] (no inner [[/table]] in $rawBody): only
            // drop the outer opener when no outer [[row]] precedes the inner
            // [[table]] opener (preserving REFCORR205 nested-collapsible pins).
            $firstInnerTable = stripos($rawBody, '[[table');
            if ($firstInnerTable === false
                || stripos(substr($rawBody, 0, $firstInnerTable), '[[row') !== false) {
                return $full;
            }
        }

        $rest = substr($full, $openerLen);
        $scanned = $this->_scanTableadv($rest);
        if ($scanned !== $rest) {
            return $opener . $scanned;
        }
        // REFCORR267 (#729): when a rejected outer opener (e.g. [[table_]]) precedes
        // a valid [[table]]...stray[[/table]]...[[/cell]][[/row]][[/table]], retry
        // pairing the inner [[table]] with the outer [[/table]].
        if (preg_match('~^(.*?)(\[\[table((?:"[^"]*""|"[^"]*"|[^\]])*)\]\])(.*)(\[\[/table\]\])\z~si', $rest, $rm) === 1
            && stripos($rm[4], '[[/table]]') !== false
        ) {
            $innerFull = $rm[2] . $rm[4] . $rm[5];
            $innerRes = $this->process(array($innerFull, $rm[3], $rm[4]), false);
            if ($innerRes !== $innerFull) {
                $prefixOut = $opener . $rm[1];
                $sep = (substr($prefixOut, -1) === "\n") ? "\n" : '';
                return $prefixOut . $sep . $innerRes;
            }
        }
        return $full;
    }

    function parse() {
        // REFCORR22 R2 established the recursive expression as the behavioral
        // grammar: it backtracks inside ambiguous quoted table heads, pairing
        // the nested opener with the close inside the quoted text and leaving
        // the trailing quote/brackets in the outer cell. REFCORR24 removes the
        // 8192-byte split that sent larger inputs to the linear scanner, whose
        // first-nested-match head approximation left those same quoted-head
        // tables literal. Fresh live evidence (the muse-probe-tadv-thr-*
        // witnesses, stage sizes 8100..16000) shows Wikidot parses them at
        // every size, so the grammar must run at every size too.
        //
        // The only reason the grammar was withheld from large inputs was
        // PCRE JIT stack exhaustion (PREG_JIT_STACKLIMIT_ERROR), not a grammar
        // mismatch. The JIT compiler's fixed stack is the limiting resource;
        // the interpreted PCRE path honors the much larger
        // pcre.backtrack_limit / pcre.recursion_limit and completes the same
        // match. Disable JIT only for this call and restore it immediately, so
        // the grammar runs at corpus scale without changing global PCRE state.
        $this->nestedDepth = 0;
        $oldJit = ini_get('pcre.jit');
        ini_set('pcre.jit', '0');
        // REFCORR-next framing: PREG_OFFSET_CAPTURE lets the callback see
        // where the match sits in the source, so processPreserveBoundary()
        // can reproduce the scanner's boundary-newline treatment. Without
        // the offset the callback only sees $matches[0] (which starts at
        // `[[table` and ends at `]]`), never the adjoining source newlines,
        // so the guard in processPreserveBoundary() was dead code and the
        // regex path dropped the scanner's blank line around a tokenized
        // table. That blank line is what makes the following spacer line a
        // new paragraph on live, rather than a <br /> inside the table's
        // paragraph. The grammar itself is unchanged.
        // REFCORR269 (#741): when an outer [[table]] contains a nested
        // [[table]]...[[/row]]stray[[/table]] followed by TWO [[/cell]][[/row]][[/table]]
        // closers (no rejected [[table_]] opener to balance (?R)), the recursive
        // regex stops at the first [[/cell]][[/row]][[/table]]. Extend that match
        // to include the trailing outer [[/cell]][[/row]][[/table]] so nested
        // table parsing sees both closers.
        $outerRegex = $this->regex;
        if (preg_match('~\[\[/row\]\][^\s\[][^\[]*\[\[/table\]\]\s*\[\[/(?:h)?cell\]\]\s*\[\[/row\]\]\s*\[\[/table\]\]\s*\[\[/(?:h)?cell\]\]\s*\[\[/row\]\]\s*\[\[/table\]\]~si', $this->wiki->source) === 1) {
            $outerRegex = '~\[\[table((?:"[^"]*""|"[^"]*"|[^\]])*)\]\]((?:(?R)|.)*?)(?:\[\[/table\]\](?=\s*\[\[/(?:h)?cell\]\]\s*\[\[/row\]\]\s*\[\[/table\]\])\s*\[\[/(?:h)?cell\]\]\s*\[\[/row\]\]\s*)*\[\[/table\]\]~si';
        }
        $replaced = preg_replace_callback(
            $outerRegex,
            array($this, 'processPreserveBoundary'),
            $this->wiki->source,
            -1,
            $matchCount,
            PREG_OFFSET_CAPTURE
        );
        if ($oldJit !== false) {
            ini_set('pcre.jit', $oldJit);
        }
        if ($replaced !== null) {
            $this->wiki->source = $replaced;
            $this->extendCrossedTableClosers();
            $this->frameNestedTableCellText();
        }
    }

    /**
     * Keep the direct regex path byte-compatible with the scanner's
     * boundary-newline treatment. The scanner (_scanTableadv) adds one "\n"
     * before and after a replaced table when the source has one there;
     * that blank line is what lets the Paragraph rule close the paragraph
     * around a table and start a fresh one for an adjacent spacer line,
     * matching live. With PREG_OFFSET_CAPTURE the callback can see the
     * match offset in $this->wiki->source and reproduce exactly that, while
     * leaving the regex, process() and path selection untouched.
     */
    function processPreserveBoundary($matches)
    {
        $full = $matches[0][0];
        $offset = $matches[0][1];
        $plain = array();
        foreach ($matches as $k => $m) {
            $plain[$k] = $m[0];
        }
        $processed = $this->process($plain);
        if ($processed !== $full) {
            $this->clearPrecedingScoredAnchor($this->wiki->source, $offset);
        }
        return Text_Wiki_Internal_TableadvHelper::applyOuterBoundary(
            $processed,
            $full,
            $this->wiki->source,
            $offset
        );
    }

    /**
     * REFCORR176 (#387): when an advanced table's non-greedy regex stops at an
     * inner literal `[[/table]]` inside a crossed `[[cell]]...[[/row]][[/table]]
     * [[/cell]][[/row]][[/table]]`, pass 1 leaves it literal. Retry remaining
     * `[[table...]]` openers against subsequent `[[/table]]` closers so PCRE
     * backtracking across crossed closers is preserved.
     */
    private function extendCrossedTableClosers()
    {
        $source = $this->wiki->source;
        if (stripos($source, '[[table') === false || stripos($source, '[[/table]]') === false) {
            return;
        }
        $openRe = '~\[\[table((?:"[^"]*""|"[^"]*"|[^\]])*)\]\]~si';
        if (!preg_match_all($openRe, $source, $opens, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            return;
        }
        if (!preg_match_all('~\[\[/table\]\]~i', $source, $closes, PREG_OFFSET_CAPTURE)
            || count($closes[0]) < 2) {
            return;
        }
        $out = '';
        $cursor = 0;
        $changed = false;
        foreach ($opens as $op) {
            $openStart = $op[0][1];
            if ($openStart < $cursor) {
                continue;
            }
            $head = $op[1][0];
            $bodyStart = $openStart + strlen($op[0][0]);
            $matched = false;
            $seenCloses = 0;
            $nestedRetryOnly = false;
            foreach ($closes[0] as $cl) {
                $closeStart = $cl[1];
                if ($closeStart < $bodyStart) {
                    continue;
                }
                $seenCloses++;
                if ($seenCloses === 1) {
                    $firstBody = substr($source, $bodyStart, $closeStart - $bodyStart);
                    $hasNested = (stripos($firstBody, '[[table') !== false);
                    $hasUnclosedCell = (preg_match('~\[\[(?:cell|hcell)(?:\s[^\]]*)?\]\](?:(?!\[\[/(?:cell|hcell)\]\]).)*\z~si', $firstBody) === 1);
                    if (!$hasUnclosedCell && !$hasNested) {
                        break;
                    }
                    if ($hasNested) {
                        $nestedRetryOnly = true;
                    }
                    continue;
                }
                $closeEnd = $closeStart + strlen($cl[0]);
                $candidateFull = substr($source, $openStart, $closeEnd - $openStart);
                $candidateBody = substr($source, $bodyStart, $closeStart - $bodyStart);
                if ($nestedRetryOnly
                    && preg_match('~\[\[/(?:h)?cell\]\]\s*\[\[/row\]\]\s*\z~i', $candidateBody) !== 1) {
                    continue;
                }
                $processed = $this->process(array($candidateFull, $head, $candidateBody));
                if ($processed !== $candidateFull) {
                    $this->clearPrecedingScoredAnchor($source, $openStart);
                    $framed = Text_Wiki_Internal_TableadvHelper::applyOuterBoundary(
                        $processed,
                        $candidateFull,
                        $source,
                        $openStart
                    );
                    $out .= substr($source, $cursor, $openStart - $cursor) . $framed;
                    $cursor = $closeEnd;
                    $changed = true;
                    $matched = true;
                    break;
                }
            }
            if (!$matched) {
                continue;
            }
        }
        if ($changed) {
            $out .= substr($source, $cursor);
            $this->wiki->source = $out;
        }
    }

    /**
     * REFCORR176 (#388): live Wikidot wraps a preceding line ending with a
     * scored `[[a_ ...]]...[[/a]]` in `<p>...</p>` when immediately followed
     * by a parsed `[[table]]`. Remove that end token from `scored_anchors` so
     * Paragraph does not suppress the `<p>` wrapper.
     */

    /**
     * REFCORR274 (#763): when a nested Tableadv appears inside an outer
     * Tableadv cell with adjacent inline text immediately before Tableadv:start
     * or immediately after Tableadv:end (excluding [[/cell]][[/row]] residuals),
     * frame that inline text with "\n\n" so Paragraph wraps it in <p>...</p>,
     * matching live Wikidot.
     */
    private function frameNestedTableCellText()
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
        $edits = array(); // list of [start, end, replacement]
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
                    $this->maybeFrameCellGap($source, $frame['last_nested_end'], $tokOff, $d, true, $edits);
                }
            } elseif ($type === 'start' && !empty($cellStack)) {
                $topIdx = count($cellStack) - 1;
                if ($cellStack[$topIdx]['table_depth'] === 0) {
                    $segStart = ($cellStack[$topIdx]['last_nested_end'] >= 0)
                        ? $cellStack[$topIdx]['last_nested_end']
                        : $cellStack[$topIdx]['content_start'];
                    $this->maybeFrameCellGap($source, $segStart, $tokOff, $d, false, $edits);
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
        if (empty($edits)) {
            return;
        }
        $out = '';
        $cursor = 0;
        foreach ($edits as $ed) {
            if ($ed[0] < $cursor) {
                continue;
            }
            $out .= substr($source, $cursor, $ed[0] - $cursor) . $ed[2];
            $cursor = $ed[1];
        }
        $out .= substr($source, $cursor);
        $this->wiki->source = $out;
    }

    private function appendGap(&$out, $rawGap)
    {
        $gap = Text_Wiki_Internal_TableadvHelper::interRowContent($rawGap);
        if (trim($gap) !== '') {
            $out .= $gap;
        }
    }

    /**
     * General trailing-gap invariant shared by the REFCORR199/202/292
     * (container + cell/row closers) and REFCORR264/267 (invalid inner
     * [[table]]...stray[[/table]]) branches: a trailing gap after the
     * final valid row foster-parents before <table>, except that inside
     * a nested table ($this->nestedDepth > 0) the terminal
     * [[/cell|hcell]][[/row]] run belongs to the enclosing outer cell
     * after the inner </table>, so it is returned via $innerCloseTail
     * while everything before it foster-parents. At top level (or when
     * no such terminal run was split off) the whole gap foster-parents.
     * appendGap() already drops whitespace-only parts.
     */
    private function appendFosterGapOrNestedTail(&$rowsOut, &$innerCloseTail, $gap, $fosterPart, $tailPart)
    {
        if ($this->nestedDepth > 0 && $tailPart !== null) {
            $this->appendGap($rowsOut, $fosterPart);
            $innerCloseTail = trim($tailPart, "\n");
        } else {
            $this->appendGap($rowsOut, $gap);
        }
    }

    private function maybeFrameCellGap($source, $start, $end, $d, $skipResidual, &$edits)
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
        $edits[] = array($start, $end, "\n\n" . $this->prepareFramedCellText($trim) . "\n\n");
    }

    private function prepareFramedCellText($trim)
    {
        // REFCORR274 (#763) + REFCORR278 (#777): clear scored_anchors on pre- and
        // post-nested-table cell text, and wrap scored [[span_]] segments in Paragraph
        // tokens so Paragraph does not leave them bare inside <td>/<th>.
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
        return $trim;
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
        $before = rtrim(substr($source, 0, $offset), "
");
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

    private function _scanTableadv($src, $insideTable = false) {
        return Text_Wiki_Internal_TableadvHelper::scanTableadv(
            $src,
            $this->wiki,
            array($this, 'process'),
            $insideTable
        );
    }

    private function isValidRowBody($rowBody, $cellRe) {
        preg_match_all($cellRe, $rowBody, $cells, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        if (count($cells) === 0 || trim(substr($rowBody, 0, $cells[0][0][1])) !== '') {
            return false;
        }
        $lastCell = $cells[count($cells) - 1];
        $trailingCells = trim(substr($rowBody, $lastCell[0][1] + strlen($lastCell[0][0])));
        if ($trailingCells !== '' && $this->trailingCellResidual($trailingCells) === null) {
            return false;
        }
        return true;
    }

    /**
     * General invariant for row-body trailing residual (REFCORR111/123/160):
     * trailing text after the last cell in a row is either a List-end +
     * stray cell-closer run, or a stray [[/cell|hcell]] preceded by other
     * text (kept so Stage 2 Tidy foster-parents it before <table>), or
     * invalid (null). Shared by isValidRowBody() and the row-emission loop.
     */
    private function trailingCellResidual($trailingCells) {
        $listCellTail = Text_Wiki_Internal_TableadvHelper::extractTrailingListEndAndCellCloser($trailingCells, $this->wiki);
        if ($listCellTail !== null) {
            return $listCellTail;
        }
        if (preg_match('~\[\[/(?:cell|hcell)\]\]\z~i', $trailingCells) === 1
            && preg_match('~\A\[\[/(?:cell|hcell)\]\]\z~i', $trailingCells) !== 1) {
            // REFCORR160 (#326): live's `_handleRow` backtracks to a trailing
            // `[[/cell]]`/`[[/hcell]]` (e.g. literal `[[cell_]]b[[/cell]]`),
            // leaving it inside `<tr>` to be foster-parented before `<table>`
            // by Stage 2 Tidy.
            return Text_Wiki_Internal_TableadvHelper::interRowContent($trailingCells);
        }
        return null;
    }

    private function buildAttrs($text, $owner) {
        return Text_Wiki_Internal_TableadvHelper::buildAttrs(
            $this->getAttrs(trim($text)),
            $owner
        );
    }
}

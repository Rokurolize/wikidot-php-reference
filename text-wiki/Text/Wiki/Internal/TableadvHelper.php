<?php
require_once __DIR__ . '/TokenStream.php';
require_once __DIR__ . '/WikidotAttrNormalizer.php';

/**
 * Additive internal helper for Text_Wiki_Parse_Tableadv.
 *
 * Centralizes advanced-table attribute normalization/allowlisting/ranking,
 * linear-time memoized [[table]]...[[/table]] scanning and boundary/seam
 * handling, and token-stream helpers (comment stripping, crossed-div cell
 * balancing, blockquote-end residual detection, and REFCORR95 #2498 nested
 * table promotion) while preserving every Tableadv-specific live quirk.
 *
 * @category Text
 * @package  Text_Wiki
 */
class Text_Wiki_Internal_TableadvHelper
{
    /**
     * Wikitext safe-attribute allowlist for advanced tables (lower-case names
     * only at this block level; data-* names are allowed separately).
     * aria-* names and align are dropped on live (REFCORR3 C-R45-2, C-R45-3).
     * REFCORR89 (#2297): live strips `headers` and `scope` on [[hcell]]/cells.
     * REFCORR127 (#202): live strips legacy/global HTML attributes (`border`,
     * `bgcolor`, `width`, `height`, `dir`, `lang`, `tabindex`, `name`, `span`,
     * `alt`, `href`, `src`, `value`, etc.), retaining only standard Wikidot
     * attributes (`id`, `class`, `style`, `role`, `type`), `data-*`, and
     * (on cells only) `colspan`/`rowspan`.
     *
     * @var array
     */
    public static $safeAttrs = array(
        'class', 'colspan', 'id', 'role', 'rowspan', 'style', 'type',
    );

    /**
     * Returns true when $key is a safe attribute for Tableadv elements.
     *
     * @param string $key
     * @return bool
     */
    public static function isSafeAttr($key)
    {
        if (strpos($key, 'data-') === 0) {
            return true;
        }
        // REFCORR3 C-R45-2 / C-SUSPECT-LISTTABLE-8: live drops aria-*
        // attributes on advanced tables; no aria- branch here.
        return in_array($key, self::$safeAttrs, true);
    }

    /**
     * Filters, normalizes, and sorts parsed attributes in live Wikidot rank
     * order (WikidotAttrNormalizer::$standardOrder, then data-* in authored
     * order, then remaining safe attributes in authored order).
     *
     * @param array  $parsed Associative array from Text_Wiki_Parse::getAttrs().
     * @param string $owner  'table', 'row', or 'cell'.
     * @return array
     */
    public static function buildAttrs(array $parsed, $owner)
    {
        $attrs = array();
        $normOpts = array('strip_esc_and_del' => true);
        $idOpts = array(
            'delim'                  => '',
            'normalize_controls'     => true,
            'strip_esc_and_del'      => true,
            'leading_ws_after_strip' => true,
        );
        foreach ($parsed as $key => $value) {
            // REFCORR8 C-R5-P3-2 / REFCORR9 C-R5B-P3-2 / REFCORR10 C-R5C-P3-1:
            // exact lower-case `data-` prefix folds to lower case and validates
            // against [a-z0-9._-]; all other keys use ^[a-z][a-z0-9-]*$.
            $isData = (strpos($key, 'data-') === 0);
            if ($isData) {
                $key = strtolower($key);
                if (preg_match('/^data-[a-z0-9._-]*$/', $key) !== 1) {
                    continue;
                }
            } elseif (preg_match('/^[a-z][a-z0-9-]*$/', $key) !== 1) {
                continue;
            }
            if (!self::isSafeAttr($key) || $key === 'title' || $key === 'hidden') {
                continue;
            }
            if ($owner !== 'cell' && ($key === 'colspan' || $key === 'rowspan')) {
                continue;
            }
            // REFCORR102 (#121) + REFCORR129 (#216): live preserves explicitly
            // authored empty/zero data-* attributes while dropping falsy ('', '0')
            // standard attributes (including id, class, style, role, type,
            // colspan, rowspan).
            if (($value === '' || $value === '0') && !$isData) {
                continue;
            }
            $normalized = $key === 'id'
                ? Text_Wiki_Internal_WikidotAttrNormalizer::isolateId($value, $idOpts)
                : Text_Wiki_Internal_WikidotAttrNormalizer::normalizeValue($value, $normOpts);
            $attrs[$key] = $normalized;
        }
        // REFCORR3 C-R45-1: stable uksort in Wikidot rank order.
        $named = array_flip(Text_Wiki_Internal_WikidotAttrNormalizer::$standardOrder);
        uksort($attrs, function ($a, $b) use ($named) {
            $ra = isset($named[$a]) ? $named[$a] : (strpos($a, 'data-') === 0 ? 5 : 6);
            $rb = isset($named[$b]) ? $named[$b] : (strpos($b, 'data-') === 0 ? 5 : 6);
            return $ra === $rb ? 0 : ($ra < $rb ? -1 : 1);
        });
        return $attrs;
    }

    /**
     * REFCORR27 C1: strips Comment token placeholders from an advanced-table
     * body because comments are invisible to the advanced-table grammar.
     *
     * @param string    $body
     * @param Text_Wiki $wiki
     * @return string
     */
    public static function stripCommentTokens($body, $wiki)
    {
        if (strpos($body, $wiki->delim) === false) {
            return $body;
        }
        return preg_replace_callback(
            Text_Wiki_Internal_TokenStream::pattern($wiki->delim),
            function ($m) use ($wiki) {
                $tid = (int)$m[1];
                $token = isset($wiki->tokens[$tid]) ? $wiki->tokens[$tid] : null;
                return ($token !== null && $token[0] === 'Comment') ? '' : $m[0];
            },
            $body
        );
    }

    /**
     * REFCORR95 (#2493): checks whether non-cell residual text inside a row
     * consists exclusively of Blockquote end-token placeholders and whitespace.
     *
     * @param string    $residual
     * @param Text_Wiki $wiki
     * @return bool
     */
    public static function isBlockquoteEndOnly($residual, $wiki)
    {
        $delim = preg_quote($wiki->delim, '/');
        if (!preg_match('/^(?:' . $delim . '([0-9]+)' . $delim . '\s*)+$/', $residual)) {
            return false;
        }
        $ids = Text_Wiki_Internal_TokenStream::findAllIds($residual, $wiki->delim);
        if (count($ids) === 0) {
            return false;
        }
        foreach ($ids as $rtid) {
            $rtok = isset($wiki->tokens[$rtid]) ? $wiki->tokens[$rtid] : null;
            if ($rtok === null || $rtok[0] !== 'Blockquote'
                || !isset($rtok[1]['type']) || $rtok[1]['type'] !== 'end') {
                return false;
            }
        }
        return true;
    }

    /**
     * REFCORR124 (#190): checks whether any cell body in the row leaves a
     * Blockquote start token unclosed, meaning a trailing Blockquote end
     * token in the row residual closes an inner blockquote rather than an
     * outer blockquote started before [[table]].
     *
     * @param array     $cells
     * @param Text_Wiki $wiki
     * @return bool
     */
    public static function hasUnclosedBlockquoteInCells($cells, $wiki)
    {
        $depth = 0;
        foreach ($cells as $cell) {
            $cellBody = is_array($cell[3]) ? $cell[3][0] : $cell[3];
            $ids = Text_Wiki_Internal_TokenStream::findAllIds($cellBody, $wiki->delim);
            foreach ($ids as $tid) {
                $tok = isset($wiki->tokens[$tid]) ? $wiki->tokens[$tid] : null;
                if ($tok !== null && $tok[0] === 'Blockquote' && isset($tok[1]['type'])) {
                    if ($tok[1]['type'] === 'start') {
                        $depth++;
                    } elseif ($tok[1]['type'] === 'end' && $depth > 0) {
                        $depth--;
                    }
                }
            }
        }
        return $depth > 0;
    }

    /**
     * REFCORR111 (ak-022): when a native list inside a [[cell]] consumes a
     * `[[/cell]]` closer inside a list item, the cell regex closes at that
     * inner closer and leaves the list's closing tokens followed by the outer
     * `[[/cell]]`/`[[/hcell]]` as row residual. Live still builds the table
     * and lets Stage 2 Tidy foster-parent the stray closer before `<table>`
     * while pruning the empty list.
     *
     * @param string    $residual
     * @param Text_Wiki $wiki
     * @return string|null Normalized residual to emit inside the row, or null.
     */
    public static function extractTrailingListEndAndCellCloser($residual, $wiki)
    {
        // REFCORR123 (#179): stray extra [[/cell]] or [[/hcell]] closers inside
        // a [[row]] stay in the row so Stage 2 libtidy hoists them before <table>
        // instead of collapsing the entire table to literal wikitext.
        if (preg_match('/^(?:\[\[\/(?:h)?cell\]\]\s*)+$/i', $residual) === 1) {
            return trim($residual);
        }
        $delim = preg_quote($wiki->delim, '/');
        if (!preg_match('/^((?:' . $delim . '[0-9]+' . $delim . '\s*)+)(\[\[\/(?:h)?cell\]\])$/i', $residual, $m)) {
            return null;
        }
        $ids = Text_Wiki_Internal_TokenStream::findAllIds($m[1], $wiki->delim);
        if (count($ids) === 0) {
            return null;
        }
        $listEndTypes = array(
            'bullet_item_end', 'bullet_list_end',
            'number_item_end', 'number_list_end',
        );
        $tokStr = '';
        foreach ($ids as $rtid) {
            $rtok = isset($wiki->tokens[$rtid]) ? $wiki->tokens[$rtid] : null;
            if ($rtok === null || $rtok[0] !== 'List'
                || !isset($rtok[1]['type'])
                || !in_array($rtok[1]['type'], $listEndTypes, true)) {
                return null;
            }
            $tokStr .= $wiki->delim . $rtid . $wiki->delim;
        }
        return $tokStr . $m[2];
    }

    /**
     * REFCORR199 (#460) + REFCORR202 (#471) + REFCORR205 (#479): returns true
     * when trailing table gap consists solely of optional block/inline
     * container end tokens (Div/Span/Anchor/Collapsible/Divalign/Tabview) and
     * one or more [[/cell]]/[[/hcell]] + [[/row]] closer runs.
     *
     * @param string    $gap
     * @param Text_Wiki $wiki
     * @return bool
     */
    public static function isTrailingContainerAndCellRowClosers($gap, $wiki)
    {
        $stripped = $gap;
        $hasInlineToken = false;
        if (strpos($stripped, $wiki->delim) !== false) {
            $hasInvalidToken = false;
            $inlinePairRules = array('Span', 'Anchor', 'Size', 'Color', 'Strong', 'Emphasis', 'Underline', 'Tt', 'Del', 'Superscript', 'Subscript');
            $inlineSelfRules = array('Button', 'Mathinline', 'Date', 'Footnote', 'Raw', 'Literal', 'Url', 'Wikilink', 'Interwiki');
            $stripped = preg_replace_callback(
                Text_Wiki_Internal_TokenStream::pattern($wiki->delim),
                function ($m) use ($wiki, &$hasInvalidToken, &$hasInlineToken, $inlinePairRules, $inlineSelfRules) {
                    $tid = (int)$m[1];
                    $tok = isset($wiki->tokens[$tid]) ? $wiki->tokens[$tid] : null;
                    if ($tok !== null && isset($tok[1]['type'])
                        && ((in_array($tok[0], array('Div', 'Span', 'Anchor', 'Collapsible', 'Divalign'), true)
                                && $tok[1]['type'] === 'end')
                            || ($tok[0] === 'Tabview'
                                && ($tok[1]['type'] === 'end' || $tok[1]['type'] === 'tabEnd')))
                    ) {
                        return '';
                    }
                    // REFCORR296 (#855): allow paired inline tokens (e.g. [[span]]...[[/span]])
                    // and self-contained inline tokens in the trailing foster-parented $gap.
                    if ($tok !== null
                        && (in_array($tok[0], $inlinePairRules, true)
                            || in_array($tok[0], $inlineSelfRules, true))
                    ) {
                        $hasInlineToken = true;
                        return '';
                    }
                    $hasInvalidToken = true;
                    return $m[0];
                },
                $stripped
            );
            if ($hasInvalidToken) {
                return false;
            }
        }
        if (!$hasInlineToken && preg_match(
            '~^\s*(?:(?:\[\[/(?:cell|hcell)\]\]\s*)+(?:\[\[(?:cell|hcell)(?:\s[^\]]*)?\]\](?:(?!\[\[(?:row|table)\b).)*?\[\[/(?:cell|hcell)\]\]\s*)*\[\[/row\]\]\s*)+\z~si',
            $stripped
        ) === 1) {
            return true;
        }
        // REFCORR292 (#841): when a stray [[row]][[cell]]...[[/cell]][[/row]]
        // inside a cell lets the non-greedy row/cell regexes close early,
        // arbitrary trailing text before the outer [[/cell]]/[[/hcell]] +
        // [[/row]] remains in $gap. Live still accepts the table (when $gap
        // has no [[table]]/[[/table]]/[[row]] tags and ends with a cell/hcell
        // closer followed by [[/row]]) and lets Stage 2 Tidy foster-parent
        // the trailing text and closers before <table>.
        return preg_match(
            '~^(?:(?!\[\[(?:/?table|row|/collapsible)(?:\s|\]\]|_)).)*\[\[/(?:cell|hcell)\]\]\s*\[\[/row\]\]\s*\z~si',
            $stripped
        ) === 1;
    }

    /**
     * REFCORR95 (#2500 p26): when a [[div]]...[[/div]] spans across
     * [[/cell]][[cell]], close unclosed Div start tokens at the end of the
     * opening cell and drop orphaned Div end tokens in the closing cell.
     *
     * @param string    $content
     * @param Text_Wiki $wiki
     * @return string
     */
    public static function balanceCrossedDivsInCell($content, $wiki)
    {
        if (strpos($content, $wiki->delim) === false) {
            return $content;
        }
        $openStarts = array();
        $content = preg_replace_callback(
            Text_Wiki_Internal_TokenStream::pattern($wiki->delim),
            function ($m) use ($wiki, &$openStarts) {
                $tid = (int)$m[1];
                $tok = isset($wiki->tokens[$tid]) ? $wiki->tokens[$tid] : null;
                if ($tok !== null && $tok[0] === 'Div') {
                    $t = isset($tok[1]['type']) ? $tok[1]['type'] : '';
                    if ($t === 'start') {
                        $openStarts[] = $tid;
                    } elseif ($t === 'end') {
                        if (count($openStarts) > 0) {
                            array_pop($openStarts);
                        } else {
                            // REFCORR129 (#226): only drop a Div end token when
                            // its matching Div start was auto-closed in an earlier
                            // cell (REFCORR95 #2500 p26). A Div end closing an
                            // outer [[div]] opened before [[table]] must stay so
                            // Stage 2 libtidy foster-parents trailing cell text.
                            $startTid = $tid - 1;
                            if ($startTid >= 0
                                && isset($wiki->tokens[$startTid])
                                && $wiki->tokens[$startTid][0] === 'Div'
                                && !empty($wiki->tokens[$startTid][1]['tableadv_autoclosed'])) {
                                return '';
                            }
                        }
                    }
                }
                return $m[0];
            },
            $content
        );
        while (count($openStarts) > 0) {
            $startTid = array_pop($openStarts);
            if (isset($wiki->tokens[$startTid])) {
                $wiki->tokens[$startTid][1]['tableadv_autoclosed'] = true;
            }
            $content .= "\n\n" . $wiki->addToken('Div', array('type' => 'end'));
        }
        return $content;
    }

    /**
     * REFCORR95 (#2498): when a [[cell]] contains a Blockquote followed by a
     * nested [[table]]...[[/table]] and a trailing native List, live leaves
     * the inner [[table]]/[[row]] literal in cell 1, promotes the inner
     * [[cell]] to a sibling <td> in the outer row, closes the outer table at
     * the inner [[/row]][[/table]], and ejects the trailing List outside.
     *
     * Returns the emitted replacement string, or null when the pattern does
     * not apply.
     *
     * @param string    $head
     * @param string    $body
     * @param Text_Wiki $wiki
     * @param string    $rule
     * @param callable  $buildAttrsCallback Receives ($text, $owner)
     * @return string|null
     */
    public static function tryPromoteNestedTableAfterBlockquote(
        $head,
        $body,
        $wiki,
        $rule,
        $buildAttrsCallback
    ) {
        if (stripos($body, '[[table') === false) {
            return null;
        }
        $re = '~^\s*\[\[row((?:\s[^\]]*)?)\]\]\s*\[\[(cell|hcell)((?:\s[^\]]*)?)\]\](.*?)(\[\[table(?:\s[^\]]*)?\]\]\s*\[\[row(?:\s[^\]]*)?\]\])\s*\[\[(cell|hcell)((?:\s[^\]]*)?)\]\](.*?)\[\[/(cell|hcell)\]\]\s*\[\[/row\]\]\s*\[\[/table\]\](.*?)\[\[/(cell|hcell)\]\]\s*\[\[/row\]\]\s*$~si';
        if (!preg_match($re, $body, $pm)) {
            return null;
        }
        $beforeInner = $pm[4];
        $afterInner = $pm[10];
        $hasBq = Text_Wiki_Internal_TokenStream::anyToken(
            $beforeInner,
            $wiki->tokens,
            function ($tok) {
                return $tok[0] === 'Blockquote';
            },
            $wiki->delim
        );
        if (!$hasBq) {
            return null;
        }
        $hasList = Text_Wiki_Internal_TokenStream::anyToken(
            $afterInner,
            $wiki->tokens,
            function ($tok) {
                return $tok[0] === 'List';
            },
            $wiki->delim
        );
        if (!$hasList) {
            return null;
        }
        $tableAttrs = call_user_func($buildAttrsCallback, $head, 'table');
        $rowAttrs = call_user_func($buildAttrsCallback, $pm[1], 'row');
        $c1Header = ($pm[11] === 'hcell');
        $c1Attrs = call_user_func($buildAttrsCallback, $pm[3], 'cell');
        $c1Content = trim($beforeInner) . trim($pm[5]);
        $c2Header = ($pm[9] === 'hcell');
        $c2Attrs = call_user_func($buildAttrsCallback, $pm[7], 'cell');
        $c2Content = "\n\n" . trim($pm[8]) . "\n\n";
        $start = $wiki->addToken($rule, array('type' => 'start', 'attrs' => $tableAttrs));
        $rStart = $wiki->addToken($rule, array('type' => 'rowStart', 'attrs' => $rowAttrs));
        $c1 = $wiki->addToken($rule, array('type' => 'cellStart', 'header' => $c1Header, 'attrs' => $c1Attrs))
            . $c1Content
            . $wiki->addToken($rule, array('type' => 'cellEnd', 'header' => $c1Header));
        $c2 = $wiki->addToken($rule, array('type' => 'cellStart', 'header' => $c2Header, 'attrs' => $c2Attrs))
            . $c2Content
            . $wiki->addToken($rule, array('type' => 'cellEnd', 'header' => $c2Header));
        $rEnd = $wiki->addToken($rule, array('type' => 'rowEnd'));
        $end = $wiki->addToken($rule, array('type' => 'end'));
        return $start . $rStart . $c1 . $c2 . $rEnd . $end . "\n\n" . trim($afterInner);
    }

    /**
     * Strips the single leading newline and trailing newlines from an
     * inter-row gap inside a table body.
     *
     * @param string $gap
     * @return string
     */
    public static function interRowContent($gap)
    {
        if (substr($gap, 0, 1) === "\n") {
            $gap = substr($gap, 1);
        }
        return rtrim($gap, "\n");
    }

    /**
     * Preserves surrounding newline boundaries on the direct PCRE path to
     * match the linear scanner's boundary-newline treatment.
     *
     * @param string $replacement
     * @param string $full
     * @param string $src
     * @param int    $offset
     * @return string
     */
    public static function applyOuterBoundary($replacement, $full, $src, $offset)
    {
        if ($replacement === $full) {
            return $replacement;
        }
        $n = strlen($src);
        if ($offset > 0 && $src[$offset - 1] === "\n") {
            $replacement = "\n" . $replacement;
        }
        $end = $offset + strlen($full);
        if ($end < $n && $src[$end] === "\n"
            && strcasecmp(substr($replacement, -10), '[[/table]]') !== 0) {
            $replacement .= "\n";
        }
        return $replacement;
    }

    /**
     * REFCORR16: linear-time memoized [[table]]...[[/table]] scanner
     * reproducing PCRE recursive (?R) pairing + demotion backtrack, plus
     * Tableadv-specific REFCORR35/37/85/97 opener/closer and seam quirks.
     *
     * @param string    $src
     * @param Text_Wiki $wiki
     * @param callable  $processCallback Receives array($fullMatch, $head, $body)
     * @param bool      $insideTable
     * @return string
     */
    public static function scanTableadv($src, $wiki, $processCallback, $insideTable = false)
    {
        $n = strlen($src);
        $out = '';
        $last = 0;
        $pos = 0;
        $memo = array();
        while ($pos < $n) {
            $cand = stripos($src, '[[table', $pos);
            if ($cand === false) {
                break;
            }
            $m = self::scanBlock($src, $cand, $memo);
            if ($m === false) {
                $pos = $cand + 1;
                continue;
            }
            $out .= substr($src, $last, $cand - $last);
            $rep = call_user_func($processCallback, $m[1]);
            if ($rep !== $m[1][0]) {
                // REFCORR37: inside an advanced-table cell an explicit-break
                // lead owns a paragraph boundary on live. Break consumed the
                // newline before this nested table, so restore the boundary
                // at the nested-table replacement point.
                if ($insideTable && self::precededByBreakToken($src, $cand, $wiki)) {
                    $rep = "\n\n" . $rep;
                } elseif ($insideTable && self::precededByWhitespaceSeam($src, $cand)) {
                    $rep = $wiki->addToken('Break') . "\n\n" . $rep;
                } elseif ($cand > 0 && $src[$cand - 1] === "\n") {
                    $rep = "\n" . $rep;
                }
                $tailSpaces = preg_match('/\[\[\/table\]\]([ \t]*)$/i', $m[1][0], $tm) ? strlen($tm[1]) : 0;
                if ($insideTable && $tailSpaces > 0 && self::followedByWhitespaceSeam($src, $m[0], $wiki, $tailSpaces)) {
                    $rep .= "\n\n" . $wiki->addToken('Break');
                } elseif ($m[0] < $n && $src[$m[0]] === "\n") {
                    $rep .= "\n";
                }
            }
            $out .= $rep;
            $last = $m[0];
            $pos = $m[0];
        }
        return $out . substr($src, $last);
    }

    /**
     * Matches one complete [[table...]]...[[/table]] block starting at $p.
     *
     * @param string $src
     * @param int    $p
     * @param array  &$memo
     * @return array|false
     */
    private static function scanBlock($src, $p, &$memo)
    {
        $bk = 'b' . $p;
        if (array_key_exists($bk, $memo)) {
            return $memo[$bk];
        }
        if (!preg_match('/\G\[\[table((?:"[^"]*""|"[^"]*"|[^\]])*)\]\]/si', $src, $om, 0, $p)) {
            return $memo[$bk] = false;
        }
        $bodyStart = $p + strlen($om[0]);
        if (stripos($src, '[[/table]]', $bodyStart) === false) {
            return $memo[$bk] = false;
        }
        // REFCORR85 / REFCORR97 (#2617): an attributeless opener whose body
        // begins with an adjacent or horizontally-spaced plain [[table]] is
        // not a table, allowing the inner [[table]]...[[/table]] to parse.
        $afterSpaces = ltrim(substr($src, $bodyStart), " \t");
        if ($om[1] === '' && strncasecmp(substr($afterSpaces, 0, 9), '[[table]]', 9) === 0) {
            return $memo[$bk] = false;
        }
        $c = self::scanBody($src, $bodyStart, $memo, $bodyStart);
        if ($c === false) {
            return $memo[$bk] = false;
        }
        $body = substr($src, $bodyStart, $c[0] - $bodyStart);
        if (preg_match('~\[\[/row\]\][^\s\[][^\[]*\[\[/table\]\]~si', $body) === 1
            && preg_match('/\G(\s*\[\[\/(?:h)?cell\]\]\s*\[\[\/row\]\]\s*)(\[\[\/table\]\][ \t]*)/si', $src, $em, 0, $c[1])) {
            $extCloseStart = $c[1] + strlen($em[1]);
            $extCloseEnd = $extCloseStart + strlen($em[2]);
            $c = array($extCloseStart, $extCloseEnd);
            $body = substr($src, $bodyStart, $c[0] - $bodyStart);
        }
        $matches = array(
            substr($src, $p, $c[1] - $p),
            $om[1],
            $body,
        );
        return $memo[$bk] = array($c[1], $matches);
    }

    /**
     * Finds the matching closer position for an open table body starting at $pos.
     *
     * @param string   $src
     * @param int      $pos
     * @param array    &$memo
     * @param int|null $bodyStart
     * @return array|false
     */
    private static function scanBody($src, $pos, &$memo, $bodyStart = null)
    {
        $sk = 's' . $pos;
        if (array_key_exists($sk, $memo)) {
            return $memo[$sk];
        }
        if (preg_match('/\G\[\[\/table\]\][ \t]*/i', $src, $cm, 0, $pos)) {
            return $memo[$sk] = array($pos, $pos + strlen($cm[0]));
        }
        // REFCORR35: when a nested opener is the first content of an enclosing
        // table body (only whitespace before it), live demotes that opener to
        // literal text and closes the enclosing table at the first available
        // closer.
        if ($bodyStart !== null && $pos === $bodyStart) {
            $nextTable = stripos($src, '[[table', $pos);
            if ($nextTable !== false
                && trim(substr($src, $bodyStart, $nextTable - $bodyStart)) === '') {
                $closer = stripos($src, '[[/table]]', $nextTable);
                if ($closer !== false) {
                    preg_match('/\G\[\[\/table\]\][ \t]*/i', $src, $cm, 0, $closer);
                    return $memo[$sk] = array($closer, $closer + strlen($cm[0]));
                }
            }
        }
        if (stripos($src, '[[table', $pos) === $pos) {
            $sub = self::scanBlock($src, $pos, $memo);
            if ($sub !== false) {
                $rest = self::scanBody($src, $sub[0], $memo);
                if ($rest !== false) {
                    return $memo[$sk] = $rest;
                }
            }
        }
        $next = strpos($src, '[[', $pos + 1);
        if ($next === false) {
            return $memo[$sk] = false;
        }
        return $memo[$sk] = self::scanBody($src, $next, $memo);
    }

    /**
     * @param string $src
     * @param int    $pos
     * @return bool
     */
    private static function precededByWhitespaceSeam($src, $pos)
    {
        $i = $pos;
        $after = 0;
        while ($i > 0 && ($src[$i - 1] === ' ' || $src[$i - 1] === "\t")) {
            $i--;
            $after++;
        }
        if ($after === 0 || $i === 0 || $src[$i - 1] !== "\n") {
            return false;
        }
        $i--;
        $before = 0;
        while ($i > 0 && ($src[$i - 1] === ' ' || $src[$i - 1] === "\t")) {
            $i--;
            $before++;
        }
        return $before > 0 && $i > 0 && !ctype_space($src[$i - 1]);
    }

    /**
     * @param string    $src
     * @param int       $pos
     * @param Text_Wiki $wiki
     * @param int|null  $before
     * @return bool
     */
    private static function followedByWhitespaceSeam($src, $pos, $wiki, $before = null)
    {
        $n = strlen($src);
        $i = $pos;
        if ($before === null) {
            $before = 0;
            while ($i < $n && ($src[$i] === ' ' || $src[$i] === "\t")) {
                $i++;
                $before++;
            }
        }
        if ($before === 0) {
            return false;
        }
        while ($i < $n && $src[$i] === "\xff" && preg_match('/\G\xff(\d+)\xff/A', $src, $m, 0, $i)) {
            $token = $wiki->tokens[(int)$m[1]] ?? null;
            if (!$token || $token[0] !== 'Comment') {
                break;
            }
            $i += strlen($m[0]);
        }
        if ($i >= $n || $src[$i] !== "\n") {
            return false;
        }
        $i++;
        $after = 0;
        while ($i < $n && ($src[$i] === ' ' || $src[$i] === "\t")) {
            $i++;
            $after++;
        }
        return $after > 0 && $i < $n && !ctype_space($src[$i]);
    }

    /**
     * @param string    $src
     * @param int       $pos
     * @param Text_Wiki $wiki
     * @return bool
     */
    private static function precededByBreakToken($src, $pos, $wiki)
    {
        $delim = $wiki->delim;
        if ($pos < 4 || $src[$pos - 1] !== $delim) {
            return false;
        }
        $start = strrpos(substr($src, 0, $pos - 1), $delim);
        if ($start === false) {
            return false;
        }
        $id = substr($src, $start + 1, $pos - $start - 2);
        if (!preg_match('/^[0-9]+$/', $id)) {
            return false;
        }
        $tok = isset($wiki->tokens[(int)$id]) ? $wiki->tokens[(int)$id] : null;
        return $tok !== null && strtolower($tok[0]) === 'break';
    }
}

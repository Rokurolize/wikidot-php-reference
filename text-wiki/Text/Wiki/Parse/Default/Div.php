<?php
require_once __DIR__ . '/../../Internal/WikidotAttrNormalizer.php';
require_once __DIR__ . '/../../Internal/WikidotRecursiveScanner.php';

/**
 *
 * Parses divs.
 *
 * @category Text
 *
 * @package Text_Wiki
 *
 * @author Michal Frackowiak
 *
 * @license LGPL
 *
 * @version $Id$
 *
 */

/**
 *
 * Parses divs.
 *
 * @category Text
 *
 * @package Text_Wiki
 *
 * @author Michal Frackowiak
 *
 * @license LGPL
 *
 */

class Text_Wiki_Parse_Div extends Text_Wiki_Parse {

    /**
     *
     * The regular expression used to find source text matching this
     * rule. Group 2 is the scored alias marker ("_" for [[div_]]):
     * live and ftml recognize the standalone scored opener and render a
     * paragraph-stripped div, which the original Wikidot skeleton missed (the
     * Concatlines N1 residual). Group 3 is the attribute tail and group 4
     * the body; the recursive body match keeps first-closer discipline.
     *
     * @access public
     *
     * @var string
     *
     */
    public $regex = '/(\n)?\[\[div(_?)(\s.*?)?\]\] *\n((?:(?R)|.)*?)\[\[\/div\]\] */msi';

    /**
     * Wikidot normalizes every HTML attribute value by dropping control
     * characters and collapsing runs of whitespace to one space, with any
     * leading whitespace removed. This mirrors ftml's
     * normalize_wikidot_html_attribute_value.
     */
    function normalizeValue($value) {
        return Text_Wiki_Internal_WikidotAttrNormalizer::normalizeValue($value);
    }

    /**
     * Live user-id isolation collapses ASCII whitespace and prefixes "u-"
     * unless the value already begins with it; Unicode separator characters
     * are literal id characters, not whitespace; VT and FF are discarded
     * control bytes rather than whitespace.
     */
    function isolateId($value) {
        return Text_Wiki_Internal_WikidotAttrNormalizer::isolateId($value);
    }

    /**
     *
     * Generates a token entry for the matched text.  Token options are:
     *
     * 'text' => The full matched text, not including the <code></code> tags.
     *
     * @access public
     *
     * @param array &$matches The array of matches from parse().
     *
     * @return A delimited token number to be used as a placeholder in
     * the source text.
     *
     */

    function process($matches) {
        $score = isset($matches[2]) ? $matches[2] : '';
        $content = $matches[4];
        $attrText = isset($matches[3]) ? $matches[3] : '';
        $attr = $this->getAttrs(trim($attrText, " \t\n\r\0\x0B"));

        // Wikidot's div head keeps only class, id, style, role, type and
        // data-* attributes (case-sensitive names, data-* lowercased). The
        // original Wikidot kept only class and style and stripped hidden styles, both
        // of which live contradicts.
        // REFCORR127 (#212): live preserves authored-empty data-*="" attributes
        // unconditionally (matching Span, Anchor, and Tableadv after #121).
        $args = Text_Wiki_Internal_WikidotAttrNormalizer::parseStandardAttrs(
            $attr,
            array('keep_empty_data' => true)
        );

        $nestedEmptyOuterEndId = null;
        $nestedEmptyOuterStartId = null;
        if ($args === array()) {
            $delim = preg_quote($this->wiki->delim, '/');
            if (preg_match('/^' . $delim . '(\d+)' . $delim . '$/', trim($content), $pm)) {
                $endId = intval($pm[1]);
                $startId = $endId - 1;
                if (isset($this->wiki->tokens[$endId], $this->wiki->tokens[$startId])
                    && $this->wiki->tokens[$endId][0] === 'Div'
                    && $this->wiki->tokens[$startId][0] === 'Div'
                    && isset($this->wiki->tokens[$endId][1]['type'])
                    && $this->wiki->tokens[$endId][1]['type'] === 'end'
                    && isset($this->wiki->tokens[$startId][1]['type'])
                    && $this->wiki->tokens[$startId][1]['type'] === 'start'
                    && isset($this->wiki->tokens[$startId][1]['args'])
                    && $this->wiki->tokens[$startId][1]['args'] === array()
                    && isset($matches[6])) {
                    $openStart = intval($matches[6]);
                    $startPlaceholder = $this->wiki->delim . $startId . $this->wiki->delim;
                    $phLen = strlen($startPlaceholder);
                    $srcLen = strlen($this->wiki->source);
                    $outerStartPos = ($openStart >= $phLen)
                        ? strrpos($this->wiki->source, $startPlaceholder, $openStart - $phLen - $srcLen)
                        : false;
                    if ($outerStartPos !== false) {
                        $insideBefore = substr(
                            $this->wiki->source,
                            $outerStartPos + strlen($startPlaceholder),
                            $openStart - ($outerStartPos + strlen($startPlaceholder))
                        );
                        if (trim($insideBefore) === '') {
                            $nestedEmptyOuterEndId = $endId;
                            $nestedEmptyOuterStartId = $startId;
                        }
                    }
                }
            }
        }

        // REFCORR2 correction C-STAGE2-2: an empty div whose head
        // carries no effective attribute is suppressed on live, but
        // the suppressed pair still counts as a block boundary for
        // what follows: the text after it is not paragraph-wrapped
        // and a leading newline becomes a break (probes
        // muse-probe-refcorr2-divn-s5, s10, s11 and the R2
        // empty-plain and score-empty captures). The earlier
        // reference returned only the doubled leading newline and
        // claimed no tokens, which made the following text a fresh
        // paragraph. The pair is now claimed with a 'vanished' flag
        // and the renderer suppresses the tags instead. Record:
        // conformance-refphp/contain/CORRECTION-CSTAGE2-2.md.
        // REFCORR121: an attributeless div is suppressed on live
        // only when its body renders nothing. A paragraph run of >= 2 lines
        // that each hold an empty cross-line raw (sentinel byte) keeps the
        // wrapper: live renders <div><p><br /></p></div> (bank
        // gem-m4-live-results::2406_div_two_ml_raw; ftml 1.42.1 agrees).
        $rawLineRun = 0;
        if ($args === array() && trim(str_replace("\xFE\xFE", ' ', $content)) === '') {
            $run = 0;
            $max = 0;
            $lineRaw = false;
            $lineOther = false;
            $len = strlen($content);
            for ($i = 0; $i <= $len; $i++) {
                $ch = ($i < $len) ? $content[$i] : "\n";
                if ($ch === "\n") {
                    if ($lineOther) {
                        $run = 0;
                    } elseif ($lineRaw) {
                        $run++;
                        if ($run > $max) {
                            $max = $run;
                        }
                    } else {
                        $run = 0;
                    }
                    $lineRaw = false;
                    $lineOther = false;
                    continue;
                }
                if ($ch === "\xFE" && $i > 0 && $content[$i - 1] === "\xFE") {
                    $lineRaw = true;
                } elseif ($ch === "\xFE") {
                    // first byte of a sentinel pair (counted on the second)
                } elseif ($ch !== ' ' && $ch !== "\t" && $ch !== "\r") {
                    $lineOther = true;
                }
            }
            $rawLineRun = $max;
        }
        $vanished = (($args === array()) && trim(str_replace("\xFE\xFE", ' ', $content)) === '' && $rawLineRun < 2)
            || $nestedEmptyOuterEndId !== null;

        $startOpts = array('args' => $args, 'type' => ($vanished && $score !== '') ? 'start_vanished' : 'start');
        $endOpts = array('type' => 'end');
        if ($vanished) {
            $startOpts['vanished'] = true;
            $endOpts['vanished'] = true;
        }
        if ($score !== '') {
            $startOpts['scored'] = true;
            $endOpts['scored'] = true;
        }

        $start = $this->wiki->addToken($this->rule, $startOpts);
        $end = $this->wiki->addToken($this->rule, $endOpts);

        if ($nestedEmptyOuterEndId !== null) {
            if (!empty($this->wiki->tokens[$nestedEmptyOuterStartId][1]['scored'])) {
                $this->wiki->tokens[$nestedEmptyOuterStartId][1]['type'] = 'start_vanished';
            }
            $this->wiki->tokens[$nestedEmptyOuterStartId][1]['vanished'] = true;
            $this->wiki->tokens[$nestedEmptyOuterEndId][1]['vanished'] = true;
        }

        if ($score !== '') {
            $body = ltrim($content, "\r\n");
            // REFCORR213 (#505) + REFCORR216 (#517): strip leading and trailing
            // lines consisting solely of horizontal whitespace and/or empty-
            // rendering Comment tokens inside scored [[div_]] so Newline does
            // not emit a spurious leading or trailing <br />.
            $commentDelimQ = preg_quote($this->wiki->delim, '/');
            $commentOrSpaceLine = '(?:[ \t]|' . $commentDelimQ . '\d+' . $commentDelimQ . ')*';
            $isCommentOnlySegment = function ($seg) use ($commentDelimQ) {
                $rest = preg_replace_callback(
                    '/' . $commentDelimQ . '(\d+)' . $commentDelimQ . '/',
                    function ($m) {
                        $tok = isset($this->wiki->tokens[(int)$m[1]]) ? $this->wiki->tokens[(int)$m[1]] : null;
                        return ($tok !== null && $tok[0] === 'Comment') ? '' : $m[0];
                    },
                    $seg
                );
                return preg_match('/^[ \t\r\n]*$/', $rest) === 1;
            };
            while (preg_match('/\A(' . $commentOrSpaceLine . ')([\r\n]+|\z)/', $body, $cm)
                && ($cm[1] !== '' || $cm[2] !== '')
                && $isCommentOnlySegment($cm[1])) {
                if ($cm[2] === '' && strpos($cm[1], $this->wiki->delim) === false) {
                    break;
                }
                $body = substr($body, strlen($cm[0]));
            }
            $hadTrailingNl = (preg_match('/[\r\n]+$/', $body) === 1);
            while (preg_match('/([\r\n]+)(' . $commentOrSpaceLine . ')([\r\n]*)\z/', $body, $tcm)
                && $tcm[2] !== ''
                && $isCommentOnlySegment($tcm[2])) {
                $body = substr($body, 0, strlen($body) - strlen($tcm[0])) . ($hadTrailingNl ? "\n" : '');
            }
            if (preg_match('/[\r\n]+$/', $body)) {
                // #2625 + REFCORR295 (#852): a scored [[div_]] inline inside a `||`
                // simple table row or `: ` definition-list item must not retain a
                // trailing newline before the Div end token; otherwise Table.php
                // leaks `</div>||`, and Deflist.php terminates `</dd></dl>` before
                // `$end`, orphaning `</div>` outside `<dl>` (splitting consecutive
                // `: ` items, closing enclosing `[[collapsible]]` early, and turning
                // trailing text into `<br />` instead of `<p>`).
                $inlineTableCell = false;
                $inlineDeflist = false;
                $inlineList = false;
                if ($matches[1] === '') {
                    if (isset($matches[7])) {
                        $inlineTableCell = (bool)$matches[7];
                    }
                    if (isset($matches[8])) {
                        $inlineList = (bool)$matches[8];
                    }
                    if (isset($matches[6])) {
                        $openStart = intval($matches[6]);
                        $srcLen = strlen($this->wiki->source);
                        $lineStart = ($openStart > 0)
                            ? strrpos($this->wiki->source, "\n", $openStart - $srcLen - 1)
                            : false;
                        $lineStartPos = ($lineStart === false) ? 0 : $lineStart + 1;
                        if ($openStart - $lineStartPos >= 2) {
                            $lineLead = substr($this->wiki->source, $lineStartPos, 2);
                            if (!isset($matches[7]) && $lineLead === '||') {
                                $inlineTableCell = true;
                            } elseif ($lineLead === ': ') {
                                $inlineDeflist = true;
                            } elseif (!isset($matches[8])
                                && preg_match('/^ *[\*#] /', substr($this->wiki->source, $lineStartPos, $openStart - $lineStartPos)) === 1) {
                                $inlineList = true;
                            }
                        }
                    }
                }
                // REFCORR156 (#308): a scored [[div_]] whose final line before
                // [[/div]] is a `||` simple table row does not emit a trailing
                // newline before the Div end token on live Wikidot, so Table.php
                // consumes the end token in the trailing cell and leaves <div>
                // unclosed.
                $endsWithPipeRow = (preg_match('/(?:^|\n)\|\|[^\n]*\r?\n$/', $body) === 1);
                $body = rtrim($body, "\r\n") . (($inlineTableCell || $inlineDeflist || $inlineList || $endsWithPipeRow) ? '' : "\n");
            }
            return $matches[1] . $matches[1] . $start . $body . $end;
        }

        if (!empty($matches[5])) {
            $leadBreak = $this->wiki->addToken('Newline', array(), false, "\n");
            return $leadBreak . $start . "

" . $content . "

" . $end;
        }
        return $matches[1] . $matches[1] . $start . "

" . $content . "

" . $end;

    }

    function parse() {
        do {
            $oldSource = $this->wiki->source;
            $this->wiki->source = $this->_parseOnce($oldSource);
        } while ($oldSource != $this->wiki->source);
    }

    /**
     * Linear-time single pass matching the exact outermost (?R) pairs of
     * $this->regex without PCRE recursive backtracking wipes on long or
     * unbalanced [[div]] blocks (REFCORR15).
     */
    private function _parseOnce($src) {
        if (stripos($src, '[[div') === false || stripos($src, '[[/div]]') === false) {
            return $src;
        }
        $n = strlen($src);
        $events = array();
        $openDepth = 0;
        $cursor = 0;
        $noMoreOpenerEnd = false;
        while ($cursor < $n) {
            $opPos = $noMoreOpenerEnd ? false : stripos($src, '[[div', $cursor);
            $clPos = stripos($src, '[[/div]]', $cursor);
            if ($opPos === false && $clPos === false) {
                break;
            }
            if ($clPos !== false && ($opPos === false || $clPos < $opPos)) {
                if (preg_match('/\G\[\[\/div\]\] */i', $src, $cm, 0, $clPos)) {
                    $end = $clPos + strlen($cm[0]);
                    $events[] = array('type' => 'C', 'start' => $clPos, 'end' => $end);
                    if ($openDepth > 0) {
                        $openDepth--;
                    }
                    $cursor = $end;
                } else {
                    $cursor = $clPos + 8;
                }
            } else {
                // REFCORR123 (#184) + REFCORR137 (#244) + REFCORR150 (#280):
                // If an opener match swallowed `[[/div]]` at the end of its
                // DOTALL tail (e.g. `[[div ...]]...[[/div]]\n`), only accept it
                // when enough `[[/div]]` closers remain after the opener to
                // close both any enclosing open `[[div]]`s and this opener
                // (`>= $openDepth + 1`); otherwise reject it so the enclosing
                // `[[div]]` pairs with the swallowed `[[/div]]`.
                $matchedOp = (preg_match('/\G\[\[div(_?)(\s.*?)?\]\] *\n/msi', $src, $om, 0, $opPos) === 1);
                // REFCORR213 (#507): also detect [[/div]] swallowed mid-tail before a later `]]`.
                $swallowsClose = ($matchedOp && isset($om[2]) && preg_match('/\]\].*\[\[\/div(?:\]\]|$)/is', $om[2]) === 1);
                $acceptOp = $matchedOp;
                if ($swallowsClose) {
                    if ($openDepth > 0 && preg_match('/\[\[\/div$/i', $om[2]) === 1) {
                        // REFCORR222 (#551): inside an already-open [[div]]/[[div_]], a nested
                        // inline opener whose DOTALL scan terminates on [[/div]]\n is rejected
                        // so the enclosing div pairs with that [[/div]].
                        $acceptOp = false;
                    } else {
                        $evEndCheck = $opPos + strlen($om[0]);
                        $neededClosers = $openDepth + 1;
                        $foundClosers = 0;
                        $scanClose = $evEndCheck;
                        while ($foundClosers < $neededClosers) {
                            $nextClose = stripos($src, '[[/div]]', $scanClose);
                            if ($nextClose === false) {
                                break;
                            }
                            $foundClosers++;
                            $scanClose = $nextClose + 8;
                        }
                        $acceptOp = ($foundClosers >= $neededClosers);
                    }
                }
                if ($acceptOp) {
                    $leadNl = ($opPos > $cursor && $src[$opPos - 1] === "\n") ? "\n" : '';
                    $evStart = ($leadNl !== '') ? $opPos - 1 : $opPos;
                    $evEnd = $opPos + strlen($om[0]);
                    $events[] = array(
                        'type' => 'O',
                        'start' => $evStart,
                        'end' => $evEnd,
                        'leadNl' => $leadNl,
                        'underscore' => $om[1],
                        'attrs' => isset($om[2]) ? $om[2] : '',
                    );
                    $openDepth++;
                    $cursor = $evEnd;
                } else {
                    if (!$swallowsClose && preg_match('/\G\[\[div_?\s/i', $src, $_wsCheck, 0, $opPos)) {
                        $noMoreOpenerEnd = true;
                    }
                    $cursor = $opPos + 5;
                }
            }
        }
        $pairs = Text_Wiki_Internal_WikidotRecursiveScanner::pairEvents($events);
        if (empty($pairs)) {
            return $src;
        }
        $out = '';
        $lastCopied = 0;
        foreach ($pairs as $pair) {
            $openEv = $pair[0];
            $closeEv = $pair[1];
            $matches = array(
                substr($src, $openEv['start'], $closeEv['end'] - $openEv['start']),
                $openEv['leadNl'],
                $openEv['underscore'],
                $openEv['attrs'],
                substr($src, $openEv['end'], $closeEv['start'] - $openEv['end']),
            );
            if ($openEv['leadNl'] !== '') {
                $p = $openEv['start'];
                while ($p > 0) {
                    $ch = $src[$p - 1];
                    if ($ch === ' ' || $ch === "\t" || $ch === "\n" || $ch === "\r" || $ch === "\f") {
                        $p--;
                    } else {
                        break;
                    }
                }
                if ($p >= 7) {
                    $tail7 = strtolower(substr($src, $p - 7, 7));
                    if ($tail7 === '[[/ul]]' || $tail7 === '[[/ol]]') {
                        $matches[5] = true;
                    }
                }
            }
            $matches[6] = $openEv['start'];
            $gap = substr($src, $lastCopied, $openEv['start'] - $lastCopied);
            // REFCORR222 (#551): on live Wikidot, indented standalone [!-- ... --]
            // comments between consecutive [[div]] blocks leave only spaces that
            // Paragraph's inter-block whitespace consumes; strip Comment-token-only
            // gap lines so Newline does not emit a spurious <br /> between divs.
            if ($lastCopied > 0 && $openEv['leadNl'] !== '' && strpos($gap, $this->wiki->delim) !== false) {
                $gapDelimQ = preg_quote($this->wiki->delim, '/');
                $gapRest = preg_replace_callback(
                    '/' . $gapDelimQ . '(\d+)' . $gapDelimQ . '/',
                    function ($m) {
                        $tok = isset($this->wiki->tokens[(int)$m[1]]) ? $this->wiki->tokens[(int)$m[1]] : null;
                        return ($tok !== null && $tok[0] === 'Comment') ? '' : $m[0];
                    },
                    $gap
                );
                if (preg_match('/^[ \t\r\n]*$/', $gapRest) === 1) {
                    $gap = '';
                }
            }
            $out .= $gap;
            // REFCORR197 (#444): check the post-replacement current line in $out
            // so a second or later scored [[div_]] on the same `||` pipe-table
            // row (whose raw line began with `[[/div]] || `) is still recognized
            // as an inline table cell.
            $outLineStart = strrpos($out, "\n");
            $outLinePos = ($outLineStart === false) ? 0 : $outLineStart + 1;
            $outLinePrefix = substr($out, $outLinePos);
            $matches[7] = (strlen($outLinePrefix) >= 2
                && substr($outLinePrefix, 0, 2) === '||');
            $matches[8] = (preg_match('/^ *[\*#] /', $outLinePrefix) === 1);
            $out .= $this->process($matches);
            // REFCORR178 (#389): a scored explicit list ([[ul_]]/[[ol_]]) immediately
            // following [[/div]] on the next line (at top level or inside a blockquote)
            // suppresses the inter-block newline on live Wikidot so Newline does not
            // emit a spurious <br />. Pad the single newline to \n\n when a list closer
            // exists downstream.
            $afterClose = substr($src, $closeEv['end']);
            if (preg_match('/^\n[ \t]*\[\[(?:ul|ol)_(?:\s+[^\s\]][^\]]*)?\]\]/i', $afterClose) === 1
                && (stripos($afterClose, '[[/ul]]') !== false || stripos($afterClose, '[[/ol]]') !== false)) {
                $out .= "\n";
            }
            $lastCopied = $closeEv['end'];
        }
        if ($lastCopied === 0) {
            return $src;
        }
        return $out . substr($src, $lastCopied);
    }

}

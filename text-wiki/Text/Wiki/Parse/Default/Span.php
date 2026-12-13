<?php
require_once __DIR__ . '/../../Internal/WikidotAttrNormalizer.php';
require_once __DIR__ . '/../../Internal/WikidotRecursiveScanner.php';
require_once __DIR__ . '/../../Internal/WikidotInlineEdgeHelper.php';
require_once __DIR__ . '/../../Internal/TokenStream.php';

/**
 *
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
 * Parses for spans.
 *
 * Live Wikidot (settled by saved-page probes muse-probe-r2contain-span-p01
 * through p34 and by ftml's test/span wikidot pins) keeps only class, id,
 * style, role, type and data-* attributes on a span; every other key is
 * dropped, an empty value is omitted, id carries the user-id prefix u-, and
 * data-* keys are lower-cased. The original Wikidot implementation kept only class and
 * forced a style attribute into every token, and additionally stripped
 * visibility:hidden and display:none from style; live preserves both. A span
 * with no attributes and an empty (or whitespace-only) body is elided
 * entirely on live rather than emitting an empty element.
 *
 * @category Text
 *
 * @package Text_Wiki
 *
 * @author Michal Frackowiak
 *
 */

class Text_Wiki_Parse_Span extends Text_Wiki_Parse {

    /**
     *
     * The regular expression used to find source text matching this
     * rule. The inline %%...%% form is not a span on live (it is a
     * delayed runtime-placeholder form), so it is deliberately absent.
     *
     * @access public
     *
     * @var string
     *
     */

    public $regex = '/\[\[span(\s.[^\]]*)?\]\]((?:(?R)|.)*?)\[\[\/span\]\]/msi';

    /**
     * REFCORR13: the one attribute-value normalizer shared by Div, Span and
     * the Anchor attribute consumer. Drop the live-discarded C0 class D
     * (every byte below 0x20 except TAB 9, LF 10, CR 13 and ESC 27; DEL is
     * kept), collapse runs of space/tab/CR/LF to one space, and trim both
     * ends over the ctype_space / PCRE \s set. Live applies the same rule to
     * a Span's technical values; REFCORR12 left them raw, so class, data-*
     * and type carried authored leading/trailing spaces that live trims
     * (C-R5F-R1-1/2/3, C-R5F-S1-2). The id path keeps its own u- isolation.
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

    function process($matches, $scored = false, $suppressTrailHoist = false, $suppressLeadHoist = false) {

        // Live trims edge spaces of the span body on the same physical
        // line (probes p35/p36) but keeps them in the text flow outside
        // the element: a body of " as will ..." after a comma renders as
        // ", <span>as will ...</span>" on live, not ",<span>..." (the
        // package 2.1 holdout's span instance). Newlines are layout, not
        // edge spaces, so only horizontal whitespace is hoisted.
        $edge = Text_Wiki_Internal_WikidotInlineEdgeHelper::hoistHorizontalEdges(
            $matches[2],
            array('preserve_block_markers' => 'span')
        );
        // REFCORR192 (#438): when a scored [[span_]] follows a collapsed line
        // break, do not hoist leading inner horizontal whitespace outside <span>.
        // REFCORR190 (#425): when a scored [[span_]] collapses a trailing line
        // break, do not hoist trailing inner horizontal whitespace outside </span>.
        // REFCORR195 (#447, #449): scored [[span_]] never hoists trailing inner
        // horizontal whitespace outside </span>, and a whitespace-only scored
        // [[span_]] after a collapsed line break drops its hoisted lead space.
        // REFCORR218 (#526): scored [[span_]] never hoists leading inner
        // horizontal whitespace outside <span> either (attributed, unattributed,
        // or whitespace-only).
        $content = $edge['body'];
        $leadSpace = ($scored || $suppressLeadHoist) ? '' : $edge['lead'];
        $trailSpace = ($scored || $suppressTrailHoist) ? '' : $edge['trail'];
        $preservesBlockMarkerEdge = $edge['preserves_block_marker_edge'];

        $attrText = isset($matches[1]) ? $matches[1] : '';
        $attr = $this->getAttrs(trim($attrText, " \t\n\r\0\x0B"));
        $args = Text_Wiki_Internal_WikidotAttrNormalizer::parseStandardAttrs(
            $attr,
            array('keep_empty_data' => true)
        );
        // REFCORR30: an attributed horizontal-whitespace-only body is an
        // invisible atom on live, not a served empty element and not deleted
        // text. Keeping one token preserves the line position for
        // Newline/Paragraph while the renderer emits nothing. This is the
        // Span sibling of REFCORR29's whitespace-only Size atom. A truly
        // empty attributed span remains visible (test/span/empty-id-preserved),
        // while an unattributed one is still elided.
        // REFCORR94 (#2457): retain hoisted horizontal whitespace outside the
        // empty atom so inline `a[[span ...]]   [[/span]]b` preserves a
        // separating space (`a b`) while Tighten still trims standalone edges.
        // REFCORR221 (#539): Stage 2 Tidy preserves empty <span> elements that
        // carry an `id` attribute (`<span id="u-..."></span>`), so do not elide
        // horizontal-whitespace-only spans with `id` into an emptyAtom.
        if (preg_match('/\A[ \t]+\z/', $matches[2]) === 1 && !empty($args) && !isset($args['id'])) {
            return Text_Wiki_Internal_WikidotInlineEdgeHelper::emptyAtom(
                $this->wiki, $this->rule, $leadSpace
            );
        }
        if (trim($content) === '' && $content !== "\n" && empty($args)) {
            if (preg_match('/\A\n{2,}\z/', $content) === 1) {
                return $content;
            }
            return Text_Wiki_Internal_WikidotInlineEdgeHelper::emptyAtom(
                $this->wiki, $this->rule, $leadSpace, $trailSpace
            );
        }
        $options = array('args' => $args, 'type' => 'start');
        if ($leadSpace !== '') {
            $options['edge_lead'] = $leadSpace;
        }
        if ($scored) {
            $options['scored'] = true;
        }

        $endOptions = array('type' => 'end');
        if ($trailSpace !== '') {
            $endOptions['edge_trail'] = $trailSpace;
        } elseif ($preservesBlockMarkerEdge) {
            $endOptions['preserve_trailing_edge'] = true;
        }
        if ($scored) {
            $endOptions['scored'] = true;
        }
        $start = $this->wiki->addToken($this->rule, $options);
        $end = $this->wiki->addToken($this->rule, $endOptions);

        return $leadSpace . $start . $content . $end . $trailSpace;

    }

    function parse() {
        // REFCORR95 (#2501): tokenize scored [[span_...]]...[[/span]] before
        // Div and Center block rules run, consuming surrounding line breaks so
        // [[div]]\n[[span_]]100[[/span]]\n[[/div]] and [[span_]]100[[/span]]\n= H =
        // stay inline on live Wikidot.
        $this->tokenizeScoredSpansEarly();
        $scanConfig = array(
            'open_prefix' => '[[span',
            'open_regex' => '/\G\[\[span(\s.[^\]]*)?\]\]/si',
            'close_needle' => '[[/span]]',
            'close_regex' => '/\G\[\[\/span\]\]/i',
        );
        do {
            $oldSource = $this->wiki->source;
            $this->wiki->source = Text_Wiki_Internal_WikidotRecursiveScanner::scanPaired(
                $oldSource, $scanConfig, array($this, 'process')
            );
        } while ($oldSource != $this->wiki->source);
    }

    protected function tokenizeScoredSpansEarly() {
        if (stripos($this->wiki->source, '[[span_') === false) {
            return;
        }
        // REFCORR102 (#122): match only literal whitespace/newlines around
        // scored [[span_...]]...[[/span]] rather than crossing already-
        // tokenized block boundaries (such as Blockquote/Anchor tokens), so
        // `> [[span_]]quote[[/span]]\n\n: term : def` keeps the `\n\n` after
        // the blockquote end token intact. Also preserve the trailing line
        // break when the scored span ends a Deflist (`: ...`) line so
        // subsequent Deflist lines still match (REFCORR114 / refcorr108::ak-016
        // proves native List `* ` / `# ` lines do NOT preserve the trailing
        // line break — scored `[[span_]]` joins the following line into the
        // same `<li>`).
        // REFCORR138 (#245): balance nested plain `[[span]]...[[/span]]` as
        // well as nested scored `[[span_]]...[[/span]]` so a scored opener
        // wrapping a plain `[[span]]` pairs with its matching outer closer
        // rather than emitting crossed tokens.
        // REFCORR273 (#761): require at least one char after whitespace in scored
        // [[span_...]] (matching unscored [[span(\s.[^\]]*)?]]), so single-space
        // [[span_ ]] stays literal on live while [[span_  ]] / [[span_\t]] match.
        $tagPattern = '/\[\[span_((?:\s.[^\]]*)?)\]\]|\[\[span(?:\s.[^\]]*)?\]\]|\[\[\/span\]\]/is';
        do {
            $oldSource = $this->wiki->source;
            if (stripos($oldSource, '[[span_') === false) {
                break;
            }
            if (!preg_match_all($tagPattern, $oldSource, $events, PREG_OFFSET_CAPTURE | PREG_SET_ORDER)) {
                break;
            }
            // REFCORR176 (#392): precompute remaining [[/span]] closers after
            // each event so we only push an opener when enough closers remain
            // for both it and all enclosing open frames (matching PCRE (?R)
            // backtracking where an unclosed inner [[span]]/[[span_]] stays
            // literal so the outer opener pairs with [[/span]]).
            $evCount = count($events);
            $remCloses = array_fill(0, $evCount + 1, 0);
            for ($idx = $evCount - 1; $idx >= 0; $idx--) {
                $isClose = (strncasecmp($events[$idx][0][0], '[[/span]]', 9) === 0);
                $remCloses[$idx] = $remCloses[$idx + 1] + ($isClose ? 1 : 0);
            }
            $stack = array();
            $innermost = array();
            $plainSpanCloseEnds = array();
            for ($idx = 0; $idx < $evCount; $idx++) {
                $ev = $events[$idx];
                $tag = $ev[0][0];
                $off = $ev[0][1];
                $len = strlen($tag);
                if (strncasecmp($tag, '[[/span]]', 9) === 0) {
                    if (empty($stack)) {
                        continue;
                    }
                    $open = array_pop($stack);
                    if ($open['scored']) {
                        if (!$open['has_inner_scored']) {
                            $innermost[] = array(
                                'open_start' => $open['start'],
                                'body_start' => $open['end'],
                                'attr' => $open['attr'],
                                'close_start' => $off,
                                'close_end' => $off + $len,
                            );
                        }
                        if (!empty($stack)) {
                            $stack[count($stack) - 1]['has_inner_scored'] = true;
                        }
                    } else {
                        $plainSpanCloseEnds[$off + $len] = true;
                        if ($open['has_inner_scored'] && !empty($stack)) {
                            $stack[count($stack) - 1]['has_inner_scored'] = true;
                        }
                    }
                } else {
                    if ($remCloses[$idx + 1] < count($stack) + 1) {
                        continue;
                    }
                    $isScored = (strncasecmp($tag, '[[span_', 7) === 0);
                    $stack[] = array(
                        'scored' => $isScored,
                        'start' => $off,
                        'end' => $off + $len,
                        'attr' => ($isScored && isset($ev[1][0])) ? $ev[1][0] : '',
                        'has_inner_scored' => false,
                    );
                }
            }
            if (empty($innermost)) {
                break;
            }
            $out = '';
            $cursor = 0;
            $srcLen = strlen($oldSource);
            $prevTrailCollapsed = false;
            foreach ($innermost as $pair) {
                $leadStart = $pair['open_start'];
                while ($leadStart > $cursor) {
                    $ch = $oldSource[$leadStart - 1];
                    if ($ch === ' ' || $ch === "\t" || $ch === "\r" || $ch === "\n") {
                        $leadStart--;
                    } else {
                        break;
                    }
                }
                $trailEnd = $pair['close_end'];
                while ($trailEnd < $srcLen) {
                    $ch = $oldSource[$trailEnd];
                    if ($ch === ' ' || $ch === "\t" || $ch === "\r" || $ch === "\n") {
                        $trailEnd++;
                    } else {
                        break;
                    }
                }
                $full = substr($oldSource, $leadStart, $trailEnd - $leadStart);
                $leadRaw = substr($oldSource, $leadStart, $pair['open_start'] - $leadStart);
                $bodyRaw = substr($oldSource, $pair['body_start'], $pair['close_start'] - $pair['body_start']);
                $trailRaw = substr($oldSource, $pair['close_end'], $trailEnd - $pair['close_end']);
                $out .= substr($oldSource, $cursor, $leadStart - $cursor);
                $prevCollapsedIntoHere = ($prevTrailCollapsed && $leadStart === $cursor && $leadRaw === '');
                $trailCollapsedHere = false;
                $replaced = $this->replaceScoredSpanEarly(array(
                    array($full, $leadStart),
                    array($leadRaw, $leadStart),
                    array($pair['attr'], $pair['open_start'] + 7),
                    array($bodyRaw, $pair['body_start']),
                    array($trailRaw, $pair['close_end']),
                ), $oldSource, !empty($plainSpanCloseEnds[$leadStart]), $prevCollapsedIntoHere, $trailCollapsedHere);
                // REFCORR215 (#522): when $trailRaw was preserved (not collapsed),
                // leave it in the unconsumed tail at $pair['close_end'] so an
                // immediately following [[span_]] still sees it as $leadRaw and
                // collapses any line break while keeping leading horizontal space.
                if (!$trailCollapsedHere && $trailRaw !== '') {
                    $out .= substr($replaced, 0, strlen($replaced) - strlen($trailRaw));
                    $cursor = $pair['close_end'];
                } else {
                    $out .= $replaced;
                    $cursor = $trailEnd;
                }
                $prevTrailCollapsed = $trailCollapsedHere;
            }
            $out .= substr($oldSource, $cursor);
            $this->wiki->source = $out;
        } while ($oldSource !== $this->wiki->source);
    }

    protected function earlyRunHasBreak($run) {
        return (strpos($run, "\n") !== false || strpos($run, "\r") !== false);
    }

    protected function replaceScoredSpanEarly($matches, $source, $afterPlainSpanClose = false, $prevCollapsedIntoHere = false, &$trailCollapsedOut = false) {
        $full = $matches[0][0];
        $fullOffset = $matches[0][1];
        $leadRaw = $matches[1][0];
        $attrRaw = $matches[2][0];
        $bodyRaw = $matches[3][0];
        $trailRaw = $matches[4][0];

        // REFCORR146 (#268): preserve trailing horizontal whitespace from the
        // preceding line before the collapsed line break, while still
        // discarding the break and any indentation on the [[span_]] line.
        // REFCORR181 (#405): when immediately preceded by a matched plain
        // [[span]]...[[/span]] closer, preserve the line break so the preceding
        // plain span retains its <p> or <br /> separation on live Wikidot.
        $leadCollapsed = false;
        $firstBreak = strcspn($leadRaw, "\r\n");
        // REFCORR212 (#506): when horizontal whitespace separates a preceding
        // plain [[/span]] from the line break (`[[span]]a[[/span]]   \n[[span_]]b[[/span]]`),
        // live still collapses the line break while keeping the horizontal space.
        if ($this->earlyRunHasBreak($leadRaw) && (!$afterPlainSpanClose || $firstBreak > 0)) {
            $lead = ($firstBreak > 0) ? substr($leadRaw, 0, $firstBreak) : '';
            $leadCollapsed = true;
        } else {
            $lead = $leadRaw;
            if ($prevCollapsedIntoHere) {
                $leadCollapsed = true;
            } elseif ($leadRaw === '' && $fullOffset > 0 && $source[$fullOffset - 1] === $this->wiki->delim) {
                $delimQ = preg_quote($this->wiki->delim, '/');
                if (preg_match('/' . $delimQ . '([0-9]+)' . $delimQ . '\z/', substr($source, 0, $fullOffset), $pm) === 1) {
                    $ptok = isset($this->wiki->tokens[(int)$pm[1]]) ? $this->wiki->tokens[(int)$pm[1]] : null;
                    if ($ptok !== null && $ptok[0] === 'Anchor' && !empty($ptok[1]['scored_collapsed_trail_break'])) {
                        $leadCollapsed = true;
                    }
                }
            }
        }
        // REFCORR97 (U1 p01a/b/c, p10): when horizontal whitespace follows
        // `[[/span]]` before the line break, live preserves the line break
        // (and paragraph/list terminator) rather than collapsing it.
        $trailHasLeadSpace = (strlen($trailRaw) > 0 && ($trailRaw[0] === ' ' || $trailRaw[0] === "\t"));
        $afterOffset = $fullOffset + strlen($full);
        $afterRule = null;
        $afterType = null;
        if ($afterOffset < strlen($source) && $source[$afterOffset] === $this->wiki->delim) {
            $parsedAfter = Text_Wiki_Internal_TokenStream::placeholderAt(
                $source, $afterOffset, $this->wiki->delim
            );
            if ($parsedAfter !== null && isset($this->wiki->tokens[$parsedAfter[0]])) {
                $afterTok = $this->wiki->tokens[$parsedAfter[0]];
                $afterRule = $afterTok[0];
                $afterType = isset($afterTok[1]['type']) ? $afterTok[1]['type'] : null;
            }
        }
        // REFCORR195 (#450): do not treat a Blockquote start token as a preserved
        // native-list boundary; live collapses the break so List swallows <blockquote>.
        $afterIsBqStart = ($afterRule === 'Blockquote' && $afterType === 'start');
        $listLineBoundary = ($afterOffset === strlen($source)
            || ($source[$afterOffset] === $this->wiki->delim
                && !$afterIsBqStart));
        $onLineFramedBlock = false;
        // REFCORR288 (#822): only preserve trailing break for List/Deflist framing
        // when the scored [[span_]] closes on the same line it opened; if $bodyRaw
        // spans a line break (e.g. into a `> ` blockquote), the List/Deflist line
        // already terminated inside $bodyRaw.
        if (!$this->earlyRunHasBreak($leadRaw) && !$this->earlyRunHasBreak(trim($bodyRaw, "\r\n"))) {
            $lineStart = ($fullOffset > 0)
                ? strrpos($source, "\n", $fullOffset - strlen($source) - 1)
                : false;
            $linePrefix = ($lineStart === false)
                ? substr($source, 0, $fullOffset)
                : substr($source, $lineStart + 1, $fullOffset - $lineStart - 1);
            $lineBeforeSpan = $linePrefix . $leadRaw;
            // REFCORR114 (refcorr108::ak-016): preserve trailing newline on
            // Deflist (`: `) lines always, and on native List (`* ` / `# `)
            // lines at EOF or immediately before an already-tokenized block
            // boundary (e.g. `> # [[span_]]x[[/span]]` / ak-036). When another
            // text line follows, live Wikidot consumes the trailing newline
            // after `[[span_]]` and joins it into the `<li>`.
            // REFCORR184 (#413): when scored [[a_ ...]] ended on this line
            // (e.g. `[[a_]]\n* item A\n* item B\n[[/a]]` followed by `[[span_]]`
            // at EOF), do not preserve the trailing newline for List matching.
            $afterScoredAnchor = false;
            if (!empty($this->wiki->vars['scored_anchors'])) {
                $delimQ = preg_quote($this->wiki->delim, '/');
                if (preg_match('/(' . $delimQ . '[0-9]+' . $delimQ . ')[ \t]*\z/', $lineBeforeSpan, $am) === 1
                    && isset($this->wiki->vars['scored_anchors'][$am[1]])) {
                    $afterScoredAnchor = true;
                }
            }
            // REFCORR195 (#446): on Deflist (`: `) lines, only preserve the
            // trailing newline at EOF, before an already-tokenized block
            // boundary, across a blank line (\n\n, pinned by REFCORR102), or
            // before another `: ` deflist line; single-newline plain prose on
            // the following line joins into <dd>, matching live Wikidot.
            // REFCORR212 (#504, #508): a multiline scored [[span_]] on a `: `
            // Deflist line does not preserve its trailing break before a
            // following `: ` line or blank line, and a following Blockquote
            // start token (whose own leading `\n\n` inflates `$trailRaw`)
            // never qualifies as a preserved blank-line Deflist boundary.
            // REFCORR215 (#521): live collapses trailing \n / \n\n after scored
            // [[span_]] on `: ` Deflist lines just as on native `* ` / `# ` list
            // lines, preserving only `$listLineBoundary` (superseding synthetic
            // refcorr102::p19_deflist_two_items / p19_deflist_then_para and
            // refcorr114::ak016_ctrl_deflist_two_items).
            // REFCORR334 (#978): an inline Anchor:start token (`[[a ...]]`) is not
            // a block boundary; scored [[span_]] collapses the trailing newline
            // before Anchor:start on `* `/`# `/`: ` lines just as on live Wikidot.
            $tokenBoundary = ($afterOffset < strlen($source)
                && $source[$afterOffset] === $this->wiki->delim
                && !$afterIsBqStart
                && !($afterRule === 'Anchor' && $afterType === 'start'));
            // REFCORR302 (#880): live Wikidot collapses the trailing EOF newline
            // on native `* ` / `# ` list lines ending in scored `[[span_]]` (so
            // `* y [[span_]]z[[/span]]` and `# bar\n# [[span_]]baz[[/span]]` at EOF
            // stay unwrapped without `<ul>`/`<ol>`), preserving only `$tokenBoundary`
            // (e.g. `> # [[span_]]x[[/span]]` before a Blockquote end token).
            $onLineFramedBlock = (($tokenBoundary && strpos($lineBeforeSpan, ': ') === 0)
                || ($tokenBoundary && !$afterScoredAnchor && preg_match('/^[ \t]*[*#]+ /', $lineBeforeSpan) === 1));
        }
        // REFCORR198 (#451) + REFCORR311 (#908): Horiz and Heading are both
        // handled by Paragraph's block-lead check, so scored [[span_]] collapses
        // trailing line breaks before Heading just as on live Wikidot.
        $trailCollapsed = (!$trailHasLeadSpace && !$onLineFramedBlock
            && $this->earlyRunHasBreak($trailRaw));
        $trailCollapsedOut = $trailCollapsed;
        $trail = $trailCollapsed ? '' : $trailRaw;
        // REFCORR146 (#268): strip trailing horizontal whitespace between the
        // scored opener and its immediate line break so `[[span_ ...]] \n...`
        // does not leave a leading newline that Newline renders as `<br />`.
        $inner = trim(preg_replace('/\A[ \t]*(?=\r|\n)/', '', $bodyRaw), "\r\n");
        // REFCORR215 (#518): strip leading/trailing empty-rendering Comment
        // tokens (indented standalone [!-- ... --] lines) and their adjacent
        // line breaks at the edges of scored [[span_]] so Newline does not
        // emit spurious <br /> tags.
        $commentDelimQ = preg_quote($this->wiki->delim, '/');
        while (preg_match('/\A' . $commentDelimQ . '(\d+)' . $commentDelimQ . '[ \t]*[\r\n]+/', $inner, $cm)
            && isset($this->wiki->tokens[(int)$cm[1]])
            && $this->wiki->tokens[(int)$cm[1]][0] === 'Comment') {
            $inner = substr($inner, strlen($cm[0]));
        }
        while (preg_match('/[\r\n]+' . $commentDelimQ . '(\d+)' . $commentDelimQ . '[ \t]*\z/', $inner, $cm)
            && isset($this->wiki->tokens[(int)$cm[1]])
            && $this->wiki->tokens[(int)$cm[1]][0] === 'Comment') {
            $inner = substr($inner, 0, strlen($inner) - strlen($cm[0]));
        }
        $inner = trim($inner, "\r\n");
        $span = $this->process(array(
            $full,
            $attrRaw,
            $inner
        ), true, $trailCollapsed, $leadCollapsed);
        return $lead . $span . $trail;
    }

}

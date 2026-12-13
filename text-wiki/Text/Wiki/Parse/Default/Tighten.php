<?php

require_once __DIR__ . '/../../Internal/TokenTraits.php';
require_once __DIR__ . '/../../Internal/TokenStream.php';

/**
*
* The rule removes all remaining newlines and performs the final
* output-shaping pass over the residual source text.
*
* @category Text
*
* @package Text_Wiki
*
* @author Paul M. Jones <pmjones@php.net>
*
* @license LGPL
*
* @version $Id$
*
*/

/**
*
* The rule removes all remaining newlines and performs the final
* output-shaping pass over the residual source text.
*
* @category Text
*
* @package Text_Wiki
*
* @author Paul M. Jones <pmjones@php.net>
*
* @license LGPL
*
*/

class Text_Wiki_Parse_Tighten extends Text_Wiki_Parse {

    /**
    *
    * Apply tightening directly to the source text.
    *
    * This is the last parse rule, so every other rule has already replaced
    * its own body with a token placeholder. What is left in the source is
    * ordinary text plus token delimiters, which makes this the one place
    * where whole-document output shaping can be applied without touching a
    * construct's own content. Three operations are owed to live here; the
    * original Wikidot rule had only the first.
    *
    * Newline removal is the original Wikidot behavior and stays as it was: it drops
    * the framework's leading and trailing padding newlines. Block renderers
    * emit their own inter-block newlines afterwards, so this cannot erase a
    * paragraph or a line break.
    *
    * Live's WikiTransformation::purifyHtml (the libtidy pass) folds a
    * horizontal whitespace run to one space in rendered text. Live probes
    * muse-probe-r2in3-tighten-tighten18, -tighten19, -tighten22 and
    * -tighten23 (a  b, a   b, a\t\tb and a \t b) each render as <p>a b</p>
    * on the saved page, and ftml's legacy-layout dumper agrees. Because
    * bodies are already tokenized, this fold reaches only residual text; a
    * double space inside [[code]] stays inside a token placeholder and is
    * preserved, as live and ftml both require (adhoc case adh02).
    *
    * Live also moves edge spaces out of an inline color scope rather than
    * leaving them inside the span: a space just after a color opener is
    * hoisted to before the opener, and a space just before a color closer
    * is ejected to after the closer. At a paragraph edge the hoisted or
    * ejected space is then dropped. Live probes tighten40 through tighten44
    * settle this, the frozen ftml fixtures span/leading-space and
    * color/whitespace-only-body-span-open-hoist pin it, and the color
    * owner's probe c53 settles the ejected-space-followed-by-text shape,
    * which the verify-cases.jsonl v01 record reproduces.
    *
    * Finally, a space exposed at a paragraph or line-break edge by a later
    * rule's token deletion, or left after a break by an authored leading
    * space, is trimmed here. The Paragraph rule trims its source run before
    * the Underline rule deletes an empty ____ pair, so a plain trailing
    * space is removed but the space the deletion exposes is not; live
    * probes tighten51 and tighten53 settle the paragraph edges and tighten14
    * and tighten56 settle the break edges. This is the whitespace component
    * of the Underline section's p02 residual, and it is owned by this final
    * pass rather than by Underline.
    *
    * @access public
    *
    */

    function parse()
    {
        $source = $this->wiki->source;

        // Original Wikidot behavior: remove all remaining newlines.
        $source = str_replace("\n", '', $source);

        $delim = $this->wiki->delim;
        $hasUfffd = strpos($source, "\xEF\xBF\xBD") !== false;

        // Single pass over tokens to gather all Tighten sets and gate
        // expensive segment-splitting passes when no candidate tokens exist.
        $hoistStart = array();
        $ejectEnd = array();
        $trimAfter = array();
        $trimBefore = array();
        $hasInvisibleContainerCandidate = false;

        foreach ($this->wiki->tokens as $tid => $tok) {
            if (! is_array($tok)) {
                continue;
            }
            $rule = $tok[0];
            if (Text_Wiki_Internal_TokenTraits::isEdgeSpaceHoistRule($rule)) {
                if (Text_Wiki_Internal_TokenTraits::shouldHoistLeadingEdgeSpace($tok)) {
                    $hoistStart[(int)$tid] = true;
                } elseif (Text_Wiki_Internal_TokenTraits::shouldEjectTrailingEdgeSpace($tok)) {
                    $ejectEnd[(int)$tid] = true;
                }
            }
            if ($rule === 'Newline') {
                $trimAfter[(int)$tid] = true;
                $trimBefore[(int)$tid] = true;
            } elseif ($rule === 'Break' && !empty($tok[1]['trim_preceding_space'])) {
                $trimBefore[(int)$tid] = true;
            } elseif ($rule === 'List' && isset($tok[1]['type'])
                && substr($tok[1]['type'], -9) === '_item_end') {
                $trimBefore[(int)$tid] = true;
            } elseif ($rule === 'Paragraph') {
                $type = Text_Wiki_Internal_TokenTraits::tokenType($tok);
                if ($type === 'start') {
                    $trimAfter[(int)$tid] = true;
                } elseif ($type === 'end') {
                    $trimBefore[(int)$tid] = true;
                }
            } elseif (!$hasInvisibleContainerCandidate && !$hasUfffd && isset($tok[1]['type'])) {
                $t = $tok[1]['type'];
                if ($rule === 'Heading'
                    && ($t === 'start' || $t === 'start-notoc')
                    && empty($tok[1]['empty'])) {
                    $hasInvisibleContainerCandidate = true;
                } elseif ($t === 'start') {
                    if (($rule === 'Div' && empty($tok[1]['vanished']) && Text_Wiki_Internal_TokenTraits::isInvisibleDivContainer($tok))
                        || ($rule === 'Span' && Text_Wiki_Internal_TokenTraits::isInvisibleSpanContainer($tok))) {
                        $hasInvisibleContainerCandidate = true;
                    }
                }
            }
        }

        // Fold residual horizontal whitespace runs to one space. Token
        // delimiters hold no spaces or tabs, so tokenized bodies survive.
        if (strpos($source, '  ') !== false || strpos($source, "\t") !== false) {
            $source = preg_replace('/[ \t]+/', ' ', $source);
        }

        // Move an edge space out of an inline scope. Hoisting the leading
        // space to before the opener and ejecting the trailing space to after
        // the closer is what live's Stage 2 repair does; the paragraph-edge
        // pass below drops the space when the scope sits at a paragraph
        // boundary. REFCORR34 extends the color owner's settled move to
        // Span/Size and the paired inline markers, and repeats it because a
        // space leaving an inner span can be exposed immediately inside an
        // outer strong/emphasis scope and must propagate outward as well.
        $dq = preg_quote($delim, '/');
        if ((!empty($hoistStart) || !empty($ejectEnd))
            && strpos($source, ' ') !== false
            && strpos($source, $delim) !== false) {
            $hoistRegex = '/' . $dq . '(\d+)' . $dq . ' /';
            $ejectRegex = '/ ' . $dq . '(\d+)' . $dq . '/';
            // L1e B1: the fixed 8-pass bound broke at nesting depth >= 9
            // (a space crosses one placeholder per pass). Bound by token
            // count instead; the no-change break below still fires first
            // for every shallower document, so output is unchanged there.
            $maxEdgePasses = max(8, count($this->wiki->tokens) + 2);
            for ($edgePass = 0; $edgePass < $maxEdgePasses; $edgePass++) {
                $beforeEdgePass = $source;
                if (!empty($hoistStart)) {
                    $source = preg_replace_callback(
                        $hoistRegex,
                        function ($m) use ($hoistStart, $delim) {
                            return isset($hoistStart[(int)$m[1]])
                                ? (' ' . $delim . $m[1] . $delim)
                                : $m[0];
                        },
                        $source
                    );
                }
                if (!empty($ejectEnd)) {
                    $source = preg_replace_callback(
                        $ejectRegex,
                        function ($m) use ($ejectEnd, $delim) {
                            return isset($ejectEnd[(int)$m[1]])
                                ? ($delim . $m[1] . $delim . ' ')
                                : $m[0];
                        },
                        $source
                    );
                }
                if ($source === $beforeEdgePass) {
                    break;
                }
            }
        }

        // No second whitespace fold after hoisting/ejecting: a hoist-created
        // double space in a text node is folded by the unconditional Stage 2
        // libtidy pass (final renders are byte-identical with and without this
        // fold; only Stage 1 render-raw retains the double space), and the
        // edge-trim segment pass below only inspects leading/trailing runs,
        // which a doubled interior space does not affect.

        // Record paragraphs holding >= 2 space-separated standalone empty
        // inline elements before edge-space trimming strips the separating
        // space (REFCORR341): on live, Stage 2 libtidy prunes both empty
        // inline elements while keeping the enclosing <div><p></p></div>.
        $spacedEmptyInlineParagraphs = $hasInvisibleContainerCandidate
            ? $this->findSpacedEmptyInlineParagraphs($source)
            : array();

        // L1e B3: the regex trims above require the space immediately
        // beside the edge token, so a direct-invisible placeholder (an
        // empty Span/Size atom) between the edge and the space blocks the
        // trim. Run the segment pass for that intervening-invisible case.
        $source = $this->trimEdgeSpacesThroughInvisible($source, $trimAfter, $trimBefore);

        // REFCORR84: propagation of invisible-only content is a final
        // parse-stream property, not a property of one authoring rule. Later
        // rules can delete a construct after an outer rule has already owned
        // it (the empty teletype pair inside a div), and an inner empty atom
        // can already be tokenized when an outer span or div scans. Once every
        // rule has run, an attributeless div or span whose remaining content
        // is only zero-output atoms and empty paragraph shells has no element
        // on live. Suppress that container here without deleting empty
        // paragraphs generally: a standalone empty paragraph and one inside
        // an attributed div are established neighboring behavior.
        if ($hasInvisibleContainerCandidate) {
            $source = $this->suppressInvisibleOnlyContainers($source, $spacedEmptyInlineParagraphs);
        }

        $this->wiki->source = $source;
    }

    /**
     * L1e B3: edge-space trim through direct-invisible placeholders.
     * After a $trimAfter token (or before a $trimBefore token), skip any
     * run of direct-invisible token segments and all-space text segments,
     * stripping the horizontal space at the first real text segment.
     * A visible token stops the scan, so authored spaces beside visible
     * content are preserved exactly as the regex trims above leave them.
     */
    protected function trimEdgeSpacesThroughInvisible($source, $trimAfter, $trimBefore) {
        // Literal-U+FFFD recovery owns placeholder adjacency and can leak
        // token indexes (Wiki.php renderLiteralUfffdRecovery); deleting
        // the space beside a placeholder here would manufacture that
        // adjacency. Mirror suppressInvisibleOnlyContainers' gate.
        if (strpos($source, "\xEF\xBF\xBD") !== false) {
            return $source;
        }
        if ((empty($trimAfter) && empty($trimBefore))
            || strpos($source, ' ') === false
            || strpos($source, $this->wiki->delim) === false) {
            return $source;
        }
        $segments = Text_Wiki_Internal_TokenStream::splitSegments($source, $this->wiki->delim);
        $count = count($segments);
        $changed = false;
        for ($i = 0; $i < $count; $i++) {
            if (!isset($segments[$i]['token'])) {
                continue;
            }
            $tid = $segments[$i]['token'];
            if (!empty($trimAfter) && isset($trimAfter[$tid])) {
                $j = $i + 1;
                while ($j < $count) {
                    if (isset($segments[$j]['token'])
                        && $this->isDirectInvisibleResidualToken($segments[$j]['token'])) {
                        $j++;
                        continue;
                    }
                    if (isset($segments[$j]['text'])) {
                        $new = preg_replace('/^[ \t]+/', '', $segments[$j]['text']);
                        if ($new !== $segments[$j]['text']) {
                            $segments[$j]['text'] = $new;
                            $changed = true;
                        }
                        if ($new === '') {
                            $j++;
                            continue;
                        }
                    }
                    break;
                }
            }
            if (!empty($trimBefore) && isset($trimBefore[$tid])) {
                $j = $i - 1;
                while ($j >= 0) {
                    if (isset($segments[$j]['token'])
                        && $this->isDirectInvisibleResidualToken($segments[$j]['token'])) {
                        $j--;
                        continue;
                    }
                    if (isset($segments[$j]['text'])) {
                        $new = preg_replace('/[ \t]+$/', '', $segments[$j]['text']);
                        if ($new !== $segments[$j]['text']) {
                            $segments[$j]['text'] = $new;
                            $changed = true;
                        }
                        if ($new === '') {
                            $j--;
                            continue;
                        }
                    }
                    break;
                }
            }
        }
        if (!$changed) {
            return $source;
        }
        return Text_Wiki_Internal_TokenStream::joinSegments($segments, array(), $this->wiki->delim);
    }

    /**
     * Whether this placeholder is already known to render zero bytes. The
     * list is deliberately limited to token forms whose renderer or owning
     * correction has already settled that behavior; it is not a generic
     * guess that every unpaired or unfamiliar token is invisible.
     */
    protected function isDirectInvisibleResidualToken($tid) {
        if (!isset($this->wiki->tokens[$tid])) {
            return false;
        }
        return Text_Wiki_Internal_TokenTraits::isDirectInvisibleToken($this->wiki->tokens[$tid]);
    }

    protected function residualToken($segments, $index) {
        return Text_Wiki_Internal_TokenStream::tokenAt($segments, $index, $this->wiki->tokens);
    }

    /**
     * Find the owned end token of a start/end pair inside a segment range.
     * Div, Span and Paragraph allocate their end token immediately after
     * their start token, so the owned end id is start+1 even when nested
     * constructs allocated later sit between the two placeholders. Malformed
     * div compositions can interleave one pair's end with another pair; using
     * the owned id rather than the next same-rule end avoids treating that
     * crossing as a new empty pair.
     */
    protected function residualPairEnd($segments, $startIndex, $limitIndex) {
        return Text_Wiki_Internal_TokenStream::findOwnedPairEnd(
            $segments,
            $startIndex,
            $limitIndex,
            $this->wiki->tokens
        );
    }

    /**
     * Whether a byte range inside a container contributes no rendered
     * element or text. Paragraph shells are transparent only for this
     * containment test: they are not removed at top level, but an otherwise
     * empty attributeless div does not become visible merely because an
     * erased inline construct left one behind. Attributed span/div start-end
     * pairs are visible elements even when their own bodies are empty.
     */
    protected function isInvisibleResidualRange($segments, $startIndex, $endIndex, $depth = 0) {
        if ($depth > 24) {
            return false;
        }
        for ($i = $startIndex; $i <= $endIndex; $i++) {
            if (isset($segments[$i]['text'])) {
                // L1e B2: a space/tab-only residual segment (the leadSpace
                // an empty atom emits) is invisible here too, mirroring
                // suppressEmptyInlineParagraphs above; real text is visible.
                if (preg_match('/\A[ \t]*\z/', $segments[$i]['text']) === 1) {
                    continue;
                }
                return false;
            }
            if (!isset($segments[$i]['token'])) {
                return false;
            }
            $tid = $segments[$i]['token'];
            if ($this->isDirectInvisibleResidualToken($tid)) {
                continue;
            }
            $tok = $this->residualToken($segments, $i);
            if ($tok === null || !isset($tok[1]['type']) || $tok[1]['type'] !== 'start') {
                return false;
            }
            if ($tok[0] === 'Div') {
                if (!Text_Wiki_Internal_TokenTraits::isInvisibleDivContainer($tok)) {
                    return false;
                }
            } elseif ($tok[0] === 'Span') {
                if (!Text_Wiki_Internal_TokenTraits::isInvisibleSpanContainer($tok)) {
                    return false;
                }
            } elseif ($tok[0] !== 'Paragraph') {
                return false;
            }
            $pairEnd = $this->residualPairEnd($segments, $i, $endIndex);
            if ($pairEnd === null
                || !$this->isInvisibleResidualRange($segments, $i + 1, $pairEnd - 1, $depth + 1)) {
                return false;
            }
            $i = $pairEnd;
        }
        return true;
    }

    /**
     * Find Paragraph start token ids whose pre-trim body contains >= 2
     * standalone empty inline elements separated by horizontal whitespace
     * (rule-agnostic across Span/Size/Anchor, REFCORR341).
     *
     * On live Wikidot, Stage 2 libtidy prunes two space-separated empty inline
     * elements (including empty angle-Raw `@<>@` and whitespace-only wrappers
     * `ws_pair` paired with another empty inline element) while preserving the
     * enclosing <div><p></p></div>, whereas a single empty element, adjacent
     * empty elements without separating space, a single whitespace-only wrapper
     * (`ws_pair`), or non-element Raw pairs (`@@@@ @@@@`) are pruned with their
     * attributeless div.
     */
    protected function findSpacedEmptyInlineParagraphs($source) {
        $preserved = array();
        if (strpos($source, ' ') === false || strpos($source, $this->wiki->delim) === false) {
            return $preserved;
        }
        $segments = Text_Wiki_Internal_TokenStream::splitSegments($source, $this->wiki->delim);
        $count = count($segments);
        for ($i = 0; $i < $count; $i++) {
            $tok = $this->residualToken($segments, $i);
            if ($tok === null || $tok[0] !== 'Paragraph'
                || !isset($tok[1]['type']) || $tok[1]['type'] !== 'start') {
                continue;
            }
            $pairEnd = $this->residualPairEnd($segments, $i, $count - 1);
            if ($pairEnd === null) {
                continue;
            }
            $seenFirst = false;
            $sawSpaceAfterFirst = false;
            $matched = false;
            for ($j = $i + 1; $j < $pairEnd; $j++) {
                $inner = $this->residualToken($segments, $j);
                if ($inner !== null && Text_Wiki_Internal_TokenTraits::isStandaloneEmptyInlineElement($inner)) {
                    if ($seenFirst && $sawSpaceAfterFirst) {
                        $matched = true;
                        break;
                    }
                    $seenFirst = true;
                } elseif ($seenFirst && isset($segments[$j]['text'])
                    && strpos($segments[$j]['text'], ' ') !== false) {
                    $sawSpaceAfterFirst = true;
                }
            }
            if ($matched && isset($segments[$i]['token'])) {
                $preserved[(int)$segments[$i]['token']] = true;
            }
            $i = $pairEnd;
        }
        return $preserved;
    }

    /**
     * Collect preserved Paragraph start ids inside a residual range.
     */
    protected function preservedParagraphStartsInRange($segments, $startIndex, $endIndex, array $spacedEmptyInlineParagraphs) {
        if (empty($spacedEmptyInlineParagraphs)) {
            return array();
        }
        $preserved = array();
        for ($i = $startIndex; $i <= $endIndex; $i++) {
            if (isset($segments[$i]['token'])) {
                $tid = (int)$segments[$i]['token'];
                if (isset($spacedEmptyInlineParagraphs[$tid])) {
                    $preserved[] = $tid;
                }
            }
        }
        return $preserved;
    }

    /**
     * Suppress empty attributeless div/span containers after all rules have
     * composed. Div pairs are marked with the established vanished flag so
     * their block-boundary token ownership remains visible in the token
     * stream; their now-invisible interior placeholders are removed only
     * after paragraph formation is complete. Attributeless span pairs are
     * removed outright because the Span rule's own empty form is likewise a
     * zero-output atom and no renderer flag exists for a vanished pair.
     * REFCORR341 exception: a Div whose invisible interior holds a
     * Paragraph wrapping both a Size empty atom and a Span empty atom is
     * not vanished; that paragraph is shielded through Stage 2 instead
     * (see preservedParagraphStartsInRange()).
     */
    protected function suppressInvisibleOnlyContainers($source, array $spacedEmptyInlineParagraphs = array()) {
        // Literal-U+FFFD recovery owns placeholder adjacency and can leak token
        // indexes. Do not delete or reframe placeholders in that recovery
        // surface; the same conservative boundary already keeps empty-Raw
        // placeholders in the residual stream above.
        if (strpos($source, "\xEF\xBF\xBD") !== false) {
            return $source;
        }
        for ($pass = 0; $pass < 16; $pass++) {
            $segments = Text_Wiki_Internal_TokenStream::splitSegments($source, $this->wiki->delim);
            $count = count($segments);
            $remove = array();
            $vanish = array();
            $found = false;
            for ($i = 0; $i < $count; $i++) {
                $tok = $this->residualToken($segments, $i);
                if ($tok === null || !isset($tok[1]['type'])) {
                    continue;
                }
                if ($tok[0] === 'Heading'
                    && ($tok[1]['type'] === 'start' || $tok[1]['type'] === 'start-notoc')
                    && empty($tok[1]['empty'])) {
                    $pairEnd = $this->residualPairEnd($segments, $i, $count - 1);
                    if ($pairEnd !== null) {
                        $endTok = $this->residualToken($segments, $pairEnd);
                        if (empty($endTok[1]['collapsible_crossing'])
                            && $this->isInvisibleResidualRange($segments, $i + 1, $pairEnd - 1)) {
                            if ($tok[1]['type'] === 'start-notoc') {
                                for ($j = $i; $j <= $pairEnd; $j++) {
                                    $remove[$j] = true;
                                }
                            } else {
                                $startTid = $segments[$i]['token'];
                                $endTid = $segments[$pairEnd]['token'];
                                $this->wiki->tokens[$startTid][1]['empty'] = true;
                                $this->wiki->tokens[$endTid][1]['empty'] = true;
                                for ($j = $i + 1; $j < $pairEnd; $j++) {
                                    $remove[$j] = true;
                                }
                            }
                            $found = true;
                        }
                    }
                    continue;
                }
                if ($tok[1]['type'] !== 'start') {
                    continue;
                }
                if ($tok[0] === 'Div' && empty($tok[1]['vanished'])
                    && Text_Wiki_Internal_TokenTraits::isInvisibleDivContainer($tok)) {
                    $pairEnd = $this->residualPairEnd($segments, $i, $count - 1);
                    if ($pairEnd !== null
                        && $this->isInvisibleResidualRange($segments, $i + 1, $pairEnd - 1)) {
                        $preservedParagraphs = $this->preservedParagraphStartsInRange(
                            $segments, $i + 1, $pairEnd - 1, $spacedEmptyInlineParagraphs);
                        if (!empty($preservedParagraphs)) {
                            // REFCORR341: do not vanish this Div. Its
                            // paragraph shell survives live tidy, so shield
                            // that paragraph through Stage 2 with the
                            // existing empty-paragraph sentinel instead of
                            // removing the interior placeholders.
                            if (!isset($this->wiki->vars['preserveEmptyRawPairParagraphs'])
                                || !is_array($this->wiki->vars['preserveEmptyRawPairParagraphs'])) {
                                $this->wiki->vars['preserveEmptyRawPairParagraphs'] = array();
                            }
                            foreach ($preservedParagraphs as $paraTid) {
                                $this->wiki->vars['preserveEmptyRawPairParagraphs'][$paraTid] = true;
                            }
                        } else {
                            $startTid = $segments[$i]['token'];
                            $endTid = $segments[$pairEnd]['token'];
                            $vanish[$startTid] = true;
                            $vanish[$endTid] = true;
                            for ($j = $i + 1; $j < $pairEnd; $j++) {
                                $remove[$j] = true;
                            }
                            $found = true;
                        }
                    }
                } elseif ($tok[0] === 'Span' && Text_Wiki_Internal_TokenTraits::isInvisibleSpanContainer($tok)) {
                    $pairEnd = $this->residualPairEnd($segments, $i, $count - 1);
                    if ($pairEnd !== null
                        && $this->isInvisibleResidualRange($segments, $i + 1, $pairEnd - 1)) {
                        for ($j = $i; $j <= $pairEnd; $j++) {
                            $remove[$j] = true;
                        }
                        $found = true;
                    }
                }
            }
            if (!$found) {
                break;
            }
            foreach ($vanish as $tid => $unused) {
                if (isset($this->wiki->tokens[$tid][1]) && is_array($this->wiki->tokens[$tid][1])) {
                    $this->wiki->tokens[$tid][1]['vanished'] = true;
                }
            }
            $newSource = Text_Wiki_Internal_TokenStream::joinSegments($segments, $remove, $this->wiki->delim);
            if ($newSource === $source) {
                break;
            }
            $source = $newSource;
        }
        return $source;
    }
}

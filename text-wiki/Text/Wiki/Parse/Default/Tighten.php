<?php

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
    * fossil rule had only the first.
    *
    * Newline removal is the fossil behavior and stays as it was: it drops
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

        // Fossil behavior: remove all remaining newlines.
        $source = str_replace("\n", '', $source);

        // R11-CONCAT: live's purifyHtml drops the discarded C0 control set
        // from residual plain text (0x00-0x08, 0x0B, 0x0C, 0x0E-0x1A,
        // 0x1C-0x1F): TAB, LF, CR and ESC are kept. The same byte class the
        // Size rule already uses; form feed 12 is the round-5d witness. Token
        // placeholders hold only 0xFF and digits, so no token body is touched.
        // Drop here as well as in the footnote body path so both seams agree.
        $source = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1A\x1C-\x1F]/', '', $source);

        $delim = $this->wiki->delim;

        // REFCORR5 Batch 6: an empty Raw token renders as nothing, so its
        // placeholder must be transparent to the horizontal-space collapse
        // below. Without this, "a @@@@ b" would move from the pinned "a b"
        // to "a  b". Removing the placeholder from the residual stream is
        // safe: the token stays in the token array (so indices and Date
        // format strings that reference it are unchanged) and its render
        // would have been the empty string. REFCORR7 (idx-after): when the
        // document carries a literal U+FFFD the recovery path walks the
        // whole adjacent placeholder run and leaks every index, so the
        // empty Raw placeholder must stay in the residual stream exactly
        // as live keeps it; dropping it loses its leaked digit.
        $hasUfffd = strpos($source, "\xEF\xBF\xBD") !== false;
        if (! $hasUfffd) {
            // REFCORR88 (#2251): saved live Wikidot pages render no <p></p>
            // shell for paragraphs whose only content is empty inline
            // constructs ([[size ...]][[/size]], [[span]][[/span]], @<>@).
            // Run before empty Raw placeholders are stripped so @<>@ (angle)
            // is distinguished from @@@@ @@@@ (non-angle, REFCORR49).
            $source = $this->suppressEmptyInlineParagraphs($source);
            $emptyRawIds = array();
            foreach ($this->wiki->tokens as $tid => $tok) {
                if (is_array($tok) && $tok[0] === 'Raw' && isset($tok[1]['text'])
                    && $tok[1]['text'] === '') {
                    $emptyRawIds[(int)$tid] = true;
                }
            }
            if (! empty($emptyRawIds)) {
                // REFCORR22 R1 consequence: placeholders must be scanned at
                // token boundaries. Plain str_replace also matched across the
                // boundary of two adjacent placeholders — in
                // ÿ92ÿ10ÿ93ÿ the closing delimiter of token 92,
                // the literal text "10", and the opening delimiter of token
                // 93 look like empty-Raw placeholder 10. Deleting that false
                // overlap welded the neighbors into the nonexistent token
                // 9293. preg_replace_callback consumes real placeholders
                // left-to-right, so an overlap beginning inside another
                // placeholder is never eligible.
                $source = preg_replace_callback(
                    '/\xFF(\d+)\xFF/',
                    function ($m) use ($emptyRawIds) {
                        return isset($emptyRawIds[(int)$m[1]]) ? '' : $m[0];
                    },
                    $source
                );
            }
        }

        // Fold residual horizontal whitespace runs to one space. Token
        // delimiters hold no spaces or tabs, so tokenized bodies survive.
        $source = preg_replace('/[ \t]+/', ' ', $source);

        // Move an edge space out of an inline scope. Hoisting the leading
        // space to before the opener and ejecting the trailing space to after
        // the closer is what live's Stage 2 repair does; the paragraph-edge
        // pass below drops the space when the scope sits at a paragraph
        // boundary. REFCORR34 extends the color owner's settled move to
        // Span/Size and the paired inline markers, and repeats it because a
        // space leaving an inner span can be exposed immediately inside an
        // outer strong/emphasis scope and must propagate outward as well.
        $edgeInlineRules = array(
            'Colortext' => true, 'Span' => true, 'Size' => true,
            'Anchor' => true, 'Strong' => true, 'Emphasis' => true, 'Underline' => true,
            'Strikethrough' => true, 'Tt' => true,
            'Superscript' => true, 'Subscript' => true,
        );
        for ($edgePass = 0; $edgePass < 8; $edgePass++) {
            $beforeEdgePass = $source;
            foreach ($this->wiki->tokens as $tid => $tok) {
                if (! is_array($tok) || ! isset($edgeInlineRules[$tok[0]])) {
                    continue;
                }
                $literal = $delim . $tid . $delim;
                $pattern = preg_quote($literal, '/');
                $type = isset($tok[1]['type']) ? $tok[1]['type'] : '';
                if ($type === 'start') {
                    if ($tok[0] !== 'Anchor' || !empty($tok[1]['edge_lead'])) {
                        $source = preg_replace('/' . $pattern . ' /', ' ' . $literal, $source);
                    }
                } elseif ($type === 'end'
                    && $tok[0] !== 'Anchor'
                    && empty($tok[1]['preserve_trailing_edge'])) {
                    $source = preg_replace('/ ' . $pattern . '/', $literal . ' ', $source);
                }
            }
            if ($source === $beforeEdgePass) {
                break;
            }
        }

        // Hoisting and ejecting can create a new run of two spaces; fold
        // again before the edge trims so both are single-space decisions.
        $source = preg_replace('/[ \t]+/', ' ', $source);

        // Trim a space at a paragraph or line-break token edge. This removes
        // a hoisted or ejected space at a paragraph boundary and a single
        // space that a later rule's token deletion exposed at a paragraph or
        // break edge. Live probes tighten51, tighten53, tighten14 and
        // tighten56 settle the deletion-exposed cases at both edges.
        foreach ($this->wiki->tokens as $tid => $tok) {
            if (! is_array($tok)) {
                continue;
            }
            $literal = $delim . $tid . $delim;
            $pattern = preg_quote($literal, '/');
            if ($tok[0] === 'Newline') {
                $source = preg_replace('/' . $pattern . ' +/', $literal, $source);
                $source = preg_replace('/ +' . $pattern . '/', $literal, $source);
                continue;
            }
            if ($tok[0] === 'List' && isset($tok[1]['type'])
                && substr($tok[1]['type'], -9) === '_item_end') {
                $source = preg_replace('/ +' . $pattern . '/', $literal, $source);
                continue;
            }
            if ($tok[0] !== 'Paragraph') {
                continue;
            }
            $type = isset($tok[1]['type']) ? $tok[1]['type'] : '';
            if ($type === 'start') {
                $source = preg_replace('/' . $pattern . ' +/', $literal, $source);
            } elseif ($type === 'end') {
                $source = preg_replace('/ +' . $pattern . '/', $literal, $source);
            }
        }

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
        $source = $this->suppressInvisibleOnlyContainers($source);

        $this->wiki->source = $source;
    }

    /**
     * Split the final residual source into text and token-placeholder
     * segments. Empty text parts produced by adjacent placeholders are not
     * represented; visibility tests only need non-empty residual bytes.
     */
    /**
     * REFCORR88 (#2251): drop Paragraph start/end pairs whose entire body
     * consists of one or more empty inline tokens (Size/Span empty atoms or
     * empty angle-raw @<>@ tokens) and optional ASCII spaces/tabs.
     */
    protected function suppressEmptyInlineParagraphs($source) {
        $segments = $this->splitResidualSegments($source);
        $count = count($segments);
        $remove = array();
        $found = false;
        for ($i = 0; $i < $count; $i++) {
            $tok = $this->residualToken($segments, $i);
            if ($tok === null || $tok[0] !== 'Paragraph'
                || !isset($tok[1]['type']) || $tok[1]['type'] !== 'start'
                || !empty($tok[1]['divalign_shell'])) {
                continue;
            }
            $pairEnd = $this->residualPairEnd($segments, $i, $count - 1);
            if ($pairEnd === null || $pairEnd === $i + 1) {
                continue;
            }
            $hasEmptyInline = false;
            $ok = true;
            for ($j = $i + 1; $j < $pairEnd; $j++) {
                if (isset($segments[$j]['text'])) {
                    if (trim($segments[$j]['text'], " \t") !== '') {
                        $ok = false;
                        break;
                    }
                    continue;
                }
                $inner = $this->residualToken($segments, $j);
                if ($inner === null) {
                    $ok = false;
                    break;
                }
                $opts = isset($inner[1]) && is_array($inner[1]) ? $inner[1] : array();
                if ((($inner[0] === 'Size' || $inner[0] === 'Span')
                        && isset($opts['type']) && $opts['type'] === 'empty')
                    || ($inner[0] === 'Raw' && !empty($opts['angle'])
                        && isset($opts['text']) && $opts['text'] === '')) {
                    $hasEmptyInline = true;
                } else {
                    $ok = false;
                    break;
                }
            }
            if ($ok && $hasEmptyInline) {
                for ($j = $i; $j <= $pairEnd; $j++) {
                    $remove[$j] = true;
                }
                $found = true;
                $i = $pairEnd;
            }
        }
        if (!$found) {
            return $source;
        }
        $parts = array();
        for ($i = 0; $i < $count; $i++) {
            if (isset($remove[$i])) {
                continue;
            }
            if (isset($segments[$i]['text'])) {
                $parts[] = $segments[$i]['text'];
            } else {
                $parts[] = "\xFF" . $segments[$i]['token'] . "\xFF";
            }
        }
        return implode('', $parts);
    }

    protected function splitResidualSegments($source) {
        $parts = preg_split('/\xFF(\d+)\xFF/', $source, -1, PREG_SPLIT_DELIM_CAPTURE);
        $segments = array();
        $count = count($parts);
        for ($i = 0; $i < $count; $i++) {
            if ($i % 2 === 1) {
                $segments[] = array('token' => (int)$parts[$i]);
            } elseif ($parts[$i] !== '') {
                $segments[] = array('text' => $parts[$i]);
            }
        }
        return $segments;
    }

    /**
     * Whether this placeholder is already known to render zero bytes. The
     * list is deliberately limited to token forms whose renderer or owning
     * correction has already settled that behavior; it is not a generic
     * guess that every unpaired or unfamiliar token is invisible.
     */
    protected function isDirectInvisibleResidualToken($tid) {
        if (!isset($this->wiki->tokens[$tid]) || !is_array($this->wiki->tokens[$tid])) {
            return false;
        }
        $tok = $this->wiki->tokens[$tid];
        $opts = isset($tok[1]) && is_array($tok[1]) ? $tok[1] : array();
        if ($tok[0] === 'Comment') {
            return true;
        }
        if ($tok[0] === 'Raw' && isset($opts['text']) && $opts['text'] === '') {
            return true;
        }
        if ($tok[0] === 'Div' && !empty($opts['vanished'])) {
            return true;
        }
        if (($tok[0] === 'Span' || $tok[0] === 'Size')
            && isset($opts['type']) && $opts['type'] === 'empty') {
            return true;
        }
        if ($tok[0] === 'Paragraph' && !empty($opts['divalign_shell'])) {
            return true;
        }
        return false;
    }

    protected function residualToken($segments, $index) {
        if (!isset($segments[$index]['token'])) {
            return null;
        }
        $tid = $segments[$index]['token'];
        return isset($this->wiki->tokens[$tid]) ? $this->wiki->tokens[$tid] : null;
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
        if (!isset($segments[$startIndex]['token'])) {
            return null;
        }
        $startTid = $segments[$startIndex]['token'];
        $startTok = $this->residualToken($segments, $startIndex);
        if ($startTok === null) {
            return null;
        }
        for ($i = $startIndex + 1; $i <= $limitIndex; $i++) {
            if (!isset($segments[$i]['token']) || $segments[$i]['token'] !== $startTid + 1) {
                continue;
            }
            $tok = $this->residualToken($segments, $i);
            if ($tok !== null && $tok[0] === $startTok[0]
                && isset($tok[1]['type']) && $tok[1]['type'] === 'end') {
                return $i;
            }
            return null;
        }
        return null;
    }

    protected function invisibleDivContainer($tok) {
        return is_array($tok) && isset($tok[1])
            && isset($tok[1]['args']) && $tok[1]['args'] === array()
            && empty($tok[1]['scored']);
    }

    protected function invisibleSpanContainer($tok) {
        return is_array($tok) && isset($tok[1])
            && isset($tok[1]['args']) && $tok[1]['args'] === array();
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
                if (!$this->invisibleDivContainer($tok)) {
                    return false;
                }
            } elseif ($tok[0] === 'Span') {
                if (!$this->invisibleSpanContainer($tok)) {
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
     * Suppress empty attributeless div/span containers after all rules have
     * composed. Div pairs are marked with the established vanished flag so
     * their block-boundary token ownership remains visible in the token
     * stream; their now-invisible interior placeholders are removed only
     * after paragraph formation is complete. Attributeless span pairs are
     * removed outright because the Span rule's own empty form is likewise a
     * zero-output atom and no renderer flag exists for a vanished pair.
     */
    protected function suppressInvisibleOnlyContainers($source) {
        // Literal-U+FFFD recovery owns placeholder adjacency and can leak token
        // indexes. Do not delete or reframe placeholders in that recovery
        // surface; the same conservative boundary already keeps empty-Raw
        // placeholders in the residual stream above.
        if (strpos($source, "\xEF\xBF\xBD") !== false) {
            return $source;
        }
        for ($pass = 0; $pass < 16; $pass++) {
            $segments = $this->splitResidualSegments($source);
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
                    && $this->invisibleDivContainer($tok)) {
                    $pairEnd = $this->residualPairEnd($segments, $i, $count - 1);
                    if ($pairEnd !== null
                        && $this->isInvisibleResidualRange($segments, $i + 1, $pairEnd - 1)) {
                        $startTid = $segments[$i]['token'];
                        $endTid = $segments[$pairEnd]['token'];
                        $vanish[$startTid] = true;
                        $vanish[$endTid] = true;
                        for ($j = $i + 1; $j < $pairEnd; $j++) {
                            $remove[$j] = true;
                        }
                        $found = true;
                    }
                } elseif ($tok[0] === 'Span' && $this->invisibleSpanContainer($tok)) {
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
            $parts = array();
            for ($i = 0; $i < $count; $i++) {
                if (isset($remove[$i])) {
                    continue;
                }
                if (isset($segments[$i]['text'])) {
                    $parts[] = $segments[$i]['text'];
                } else {
                    $parts[] = "\xFF" . $segments[$i]['token'] . "\xFF";
                }
            }
            $newSource = implode('', $parts);
            if ($newSource === $source) {
                break;
            }
            $source = $newSource;
        }
        return $source;
    }
}

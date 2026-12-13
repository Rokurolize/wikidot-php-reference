<?php
require_once __DIR__ . '/../../Internal/WikidotAttrNormalizer.php';
require_once __DIR__ . '/../../Internal/WikidotInlineEdgeHelper.php';

// vim: set expandtab tabstop=4 shiftwidth=4 softtabstop=4:
/**
 * Defaultoved anchor rule parser for Text_Wiki.
 *
 * PHP versions 4 and 5
 *
 * @category   Text
 * @package    Text_Wiki
 * @author     Paul M. Jones <pmjones@php.net>
 * @license    http://www.gnu.org/copyleft/lesser.html  LGPL License 2.1
 * @version    $Id$
 * @link       http://pear.php.net/package/Text_Wiki
 */

/**
 * Parses for anchor targets ([[# name]]) and anchor elements ([[a ...]]...[[/a]], [[a_ ...]]...[[/a]]).
 *
 * @category   Text
 * @package    Text_Wiki
 * @author     Paul M. Jones <pmjones@php.net>
 * @license    http://www.gnu.org/copyleft/lesser.html  LGPL License 2.1
 * @version    Release: @package_version@
 * @link       http://pear.php.net/package/Text_Wiki
 */
class Text_Wiki_Parse_Anchor extends Text_Wiki_Parse {
    
    /**
    *
    * The regular expression used to parse the source text for named anchors.
    *
    * @access public
    *
    * @var string
    *
    * @see parse()
    *
    */
    public $regex = '/(\[\[# )([-_A-Za-z0-9.%]+?)(\]\])/i';
    
    /**
    *
    * Parses both named anchors ([[# name]]) and block/inline anchor pairs
    * ([[a ...]]...[[/a]] and [[a_ ...]]...[[/a]]).
    *
    * @access public
    *
    */
    function parse()
    {
        // 1. Named anchors [[# name]] and invalid-name [[# ...]] fallback
        $this->parseNamedAnchors();

        // 2. [[a ...]]...[[/a]] and [[a_ ...]]...[[/a]]
        $this->parseAnchorElements();
    }

    /**
    *
    * Generates a replacement for the matched named anchor text.
    *
    * @access public
    *
    * @param array $matches The array of matches from parse().
    *
    * @return string A delimited token to be used as a placeholder in
    * the source text.
    *
    */
    function process($matches)
    {
        $name = $matches[2];
        return $this->wiki->addToken($this->rule, array('name' => $name));
    }

    /**
    *
    * Scans for [[# ...]] named anchors on a single line.
    * Valid names (^[-_A-Za-z0-9.%]+$) emit a named Anchor token (<a name="..."></a>).
    * Invalid names are left literal so downstream rules (Anchor [[a]], Div, Span,
    * Size, Deflist, and Url's [# ...] -> javascript:; handling) run in pass order.
    *
    */
    function parseNamedAnchors()
    {
        $source = $this->wiki->source;
        if (strpos($source, '[[#') === false) {
            return;
        }

        $pattern = '/\[\[#[ \t]([^\n\]]*)\]\](\])?/';
        if (!preg_match_all($pattern, $source, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            return;
        }

        $out = '';
        $cursor = 0;

        foreach ($matches as $m) {
            $fullStart = $m[0][1];
            $fullLen = strlen($m[0][0]);
            $name = $m[1][0];
            $residualCloser = isset($m[2][0]) && $m[2][0] === ']';

            $out .= substr($source, $cursor, $fullStart - $cursor);

            // C-SUSPECT-XRULE-6: an earlier rule's placeholder in the name
            // leaves the whole bracket form literal on live, with the inner
            // token resolving in place.
            if (strpos($name, $this->wiki->delim) !== false) {
                $out .= $m[0][0];
                $cursor = $fullStart + $fullLen;
                continue;
            }

            if (trim($name) === '') {
                $out .= $m[0][0];
                $cursor = $fullStart + $fullLen;
                continue;
            }

            if (preg_match('/^[-_A-Za-z0-9.%]+$/', $name)) {
                $tok = $this->process(array($m[0][0], '[[# ', $name, ']]'));
                $out .= $tok . ($residualCloser ? ']' : '');
                $cursor = $fullStart + $fullLen;
                continue;
            }

            // REFCORR281 (#792): leave invalid-name [[# ...]] literal at pass 32
            // so downstream rules (Span at pass 41, Url at pass 63, Deflist, etc.)
            // see the raw bracket text in live Wikidot's natural pass order.
            $out .= $m[0][0];
            $cursor = $fullStart + $fullLen;
        }

        if ($cursor < strlen($source)) {
            $out .= substr($source, $cursor);
        }

        $this->wiki->source = $out;
    }

    /**
    *
    * Scans and tokenizes [[a ...]]...[[/a]] and [[a_ ...]]...[[/a]] pairs.
    *
    */
    function parseAnchorElements()
    {
        $this->wiki->vars['scored_anchor_starts'] = array();
        $source = $this->wiki->source;
        if (stripos($source, '[[a') === false) {
            return;
        }

        $this->collapseEmptyAnchorMultiplicity();

        if (!isset($this->wiki->vars['scored_anchors']) || !is_array($this->wiki->vars['scored_anchors'])) {
            $this->wiki->vars['scored_anchors'] = array();
        }

        // REFCORR276 (#769): match live Wikidot's (\s.[^\]]*)? opener grammar
        // (same as Span.php) so 2+ whitespace chars ([[a  ]], [[a_  ]], [[a \n]],
        // [[a\t]]) parse as unattributed anchors while single-space [[a ]] / [[a_ ]]
        // and single-newline [[a\n]] stay literal.
        $pattern = '/\[\[a(_)?(?:\s(.[^\]]*))?\]\](.*?)\[\[\/a\]\]/si';
        $openerPattern = '/\[\[a(_)?(?:\s(.[^\]]*))?\]\]/si';
        $anchorTagPattern = '/\[\[a(?:_)?(?:\s.[^\]]*)?\]\]|\[\[\/a\]\]/si';

        $deferredOuterCloseTokens = array();
        for ($pass = 0; $pass < 16; $pass++) {
        $source = $this->wiki->source;
        if (stripos($source, '[[a') === false) {
            return;
        }
        $out = '';
        $cursor = 0;
        $srcLen = strlen($source);
        $hasNestedSiblings = false;

        while (preg_match($pattern, $source, $m, PREG_OFFSET_CAPTURE, $cursor)) {
            $fullStart = $m[0][1];
            $fullLen = strlen($m[0][0]);
            $fullEnd = $fullStart + $fullLen;

            $out .= substr($source, $cursor, $fullStart - $cursor);

            $scored = (isset($m[1][0]) && $m[1][0] === '_');
            $attrStr = isset($m[2][0]) ? $m[2][0] : '';
            $body = $m[3][0];

            // REFCORR270 (#744): on follow-up sibling passes ($pass > 0), an unclosed
            // inner [[a]] left literal inside an already-emitted <a> must not match
            // across an Anchor token boundary to steal a later sibling's [[/a]].
            if ($pass > 0 && strpos($body, $this->wiki->delim) !== false) {
                $delimQPass = preg_quote($this->wiki->delim, '/');
                $crossesAnchor = false;
                if (preg_match_all('/' . $delimQPass . '([0-9]+)' . $delimQPass . '/', $body, $ptms)) {
                    foreach ($ptms[1] as $ptid) {
                        if (isset($this->wiki->tokens[(int)$ptid]) && $this->wiki->tokens[(int)$ptid][0] === 'Anchor') {
                            $crossesAnchor = true;
                            break;
                        }
                    }
                }
                if ($crossesAnchor) {
                    $openerEnd = strpos($m[0][0], ']]');
                    $skipLen = ($openerEnd !== false) ? ($openerEnd + 2) : 2;
                    $out .= substr($source, $fullStart, $skipLen);
                    $cursor = $fullStart + $skipLen;
                    continue;
                }
            }

            $attrs = $this->buildAnchorAttrs($attrStr);
            $bodyStartIsSourceLineStart = false;

            // REFCORR94 (#2458): nested [[a...]] pairing depends on whether the
            // outer opener begins at paragraph/block start (BOF, after blank line,
            // or immediately after a block opener line like [[div...]]\n).
            // At paragraph/block start (or when $body spans a blank line), split
            // nested [[a...]] openers into sibling <a> elements even with a single
            // [[/a]] closer; mid-line / mid-paragraph nested openers stay literal
            // inside the outer <a> while still consuming extra matching [[/a]] closers.
            if (preg_match_all($openerPattern, $body, $innerMs, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
                $numInner = count($innerMs);
                $restAfter = substr($source, $fullEnd);
                $consumedText = '';
                $consumedParts = array();
                $consumedLen = 0;
                $closeCount = 0;
                $scanOff = 0;
                $matchHasSiblings = false;
                // REFCORR266 (#728): track balanced nested [[a...]]/[[/a]] depth
                // while scanning $restAfter for matching outer [[/a]] closers so
                // sibling inner [[a]]...[[/a]] pairs do not prematurely abort the
                // lookahead; any traversed sibling inner anchors are parsed on a
                // follow-up pass.
                // REFCORR268 (#738): try balanced-depth matching first (preserving
                // nested closed sibling pairs), then fall back to non-recursive
                // sibling pairing (at most one active inner opener per closer) so
                // an unclosed sibling inner [[a]] followed by a closed inner [[a]]
                // pairs non-recursively and still reaches the outer [[/a]].
                while ($closeCount < $numInner) {
                    $foundClose = false;
                    $modes = ($closeCount === 0) ? array(true, false) : array(true);
                    foreach ($modes as $balancedMode) {
                        $relDepth = 0;
                        $sawSibling = false;
                        $tagOff = $scanOff;
                        while (preg_match($anchorTagPattern, $restAfter, $tm, PREG_OFFSET_CAPTURE, $tagOff)) {
                            $tokStr = $tm[0][0];
                            $tokPos = $tm[0][1];
                            $tokEnd = $tokPos + strlen($tokStr);
                            if (strncasecmp($tokStr, '[[/a]]', 6) === 0) {
                                if ($relDepth > 0) {
                                    $relDepth--;
                                } else {
                                    $part = substr($restAfter, $scanOff, $tokPos - $scanOff);
                                    $consumedText .= $part;
                                    $consumedParts[] = $part;
                                    $scanOff = $tokEnd;
                                    $consumedLen = $scanOff;
                                    $closeCount++;
                                    if ($sawSibling) {
                                        $hasNestedSiblings = true;
                                        $matchHasSiblings = true;
                                    }
                                    $foundClose = true;
                                    break;
                                }
                            } else {
                                if ($balancedMode || $relDepth === 0) {
                                    $relDepth++;
                                }
                                $sawSibling = true;
                            }
                            $tagOff = $tokEnd;
                        }
                        if ($foundClose) {
                            break;
                        }
                    }
                    if (!$foundClose) {
                        break;
                    }
                }

                // REFCORR96 (#2568): standalone single-case live pages prove
                // unclosed inner [[a...]] openers stay literal; only inner openers
                // matched by an extra [[/a]] closer split into sibling <a> elements.
                // REFCORR99 (#2626):
                // 1) Allow a collapsed preceding block closer (e.g. `[[/div]][[div ...]]\n`)
                //    before a block opener when checking $atBlockStart.
                // 2) Split 2-deep mid-line matched nested `[[a]]...[[a]]...[[/a]]...[[/a]]`
                //    (`$numInner === 1 && $closeCount === 1`) into sibling <a> elements
                //    while preserving refcorr94's frozen 3-deep mid-line pin.
                $atBlockStart = (trim($out, "\n") === ''
                    || substr($out, -2) === "\n\n"
                    || preg_match('/(?:^|\n|\[\[\/[a-z_]+\]\])\[\[(?:div_?|span_?|size|li|cell|hcell|note|collapsible|tab|quote)(?:\s[^\]]*)?\]\][ \t]*\n$/i', $out) === 1);
                // REFCORR125 (#198): also split matched mid-line nested anchors
                // with adjacent closers ($consumedText === ''), while preserving
                // refcorr94's frozen 3-deep mid-line text-between-closers pin.
                $splitCount = ($atBlockStart || strpos($body, "\n\n") !== false || $closeCount === 1 || ($closeCount === $numInner && $consumedText === '')) ? $closeCount : 0;

                if ($splitCount > 0 || $closeCount > 0) {
                    // REFCORR99 (#2626): scored `[[a_]]` with nested `[[a]]` must
                    // still apply scored preceding/following newline stripping.
                    if ($scored) {
                        $prevIsBlock = (preg_match('/(?:^|\n)(?:[ \t]*\+{1,6}\*?[ \t]+[^\n]*|-{4,}|~{4,}[><]?|>+ [^\n]*)\n{1,2}$/', $out) === 1);
                        $delimQ = preg_quote($this->wiki->delim, '/');
                        if (preg_match('/' . $delimQ . '(\d+)' . $delimQ . '(\n{1,3})\z/', $out, $fbm)
                            && isset($this->wiki->tokens[(int)$fbm[1]])
                            && $this->wiki->tokens[(int)$fbm[1]][0] === 'Footnoteblock'
                            && isset($this->wiki->tokens[(int)$fbm[1]][1]['type'])
                            && $this->wiki->tokens[(int)$fbm[1]][1]['type'] === 'end') {
                            // REFCORR169 (#351): Footnoteblock::process() appends a synthetic
                            // trailing \n, so a blank line after [[footnoteblock]] leaves \n\n\n;
                            // strip all 1-3 newlines so scored [[a_]] joins cleanly without <br />.
                            $out = substr($out, 0, -strlen($fbm[2]));
                        } elseif (!$prevIsBlock) {
                            $isCommentOnlyPrev = function ($seg) use ($delimQ) {
                                $rest = preg_replace_callback(
                                    '/' . $delimQ . '(\d+)' . $delimQ . '/',
                                    function ($m) {
                                        $tok = isset($this->wiki->tokens[(int)$m[1]]) ? $this->wiki->tokens[(int)$m[1]] : null;
                                        return ($tok !== null && $tok[0] === 'Comment') ? '' : $m[0];
                                    },
                                    $seg
                                );
                                return preg_match('/^[ \t\r\n]*$/', $rest) === 1;
                            };
                            // REFCORR222 (#555): strip trailing comment-only lines before scored [[a_]]
                            // so preceding newline stripping reaches the actual preceding non-comment line.
                            if (preg_match('/((?:\n(?:[ \t]|' . $delimQ . '\d+' . $delimQ . ')*)+)\z/', $out, $pcm)
                                && strpos($pcm[1], $this->wiki->delim) !== false
                                && $isCommentOnlyPrev($pcm[1])) {
                                $out = substr($out, 0, -strlen($pcm[1]));
                            } elseif (preg_match('/ _(\n{1,2})\z/s', $out, $pm)) {
                                // REFCORR245 (#654): preserve trailing ` _\n` explicit line break
                                // before Break rule runs (Anchor runs before Break).
                                $out = substr($out, 0, -strlen($pm[0])) . $this->wiki->addToken('Break', array('trim_preceding_space' => true));
                            } elseif (preg_match('/([^\n])(\n{1,2})\z/s', $out, $pm)) {
                                $out = substr($out, 0, -strlen($pm[2]));
                            }
                        }
                    }
                    $afterExplicitListClose = ($scored && preg_match('/\[\[\/(?:ol|ul)\]\]$/i', $out) === 1);

                    if ($splitCount > 0) {
                        $segments = array();
                        $segAttrs = array($attrs);
                        $segScoredFlags = array($scored);
                        $segStart = 0;
                        for ($idx = 0; $idx < $splitCount; $idx++) {
                            $inPos = $innerMs[$idx][0][1];
                            $inLen = strlen($innerMs[$idx][0][0]);
                            $inAttrStr = isset($innerMs[$idx][2][0]) ? $innerMs[$idx][2][0] : '';
                            $segments[] = substr($body, $segStart, $inPos - $segStart);
                            $segAttrs[] = $this->buildAnchorAttrs($inAttrStr);
                            $segScoredFlags[] = (isset($innerMs[$idx][1][0]) && $innerMs[$idx][1][0] === '_');
                            $segStart = $inPos + $inLen;
                        }
                        $segments[] = substr($body, $segStart);

                        $firstStartTok = null;
                        $hoistedBqPrefix = false;
                        $deferOuterCloseTok = null;
                        $deferOuterBlockLine = false;
                        $deferOuterBareBq = false;
                        foreach ($segments as $idx => $segBody) {
                            // REFCORR150 (#281): strip leading [ \t]*\n after a scored
                            // [[a_]] opener and trailing \n before the closing [[/a]]
                            // in split nested anchors, matching the single-anchor path.
                            // REFCORR154 (#286): strip all leading blank lines ([ \t]*\n+)
                            // after a scored [[a_]] opener in split nested anchors.
                            $segIsScored = !empty($segScoredFlags[$idx]);
                            $segHeadingLead = false;
                            $segBqWrap = false;
                            if ($segIsScored && preg_match('/^[ \t]*\n+/', $segBody, $lm)) {
                                $segBody = substr($segBody, strlen($lm[0]));
                                // REFCORR303 (#882): when the outer scored [[a_]] already sits on a
                                // `> ` blockquote line and $segBody is solely a same-depth `>+ ` prefix
                                // leading into a nested [[a]], strip that prefix so we do not emit
                                // `\n>` + hoisted space (which breaks Blockquote line matching and
                                // drops the inner line).
                                if ($idx === 0 && $idx < $splitCount
                                    && preg_match('/(?:^|\n)(>+) [^\n]*\z/', $out, $outBqM) === 1
                                    && preg_match('/^(>+) \z/', $segBody, $segBqM) === 1
                                    && strlen($segBqM[1]) === strlen($outBqM[1])) {
                                    $segBody = '';
                                    $segBqWrap = true;
                                } elseif (preg_match('/^(?:>+ |\+{1,6}\*?[ \t]+|(?:-{4,}|~{4,}[><]?)(?:\n|\z))/', $segBody) === 1) {
                                    // REFCORR225 (#562) + REFCORR228 (#574): preserve a single leading
                                    // newline before a + heading, > blockquote, ---- horiz, or ~~~~
                                    // clearfloat inside a split scored [[a_]] so line-anchored rules match.
                                    $segBody = "\n" . $segBody;
                                    $segBqWrap = true;
                                    if (preg_match('/^\n\+{1,6}\*?[ \t]+/', $segBody) === 1) {
                                        $segHeadingLead = true;
                                    }
                                }
                            }
                            // REFCORR225 (#561): when the next split segment is a scored [[a_]],
                            // strip 1-2 trailing newlines from the current segment (unless it ends
                            // with a block line) so the nested scored anchor joins flush.
                            if ($idx < $splitCount && !empty($segScoredFlags[$idx + 1])) {
                                $segEndsWithBlock = (preg_match('/(?:^|\n)(?:[ \t]*\+{1,6}\*?[ \t]+[^\n]*|-{4,}|~{4,}[><]?|>+ [^\n]*)\n{1,2}\z/', $segBody) === 1);
                                if (!$segEndsWithBlock) {
                                    if (preg_match('/ _(\n{1,2})\z/s', $segBody, $snm)) {
                                        $segBody = substr($segBody, 0, -strlen($snm[0])) . $this->wiki->addToken('Break', array('trim_preceding_space' => true));
                                    } elseif (preg_match('/([^\n])(\n{1,2})\z/s', $segBody, $snm)) {
                                        $segBody = substr($segBody, 0, -strlen($snm[2]));
                                    } elseif (preg_match('/^\n{1,2}\z/', $segBody) === 1) {
                                        // REFCORR308 (#901): unscored [[a]] containing only 1-2 newlines
                                        // before a nested scored [[a_]] strips them so no <br /> is emitted.
                                        $segBody = '';
                                    }
                                }
                            }
                            // REFCORR222 (#550): only strip trailing \n before the first [[/a]]
                            // when the outer anchor is scored; an unscored outer [[a]] wrapping
                            // a scored inner [[a_]] preserves the inner trailing <br />.
                            if ($idx === $splitCount && $scored && substr($segBody, -1) === "\n") {
                                if (substr($segBody, -3) === " _\n") {
                                    $segBody = substr($segBody, 0, -3) . $this->wiki->addToken('Break', array('trim_preceding_space' => true));
                                } else {
                                    $segBody = substr($segBody, 0, -1);
                                }
                            }
                            $segLead = '';
                            $segTrail = '';
                            $segDeferClose = false;
                            if (!$scored && $splitCount >= 1 && $idx === 0) {
                                $endsBlockMarker = (preg_match('/(?:^|\n)(?:[ \t]*[*#] |(?:\+{1,6}\*?|>+)[ \t]+|[ \t]*:[^\n:]+:[ \t]+)\z/', $segBody) === 1);
                                $hasOpenDivUnderscore = (preg_match('/[ \t]+\z/', $segBody) === 1
                                    && preg_match('/\[\[div_(?:\s[^\]]*)?\]\]/i', $segBody) === 1
                                    && preg_match('/\[\[\/div\]\]/i', $segBody) !== 1);
                                if ($endsBlockMarker || $hasOpenDivUnderscore) {
                                    // REFCORR325 (#949) + REFCORR326 (#951): keep an unscored outer [[a]]
                                    // open across a line-start List/Heading/Blockquote marker or unclosed
                                    // [[div_]] (at any nesting depth) so block rules parse intact and
                                    // Stage-2 Tidy closes <a> naturally.
                                    $segDeferClose = true;
                                    if ($endsBlockMarker) {
                                        $deferOuterBlockLine = true;
                                        if ($splitCount === 1
                                            && preg_match('/(?:^|\n)>+[ \t]+\z/', $segBody) === 1
                                            && preg_match('/(?:^|\n)>+[ \t]+[^\n]+\n>+[ \t]+\z/', $segBody) !== 1) {
                                            $deferOuterBareBq = true;
                                        }
                                    }
                                }
                            }
                            if ($segDeferClose) {
                                // Keep $segBody intact and defer $eTok until after $emitConsumed.
                            } elseif ($idx < $splitCount && preg_match('/^\n>+ \z/', $segBody)) {
                                // REFCORR303 (#882): hoist a standalone leading blockquote prefix
                                // out of an empty split segment so `>` and its space are not split
                                // across the closing Anchor token (which breaks Blockquote parsing).
                                $segTrail = $segBody;
                                $segBody = '';
                                if ($scored) {
                                    $hoistedBqPrefix = true;
                                }
                            } elseif ($idx < $splitCount && preg_match('/[ \t]+$/', $segBody, $tm)) {
                                $segTrail = $tm[0];
                                $segBody = substr($segBody, 0, -strlen($segTrail));
                                if ($segBody === '') {
                                    if ($segIsScored) {
                                        // REFCORR308 (#900): drop leading horizontal whitespace inside a
                                        // scored [[a_]] before a nested [[a]] rather than hoisting it out.
                                        $segTrail = '';
                                    } elseif ($idx === 0) {
                                        // REFCORR308: unscored [[a]] with whitespace-only outer segment
                                        // hoists its leading space before <a> (matching libtidy).
                                        $prevCh = ($out !== '') ? substr($out, -1) : '';
                                        if ($prevCh !== '' && $prevCh !== "\n" && $prevCh !== ' ' && $prevCh !== "\t") {
                                            $segLead = ' ';
                                        }
                                        $segTrail = '';
                                    }
                                }
                            } elseif ($idx === 0 && $idx < $splitCount && $afterExplicitListClose
                                && preg_match('/([^\n])(\n{2,})$/', $segBody, $bnm)) {
                                // REFCORR154 (#286): when a scored [[a_]] immediately follows
                                // [[/ol]]/[[/ul]] and splits across a blank line before a
                                // nested [[a]], preserve the blank-line breaks inside the
                                // bare outer anchor and keep the blank line outside so
                                // Paragraph still wraps the nested anchor in <p>.
                                $nlRun = $bnm[2];
                                $breakCount = min(strlen($nlRun), 2);
                                $breaks = '';
                                for ($bi = 0; $bi < $breakCount; $bi++) {
                                    $breaks .= $this->wiki->addToken('Newline', array());
                                }
                                $segBody = substr($segBody, 0, -strlen($nlRun)) . $breaks;
                                $segTrail = $nlRun;
                            }
                            // REFCORR169 (#348): mark any inner scored [[a_]] segment as scored
                            // and register it in scored_anchors so Paragraph keeps a run ending
                            // with a nested scored anchor bare (no <p> wrapper).
                            $segScored = $segIsScored;
                            $sOpts = array('type' => 'start', 'attrs' => $segAttrs[$idx]);
                            $eOpts = array('type' => 'end');
                            if ($segScored) {
                                $sOpts['scored'] = true;
                                $eOpts['scored'] = true;
                                if ($segBqWrap) {
                                    $sOpts['scored_bq_wrap'] = true;
                                }
                            }
                            $sTok = $this->wiki->addToken($this->rule, $sOpts);
                            $eTok = $this->wiki->addToken($this->rule, $eOpts);
                            $lastSegStartTok = $sTok;
                            $lastSegEndTok = $eTok;
                            if ($segScored) {
                                $this->wiki->vars['scored_anchors'][$eTok] = $sTok;
                                if ($segBqWrap) {
                                    $this->wiki->vars['scored_anchors'][$sTok] = $sTok;
                                }
                                if ($idx === 0) {
                                    $firstStartTok = $sTok;
                                }
                            }
                            if ($segDeferClose) {
                                $deferOuterCloseTok = $eTok;
                                $out .= $segLead . $sTok . $segBody . $segTrail;
                            } else {
                                $out .= $segLead . $sTok . $segBody . $eTok . $segTrail;
                            }
                            // REFCORR228 (#572): when a scored [[a_]] wraps a + heading followed
                            // immediately by a nested scored [[a_]], live emits an empty outer
                            // <a></a> after the heading before opening the inner <a>.
                            $delimQ0 = preg_quote($this->wiki->delim, '/');
                            $nextUnscoredBeforeBlock = (empty($segScoredFlags[$idx + 1])
                                && $idx === $splitCount - 1
                                && isset($consumedParts[0])
                                && (preg_match('/^\n{1,2}(?:[ \t]*(?:\[\[(?:\/)?(?:div_?(?:[ \t][^\n\]]*)?\]\][ \t]*(?:\n|\z)|ul_?|ol_?|collapsible|note|=|>|<|==|(?:f[<>])?toc(?:[ \t]|\]\]))|\+{1,6}\*?[ \t]+)|-{4,}(?:\n|\z)|~{4,}[><]?(?:\n|\z)|>+ )/i', $consumedParts[0]) === 1
                                    || (preg_match('/^\n+' . $delimQ0 . '(\d+)' . $delimQ0 . '/', $consumedParts[0], $ebm0) === 1
                                        && isset($this->wiki->tokens[(int)$ebm0[1]])
                                        && in_array($this->wiki->tokens[(int)$ebm0[1]][0], array('Code', 'Math', 'Html'), true))));
                            if ($segHeadingLead && $idx < $splitCount && (!empty($segScoredFlags[$idx + 1]) || $nextUnscoredBeforeBlock)) {
                                $dupS = $this->wiki->addToken($this->rule, array('type' => 'start', 'attrs' => $segAttrs[$idx], 'scored' => true));
                                $dupE = $this->wiki->addToken($this->rule, array('type' => 'end', 'scored' => true));
                                $this->wiki->vars['scored_anchors'][$dupE] = $dupS;
                                $out .= $dupS . $dupE;
                            }
                            if (!$segScored && !$segDeferClose && $idx < $splitCount
                                && preg_match('/\[\[\/table\]\][ \t]*\n*\z/i', $segBody) === 1
                                && isset($segments[$idx + 1])
                                && preg_match('/\n(?:[ \t]*:[^\n:]+: |[ \t]*[*#] |\+{1,6}\*?[ \t]+|>+ |-{4,}|~{4,}[><]?|[ \t]*\|\|)/', $segments[$idx + 1]) === 1) {
                                $dupS = $this->wiki->addToken($this->rule, array('type' => 'start', 'attrs' => $segAttrs[$idx]));
                                $dupE = $this->wiki->addToken($this->rule, array('type' => 'end'));
                                $out .= $dupS . $dupE;
                            }
                        }
                        $lastSegScored = !empty($segScoredFlags[$splitCount]);
                        // REFCORR158 (#307): strip trailing \n from $consumedText before
                        // an outer scored [[/a]] closer (matching the single-anchor path).
                        // REFCORR162 (#327) / REFCORR188 (#422): when the innermost split
                        // segment is a scored [[a_]], strip trailing horizontal whitespace
                        // and/or newlines from $consumedText before the outer [[/a]] closer.
                        // REFCORR222 (#548): in 3+ deep nested anchors, when an intermediate
                        // [[/a]] closes an intermediate scored [[a_]], strip its trailing \n
                        // so adjacent tail text joins onto the same line.
                        $emitConsumed = '';
                        $numParts = count($consumedParts);
                        $hasUnscoredInterBreak = false;
                        for ($ci = 0; $ci < $numParts; $ci++) {
                            $part = $consumedParts[$ci];
                            // REFCORR228 (#569): when an intermediate [[/a]] closed a scored
                            // [[a_]], also strip the leading single newline of the next part.
                            if ($ci > 0
                                && !empty($segScoredFlags[$splitCount - $ci])
                                && substr($part, 0, 1) === "\n"
                                && substr($part, 0, 2) !== "\n\n") {
                                $part = substr($part, 1);
                            }
                            if ($ci < $numParts - 1) {
                                $interScored = !empty($segScoredFlags[$splitCount - 1 - $ci]);
                                if ($interScored
                                    && substr($part, -1) === "\n"
                                    && substr($part, -2) !== "\n\n"
                                    && preg_match('/(?:^|\n)(?:>+ [^\n]*|\+{1,6}\*?[ \t]+[^\n]*|-{4,}|~{4,}[><]?)\n\z/', $part) !== 1) {
                                    $part = substr($part, 0, -1);
                                } elseif (!$interScored
                                    && substr($part, -1) === "\n"
                                    && substr($part, -2) !== "\n\n"
                                    && substr($consumedParts[$ci + 1], 0, 1) === "\n") {
                                    // REFCORR228 (#570) + REFCORR233 (#601): when an intermediate [[/a]] closes an
                                    // unscored [[a]], prevent adjacent single newlines from fusing
                                    // into a synthetic blank line (\n\n) that splits into <p>. When the part
                                    // ends with a block line (+ heading, ----, ~~~~, > quote), keep its
                                    // trailing \n intact and only emit a Newline token after it when the
                                    // next part starts with non-block text.
                                    if (preg_match('/(?:^|\n)(?:>+ [^\n]*|\+{1,6}\*?[ \t]+[^\n]*|-{4,}|~{4,}[><]?)\n\z/', $part) === 1) {
                                        if (preg_match('/^\n(?:[ \t]*(?:\[\[(?:\/)?(?:div_?(?:[ \t][^\n\]]*)?\]\][ \t]*(?:\n|\z)|ul_?|ol_?|collapsible|note|=|>|<|==)|\+{1,6}\*?[ \t]+)|-{4,}(?:\n|\z)|~{4,}[><]?(?:\n|\z)|>+ )/i', $consumedParts[$ci + 1]) !== 1) {
                                            $part .= $this->wiki->addToken('Newline', array());
                                            $consumedParts[$ci + 1] = substr($consumedParts[$ci + 1], 1);
                                            $hasUnscoredInterBreak = true;
                                        }
                                    } else {
                                        $part = substr($part, 0, -1) . $this->wiki->addToken('Newline', array());
                                        $hasUnscoredInterBreak = true;
                                    }
                                }
                            }
                            $emitConsumed .= $part;
                        }
                        $consumedEndsWithBlock = false;
                        $consumedStartsBlock = false;
                        $consumedStartsHtml = false;
                        if ($lastSegScored) {
                            // REFCORR225 (#561) + REFCORR236 (#613): preserve leading newlines before
                            // block lines/tags and early-tokenized Code/Math/Html placeholders.
                            $delimQ1 = preg_quote($this->wiki->delim, '/');
                            $consumedStartsEarly = (preg_match('/^\n+' . $delimQ1 . '(\d+)' . $delimQ1 . '/', $emitConsumed, $em1) === 1
                                && isset($this->wiki->tokens[(int)$em1[1]])
                                && in_array($this->wiki->tokens[(int)$em1[1]][0], array('Code', 'Math', 'Html'), true));
                            if ($consumedStartsEarly && $this->wiki->tokens[(int)$em1[1]][0] === 'Html') {
                                $consumedStartsHtml = true;
                            }
                            $consumedStartsBlock = $consumedStartsEarly
                                || (preg_match('/^\n{1,2}(?:[ \t]*(?:\[\[(?:\/)?(?:div_?(?:[ \t][^\n\]]*)?\]\][ \t]*(?:\n|\z)|ul_?|ol_?|collapsible|note|=|>|<|==|(?:f[<>])?toc(?:[ \t]|\]\]))|\+{1,6}\*?[ \t]+)|-{4,}(?:\n|\z)|~{4,}[><]?(?:\n|\z)|>+ )/i', $emitConsumed) === 1);
                            // REFCORR302 (#879): when an unsplit literal inner [[a...]] remained
                            // inside the last scored segment ($numInner > $splitCount), the closer
                            // before $emitConsumed closed that literal inner opener rather than a
                            // scored [[a_]], so preserve the leading newline before tail text.
                            $hasUnsplitInner = ($numInner > $splitCount);
                            if ($scored && !$consumedStartsBlock && !$hasUnsplitInner && preg_match('/^\n{1,2}(?=[^\n])/s', $emitConsumed, $clm)) {
                                $emitConsumed = substr($emitConsumed, strlen($clm[0]));
                            }
                            // REFCORR228 (#578): preserve trailing newline when consumed tail ends
                            // with a block line (+ heading, > blockquote, ----, ~~~~) so the next
                            // line is not merged into the heading/block.
                            if (preg_match('/(?:^|\n)(>+) [^\n]*\z/', $out, $outBqC) === 1
                                && preg_match('/^\n(' . preg_quote($outBqC[1], '/') . ') \z/', $emitConsumed) === 1) {
                                $emitConsumed = '';
                            } elseif (preg_match('/(?:^|\n)(?:>+ [^\n]*|\+{1,6}\*?[ \t]+[^\n]*|-{4,}|~{4,}[><]?)\n\z/', $emitConsumed) === 1) {
                                $consumedEndsWithBlock = true;
                            } else {
                                $emitConsumed = preg_replace('/[ \t\n]+\z/', '', $emitConsumed);
                            }
                        } elseif ($scored) {
                            // REFCORR233 (#606): when consumed tail begins with newlines followed
                            // by an early-tokenized Code/Math/Html placeholder, strip the leading
                            // newlines so the block glues directly onto the inner </a> as on live.
                            $delimQ = preg_quote($this->wiki->delim, '/');
                            $consumedStartsEarlyBlock = false;
                            if (preg_match('/^\n+' . $delimQ . '(\d+)' . $delimQ . '/', $emitConsumed, $em)
                                && isset($this->wiki->tokens[(int)$em[1]])
                                && in_array($this->wiki->tokens[(int)$em[1]][0], array('Code', 'Math', 'Html'), true)) {
                                $consumedStartsEarlyBlock = true;
                                $emitConsumed = ltrim($emitConsumed, "\n");
                            }
                            // REFCORR231 (#594): preserve leading newline before a block line
                            // (+ heading, ----, ~~~~, > blockquote, block tag) after an inner
                            // unscored [[/a]] so line-anchored block rules still match, and keep
                            // the preceding split-anchor run bare (no <p> wrapper).
                            $consumedStartsBlock = !$consumedStartsEarlyBlock
                                && (preg_match('/^\n{1,2}(?:[ \t]*(?:\[\[(?:\/)?(?:div_?(?:[ \t][^\n\]]*)?\]\][ \t]*(?:\n|\z)|ul_?|ol_?|collapsible|note|=|>|<|==|(?:f[<>])?toc(?:[ \t]|\]\]))|\+{1,6}\*?[ \t]+)|-{4,}(?:\n|\z)|~{4,}[><]?(?:\n|\z)|>+ )/i', $emitConsumed) === 1);
                            if (($consumedStartsBlock || $hoistedBqPrefix) && isset($lastSegEndTok) && $firstStartTok !== null) {
                                $this->wiki->vars['scored_anchors'][$lastSegEndTok] = $firstStartTok;
                            }
                            if (!$consumedStartsEarlyBlock && !$consumedStartsBlock && preg_match('/^\n{1,2}(?=[^\n])/s', $emitConsumed, $clm)) {
                                $emitConsumed = substr($emitConsumed, strlen($clm[0]));
                            }
                            if (substr($emitConsumed, -1) === "\n") {
                                if (trim($emitConsumed, " \t\n") === '') {
                                    $emitConsumed = substr($emitConsumed, 0, -1);
                                } elseif (preg_match('/(?:^|\n)(?:>+ [^\n]*|\+{1,6}\*?[ \t]+[^\n]*|[ \t]*[*#][ \t]+[^\n]*|-{4,}|~{4,}[><]?|[ \t]*\[\[(?:f[<>])?toc(?:[ \t][^\n\]]*)?\]\][ \t]*)\n\z/i', $emitConsumed) === 1
                                    && !($matchHasSiblings && preg_match('/\[\[a_(?:\s[^\]]*)?\]\][^\n]*\[\[\/a\]\]\n[ \t]*[*#][ \t]+[^\n]*\n\z/i', $emitConsumed) === 1)) {
                                    // REFCORR231 (#594) + REFCORR233 (#605): keep trailing newline after a
                                    // block line; if a single newline + non-block text follows the outer
                                    // [[/a]], preserve that break as a Newline (<br />) token.
                                    $afterOuterPos = $fullEnd + $consumedLen;
                                    if ($afterOuterPos < $srcLen && $source[$afterOuterPos] === "\n"
                                        && ($afterOuterPos + 1 >= $srcLen || $source[$afterOuterPos + 1] !== "\n")
                                        && preg_match('/^\n(?:[ \t]*(?:\[\[(?:\/)?(?:div_?(?:[ \t][^\n\]]*)?\]\][ \t]*(?:\n|\z)|ul_?|ol_?|collapsible|note|=|>|<|==)|\+{1,6}\*?[ \t]+)|-{4,}(?:\n|\z)|~{4,}[><]?(?:\n|\z)|>+ )/i', substr($source, $afterOuterPos)) !== 1) {
                                        $emitConsumed .= $this->wiki->addToken('Newline', array());
                                        $consumedLen++;
                                    }
                                } elseif ($matchHasSiblings && preg_match('/\[\[a_(?:\s.[^\]]*)?\]\][^\n]*\[\[\/a\]\]\n\z/si', $emitConsumed) === 1) {
                                    // REFCORR268 (#740): when a scored outer [[a_]] tail ends with a
                                    // sibling inner scored [[a_ ...]]...[[/a]] followed by a single
                                    // newline before the outer [[/a]], strip the trailing newline
                                    // without emitting <br />.
                                    $emitConsumed = substr($emitConsumed, 0, -1);
                                } elseif (substr($emitConsumed, -2) !== "\n\n") {
                                    // REFCORR219 (#533) + REFCORR222 (#549): when a scored [[a_]] splits
                                    // around an unscored nested [[a]]...[[/a]] and has non-whitespace tail
                                    // text before a single newline + outer [[/a]], live preserves that
                                    // trailing newline as a <br /> (Newline token). When terminated by a
                                    // blank line (\n\n), leave \n\n intact so Paragraph splits into <p>.
                                    // REFCORR271 (#752): preserve explicit ` _\n` break syntax before outer [[/a]].
                                    // REFCORR302 (#878): when this split [[a_]] joined onto a native `* ` / `# `
                                    // list line and is followed by a single newline after the outer [[/a]], keep
                                    // the tail's `\n` literal so List closes `<li>...</li></ol>` cleanly, and
                                    // place the `<br />` (Newline token) after `\n` (consuming the post-outer `\n`).
                                    $afterOuter878 = $fullEnd + $consumedLen;
                                    $onNativeListLine878 = (preg_match('/(?:^|\n)[ \t]*[*#] [^\n]*\z/', $out) === 1);
                                    if ($onNativeListLine878
                                        && substr($emitConsumed, -3) !== " _\n"
                                        && $afterOuter878 < $srcLen
                                        && $source[$afterOuter878] === "\n"
                                        && ($afterOuter878 + 1 >= $srcLen || $source[$afterOuter878 + 1] !== "\n")) {
                                        $emitConsumed .= $this->wiki->addToken('Newline', array());
                                        $consumedLen++;
                                    } else {
                                        $stripTail = (substr($emitConsumed, -3) === " _\n") ? 3 : 1;
                                        $emitConsumed = substr($emitConsumed, 0, -$stripTail)
                                            . $this->wiki->addToken('Newline', array());
                                    }
                                }
                            }
                        }
                        // REFCORR158 (#306): when an unscored nested anchor's $consumedText
                        // ends with a single newline immediately followed by a newline after
                        // the outer [[/a]], emit a Newline token so the two newlines do not
                        // fuse into a synthetic blank line (\n\n) that splits into a new <p>.
                        $nextPos = $fullEnd + $consumedLen;
                        // REFCORR222 (#549): when a scored [[a_]] with nested [[a]] ends its
                        // consumed tail with a blank line (\n\n) followed by a single \n +
                        // non-[[a_]] text after the outer [[/a]], live keeps the outer </a> on
                        // the new paragraph's first line so that single \n renders as <br />\n.
                        if ($scored && !$lastSegScored && substr($emitConsumed, -2) === "\n\n"
                            && $nextPos < $srcLen && $source[$nextPos] === "\n"
                            && ($nextPos + 1 >= $srcLen || $source[$nextPos + 1] !== "\n")
                            && !preg_match('/^\[\[a_/i', substr($source, $nextPos + 1))) {
                            $emitConsumed .= $this->wiki->addToken('Newline', array());
                            $consumedLen++;
                            $nextPos++;
                        }
                        if (!$scored && !$lastSegScored
                            && substr($emitConsumed, -2) === "\n\n"
                            && $nextPos < $srcLen && $source[$nextPos] === "\n"
                            && ($nextPos + 1 >= $srcLen || $source[$nextPos + 1] !== "\n")
                            && preg_match('/' . preg_quote($this->wiki->delim, '/') . '(\d+)' . preg_quote($this->wiki->delim, '/') . '\n\n\z/', $emitConsumed, $mm614) === 1
                            && isset($this->wiki->tokens[(int)$mm614[1]])
                            && $this->wiki->tokens[(int)$mm614[1]][0] === 'Math'
                            && preg_match('/^\n(?:[ \t]*(?:\[\[(?:\/)?(?:div_?(?:[ \t][^\n\]]*)?\]\][ \t]*(?:\n|\z)|ul_?|ol_?|collapsible|note|=|>|<|==|(?:f[<>])?toc(?:[ \t]|\]\]))|\+{1,6}\*?[ \t]+)|-{4,}(?:\n|\z)|~{4,}[><]?(?:\n|\z)|>+ )/i', substr($source, $nextPos)) !== 1) {
                            // REFCORR236 (#614): Math appends \n\n after its placeholder; preserve the
                            // single post-outer newline before trailing text as a Newline (<br />) token.
                            $emitConsumed .= $this->wiki->addToken('Newline', array());
                            $consumedLen++;
                            $nextPos++;
                        } elseif (!$scored && !$lastSegScored && !$deferOuterBlockLine && substr($emitConsumed, -1) === "\n"
                            && substr($emitConsumed, -2) !== "\n\n"
                            && (($nextPos < $srcLen && $source[$nextPos] === "\n"
                                    && ($nextPos + 1 >= $srcLen || $source[$nextPos + 1] !== "\n" || preg_match('/(?:^|\n)[ \t]*:[^\n:]*: [^\n]*\z/', $out) !== 1 || strpos(substr($emitConsumed, 0, -1), "\n") !== false)
                                    && !preg_match('/^\[\[\/(?:li|ul|ol|cell|hcell|row|table|tab|tabview|collapsible)\]\]/i', substr($source, $nextPos + 1)))
                                || (($numParts >= 1 || $matchHasSiblings) && trim(substr($source, $nextPos), "\n") === ''))) {
                            if (preg_match('/(?:^|\n)(?:>+ [^\n]*|\+{1,6}\*?[ \t]+[^\n]*|-{4,}|~{4,}[><]?)\n\z/', $emitConsumed) === 1) {
                                // REFCORR233 (#603) + REFCORR236 (#621): keep trailing \n after block line
                                // and only emit a post-closer Newline token before non-block text.
                                if ($nextPos < $srcLen && $source[$nextPos] === "\n"
                                    && ($nextPos + 1 >= $srcLen || $source[$nextPos + 1] !== "\n")
                                    && preg_match('/^\n(?:[ \t]*(?:\[\[(?:\/)?(?:div_?(?:[ \t][^\n\]]*)?\]\][ \t]*(?:\n|\z)|ul_?|ol_?|collapsible|note|=|>|<|==|(?:f[<>])?toc(?:[ \t]|\]\]))|\+{1,6}\*?[ \t]+)|-{4,}(?:\n|\z)|~{4,}[><]?(?:\n|\z)|>+ )/i', substr($source, $nextPos)) !== 1) {
                                    $emitConsumed .= $this->wiki->addToken('Newline', array());
                                    $consumedLen++;
                                    $nextPos++;
                                }
                            } elseif ($matchHasSiblings && preg_match('/\[\[a_(?:\s.[^\]]*)?\]\][^\n]*\[\[\/a\]\]\n\z/si', $emitConsumed) === 1) {
                                // REFCORR271 (#752): when an unscored outer [[a]] sibling tail ends with
                                // a scored [[a_]] + \n before outer [[/a]] + single \n, emit a single
                                // Newline token and consume the post-closer \n so it does not double up.
                                $emitConsumed = substr($emitConsumed, 0, -1)
                                    . $this->wiki->addToken('Newline', array());
                                if ($nextPos < $srcLen && $source[$nextPos] === "\n"
                                    && ($nextPos + 1 >= $srcLen || $source[$nextPos + 1] !== "\n")) {
                                    $consumedLen++;
                                    $nextPos++;
                                }
                            } else {
                                $emitConsumed = substr($emitConsumed, 0, -1)
                                    . $this->wiki->addToken('Newline', array());
                            }
                        }
                        $out .= $emitConsumed;
                        if ($deferOuterCloseTok !== null) {
                            $deferredOuterCloseTokens[] = $deferOuterCloseTok;
                            if ($deferOuterBareBq && $lastSegScored && isset($lastSegStartTok) && strpos($emitConsumed, "\n") === false) {
                                // REFCORR326 (#951): preserve scored [[a_]] bare-paragraph suppression
                                // when the deferred outer </a> sits immediately after the inner [[a_]] line.
                                $this->wiki->vars['scored_anchors'][$deferOuterCloseTok] = $lastSegStartTok;
                            }
                            $out .= $deferOuterCloseTok;
                        }
                        // REFCORR150 (#281): when an outer scored [[a_]] wraps a block
                        // construct (e.g. [[table]]) via a nested anchor and has trailing
                        // text before its outer [[/a]], emit the outer scored closer after
                        // $consumedText so Paragraph keeps that trailing run bare.
                        if ($scored && $emitConsumed !== '' && $firstStartTok !== null
                            && ($hasUnscoredInterBreak
                                || $consumedEndsWithBlock
                                || ($lastSegScored && preg_match('/\[\[(?:table|div_?|ul_?|ol_?|collapsible|note|tabview)\b/i', $body) === 1))) {
                            $outerEndOpts = array('type' => 'end', 'scored' => true);
                            if ($consumedEndsWithBlock) {
                                $outerEndOpts['scored_bq_wrap'] = true;
                            }
                            $outerEndTok = $this->wiki->addToken($this->rule, $outerEndOpts);
                            $this->wiki->vars['scored_anchors'][$outerEndTok] = $firstStartTok;
                            $out .= $outerEndTok;
                        } elseif ($scored && $emitConsumed !== ''
                            && preg_match('/\[\[\/(?:=|>|<|==|span)\]\]\z/i', $emitConsumed) === 1) {
                            $out .= $this->wiki->addToken($this->rule, array('type' => 'end'));
                        } elseif (!$scored && $lastSegScored && ($consumedEndsWithBlock || $consumedStartsBlock || substr($emitConsumed, 0, 2) === "\n\n")
                            && $emitConsumed !== '' && isset($lastSegStartTok) && isset($lastSegEndTok)) {
                            // REFCORR233 (#602) + REFCORR236 (#613): when an unscored outer [[a]] wraps
                            // a scored inner [[a_]] whose consumed tail starts or ends with a block,
                            // live wraps the preceding anchor run in <p>. For Html (inline iframe),
                            // omit the trailing scored closer so Paragraph wraps <iframe> + tail in <p>.
                            $keepBqScored = (preg_match('/^\n>+ /', $emitConsumed) === 1
                                && preg_match('/(?:^|\n)>+ [^\n]*\z/', substr($out, 0, strlen($out) - strlen($emitConsumed) - ($deferOuterCloseTok !== null ? strlen($deferOuterCloseTok) : 0))) === 1);
                            if (!$keepBqScored) {
                                unset($this->wiki->vars['scored_anchors'][$lastSegEndTok]);
                            }
                            if (!$consumedStartsHtml) {
                                $outerEndTok = $this->wiki->addToken($this->rule, array(
                                    'type' => 'end',
                                    'scored' => true,
                                    'scored_bq_wrap' => true,
                                ));
                                $this->wiki->vars['scored_anchors'][$outerEndTok] = $lastSegStartTok;
                                $out .= $outerEndTok;
                            }
                        } elseif ($scored && $emitConsumed !== '' && !empty($segScoredFlags[$splitCount])
                            && preg_match('/(?:^|\n)(?:[ \t]*: | *[*#] )[^\n]*$/', $out) === 1
                            && preg_match('/^\n{1,2}(?:[ \t]*\[\[(?:div_?(?:[ \t][^\n\]]*)?\]\][ \t]*(?:\n|\z)|collapsible\b|note\b)|-{4,}(?:\n|\z)|~{4,}[><]?(?:\n|\z))/i', substr($source, $fullEnd + $consumedLen)) === 1) {
                            // REFCORR307 (#898): mark the outer scored [[/a]] boundary after
                            // trailing text on a `: ` deflist line so Deflist::parse() collapses
                            // newlines before an immediately following Div/Collapsible/Note/Clearfloat/Horiz.
                            $out .= $this->wiki->addToken($this->rule, array(
                                'type' => 'scored_tail_end',
                                'scored' => true,
                            ));
                        }
                    } else {
                        $sOpts = array('type' => 'start', 'attrs' => $attrs);
                        $eOpts = array('type' => 'end');
                        if ($scored) {
                            $sOpts['scored'] = true;
                            $eOpts['scored'] = true;
                        }
                        $sTok = $this->wiki->addToken($this->rule, $sOpts);
                        $eTok = $this->wiki->addToken($this->rule, $eOpts);
                        if ($scored) {
                            $this->wiki->vars['scored_anchors'][$eTok] = $sTok;
                        }
                        $out .= $sTok . $body . $eTok . $consumedText;
                    }

                    $nextPos = $fullEnd + $consumedLen;
                    $lastSegScored = ($splitCount > 0) ? !empty($segScoredFlags[$splitCount]) : $scored;
                    if ($lastSegScored) {
                        $afterScored = substr($source, $nextPos);
                        $nestedInBqLine = (preg_match('/(?:^|\n)(>+) [^\n]*$/', $out, $nbqm) === 1);
                        $nestedInHeadingLine = (preg_match('/(?:^|\n)\+{1,6}\*?[ \t]+[^\n]*\z/', $out) === 1);
                        $nextIsBlock = $nestedInHeadingLine
                            || (preg_match('/^\n{1,2}(?:[ \t]*(?:\[\[(?:\/)?(?:div_?(?:[ \t][^\n\]]*)?\]\][ \t]*(?:\n|\z)|ul_?|ol_?|collapsible)|\[\[note\b|\+{1,6}\*?[ \t]+)|-{4,}(?:\n|\z)|~{4,}[><]?(?:\n|\z)|>+ )/i', $afterScored) === 1);
                        if ($nestedInBqLine
                            && preg_match('/^\n(' . preg_quote($nbqm[1], '/') . ') (?!>)(?=[^\n])/s', $afterScored, $nbqNext)) {
                            $nextPos += strlen($nbqNext[0]);
                            $nextIsBlock = true;
                        }
                        // REFCORR302 (#877): if the following line is `[[/div]]` closing a `[[div]]`
                        // whose opener newline was already collapsed onto this scored anchor (leaving
                        // `[[div...]]` literal on the current line), `[[/div]]` is also literal text.
                        if ($nextIsBlock
                            && preg_match('/^\n{1,2}[ \t]*\[\[\/div\]\][ \t]*(?:\n|\z)/i', $afterScored) === 1
                            && preg_match('/(?:^|\n)[^\n]*\[\[div_?(?:[ \t][^\n\]]*)?\]\](?!\n)/i', $out) === 1) {
                            $nextIsBlock = false;
                        }
                        if (!$nextIsBlock && preg_match($nestedInBqLine ? '/^\n{1,2}(?=[^\n])/s' : '/^\n{1,2}(?=[^\n]|\z)/s', $afterScored, $nm)) {
                            $nextPos += strlen($nm[0]);
                        }
                    } elseif ($scored && $splitCount > 0 && $emitConsumed === ''
                        && preg_match('/^\n(?=\[\[a_(?:[\s\]]))/i', substr($source, $nextPos))) {
                        // REFCORR219 (#533): when a scored [[a_]] splits around a nested
                        // unscored [[a]]...[[/a]] with no tail text before outer [[/a]],
                        // an immediately following scored [[a_]] joins without <br />.
                        $nextPos += 1;
                    }
                    $cursor = $nextPos;
                    continue;
                }
            }

            $scoredJoinedPrev = false;
            $scoredJoinedSingleNl = false;
            $scoredBqWrap = false;
            $scoredBqLeadClosed = false;
            $scoredHeadingLead = false;
            $scoredVoidBlockBody = false;
            $prevIsBlock = false;
            if ($scored) {
                // If preceded by non-newline content across 1-2 newlines, join onto previous line,
                // EXCEPT do not pull a scored [[a_]] onto a preceding heading, horizontal rule (----),
                // or blockquote (> ) line (REFCORR94 #2461, REFCORR141 #257), or a blank-line-split
                // [[a]]\n\n[[/a]] anchor across a blank line (REFCORR125 #195).
                $prevIsBlock = (preg_match('/(?:^|\n)(?:[ \t]*\+{1,6}\*?[ \t]+[^\n]*|-{4,}|~{4,}[><]?|>+ [^\n]*)\n{1,2}$/', $out) === 1);
                $prevIsAnchor = false;
                $prevCollapsedTrailBreak = false;
                $delimQ = preg_quote($this->wiki->delim, '/');
                if (preg_match('/' . $delimQ . '(\d+)' . $delimQ . '\n{1,2}$/', $out, $am)) {
                    $atok = isset($this->wiki->tokens[(int)$am[1]]) ? $this->wiki->tokens[(int)$am[1]] : null;
                    // REFCORR246 (#657): named anchors ([[# name]]) are not [[a]]...[[/a]]
                    // elements; allow scored [[a_]] to strip the intervening newline after [[# name]].
                    if ($atok !== null && $atok[0] === 'Anchor' && !isset($atok[1]['name'])) {
                        $prevIsAnchor = true;
                    }
                } elseif (preg_match('/' . $delimQ . '(\d+)' . $delimQ . '\z/', $out, $ctm)) {
                    $ctok = isset($this->wiki->tokens[(int)$ctm[1]]) ? $this->wiki->tokens[(int)$ctm[1]] : null;
                    if ($ctok !== null && $ctok[0] === 'Anchor' && !empty($ctok[1]['scored'])) {
                        $prevCollapsedTrailBreak = true;
                    }
                }
                if (preg_match('/' . $delimQ . '(\d+)' . $delimQ . '(\n{1,3})\z/', $out, $fbm)
                    && isset($this->wiki->tokens[(int)$fbm[1]])
                    && ($this->wiki->tokens[(int)$fbm[1]][0] === 'Footnoteblock'
                        || $this->wiki->tokens[(int)$fbm[1]][0] === 'Bibliography')
                    && isset($this->wiki->tokens[(int)$fbm[1]][1]['type'])
                    && $this->wiki->tokens[(int)$fbm[1]][1]['type'] === 'end') {
                    // REFCORR169 (#351) / REFCORR209 (#487): Footnoteblock::process() and
                    // Bibliography::process() append a synthetic trailing \n, so a blank line
                    // after [[footnoteblock]] or [[/bibliography]] leaves \n\n\n;
                    // strip all 1-3 newlines so scored [[a_]] joins cleanly without <br />.
                    $out = substr($out, 0, -strlen($fbm[2]));
                    $scoredJoinedPrev = true;
                } elseif (!$prevIsBlock && !$prevIsAnchor) {
                    $isCommentOnlyPrev = function ($seg) use ($delimQ) {
                        $rest = preg_replace_callback(
                            '/' . $delimQ . '(\d+)' . $delimQ . '/',
                            function ($m) {
                                $tok = isset($this->wiki->tokens[(int)$m[1]]) ? $this->wiki->tokens[(int)$m[1]] : null;
                                return ($tok !== null && $tok[0] === 'Comment') ? '' : $m[0];
                            },
                            $seg
                        );
                        return preg_match('/^[ \t\r\n]*$/', $rest) === 1;
                    };
                    if (preg_match('/((?:\n(?:[ \t]|' . $delimQ . '\d+' . $delimQ . ')*)+)\z/', $out, $pcm)
                        && strpos($pcm[1], $this->wiki->delim) !== false
                        && $isCommentOnlyPrev($pcm[1])) {
                        $out = substr($out, 0, -strlen($pcm[1]));
                        $scoredJoinedPrev = true;
                        $scoredJoinedSingleNl = true;
                    } elseif (preg_match('/ _(\n{1,2})\z/s', $out, $pm)) {
                        // REFCORR245 (#654): preserve trailing ` _\n` explicit line break
                        // before Break rule runs (Anchor runs before Break).
                        $out = substr($out, 0, -strlen($pm[0])) . $this->wiki->addToken('Break', array('trim_preceding_space' => true));
                        $scoredJoinedPrev = true;
                        $scoredJoinedSingleNl = (strlen($pm[1]) === 1);
                    } elseif (preg_match('/([^\n])(\n{1,2})\z/s', $out, $pm)) {
                        $out = substr($out, 0, -strlen($pm[2]));
                        $scoredJoinedPrev = true;
                        $scoredJoinedSingleNl = (strlen($pm[2]) === 1);
                    }
                }
                // Strip leading blank lines ([ \t]*\n+, REFCORR147 #269 / REFCORR158 #309)
                // and a single trailing newline inside the scored anchor body,
                // EXCEPT preserve a single leading/trailing newline around > blockquote
                // (REFCORR181 #404), + heading, ---- horiz, ~~~~ clearfloat, and [[toc]]
                // lines so those line-anchored rules still match (REFCORR185 #415).
                $isAnchorCommentOnly = function ($seg) use ($delimQ) {
                    $rest = preg_replace_callback(
                        '/' . $delimQ . '(\d+)' . $delimQ . '/',
                        function ($m) {
                            $tok = isset($this->wiki->tokens[(int)$m[1]]) ? $this->wiki->tokens[(int)$m[1]] : null;
                            return ($tok !== null && $tok[0] === 'Comment') ? '' : $m[0];
                        },
                        $seg
                    );
                    return preg_match('/^[ \t\r\n]*$/', $rest) === 1;
                };
                $strippedLead = false;
                while (preg_match('/\A((?:[ \t]|' . $delimQ . '\d+' . $delimQ . ')*\n+)/', $body, $lm)
                    && $isAnchorCommentOnly($lm[1])) {
                    $body = substr($body, strlen($lm[0]));
                    $strippedLead = true;
                }
                if ($strippedLead) {
                    $bodyStartIsSourceLineStart = true;
                    if (preg_match('/^(?:>+ |\+{1,6}\*?[ \t]+)/', $body) === 1) {
                        $body = "\n" . $body;
                        $scoredBqWrap = true;
                        if (preg_match('/^\n\+{1,6}\*?[ \t]+/', $body) === 1) {
                            $scoredHeadingLead = true;
                        }
                    } elseif (preg_match('/^(?:-{4,}|~{4,}[><]?|\[\[(?:f[<>])?toc(?: [^\n]*)?\]\])(?:\n|\z)/', $body) === 1) {
                        // REFCORR334 (#976): also treat multi-line runs of void blocks
                        // (e.g. `----\n~~~~` or `~~~~\n----`) as $scoredVoidBlockBody so
                        // Anchor closes before the first void block and List/Deflist glue
                        // the first void block onto the list/deflist line as on live Wikidot.
                        if (preg_match('/^(?:(?:-{4,}|~{4,}[><]?|\[\[(?:f[<>])?toc(?: [^\n]*)?\]\])(?:\n+|\z))+\z/', $body) === 1
                            && !(preg_match('/^~{4,}[><]?\n*\z/', $body) === 1 && preg_match('/(?:^|\n)>+ [^\n]*\z/', $out) === 1)) {
                            $body = rtrim($body, "\n");
                            $scoredVoidBlockBody = true;
                        } else {
                            $body = "\n" . $body;
                            $scoredBqWrap = true;
                        }
                    } elseif (preg_match('/(?:^|\n)(?:>+ |\+{1,6}\*?[ \t]+)[^\n]*\z/', $out) === 1) {
                        // REFCORR311 (#909) + REFCORR312 (#911): when a multiline scored
                        // [[a_]] opens on a `>+ ` blockquote or `+`/`+*` heading line and
                        // its body begins with a newline followed by non-block content,
                        // preserve the leading newline so Blockquote/Heading closes before
                        // the body rather than pulling it inside <blockquote>/<h1>..<h6>.
                        $body = "\n" . $body;
                        if (preg_match('/(?:^|\n)>+ [^\n]*\z/', $out) === 1) {
                            $scoredBqLeadClosed = true;
                        }
                    }
                }
                if (!$scoredVoidBlockBody
                    && (substr($body, -1) === "\n"
                        || (preg_match('/\n(?:[ \t]|' . $delimQ . '\d+' . $delimQ . ')*\z/', $body, $tcm)
                            && $isAnchorCommentOnly($tcm[0])))) {
                    if (preg_match('/(?:^|\n)(?:>+ [^\n]*|\+{1,6}\*?[ \t]+[^\n]*|-{4,}|~{4,}[><]?|\[\[(?:f[<>])?toc(?: [^\n]*)?\]\])\n\z/', $body) === 1) {
                        $scoredBqWrap = true;
                    } else {
                        // REFCORR195 (#448) + REFCORR216 (#518): strip all trailing
                        // blank lines and indented standalone Comment lines inside
                        // scored [[a_]] before [[/a]], matching live Wikidot.
                        while (preg_match('/\n(?:[ \t]|' . $delimQ . '\d+' . $delimQ . ')*\z/', $body, $tm)
                            && $isAnchorCommentOnly($tm[0])) {
                            $body = substr($body, 0, strlen($body) - strlen($tm[0]));
                            if (substr($body, -2) === ' _') {
                                $body = substr($body, 0, -2) . $this->wiki->addToken('Break', array('trim_preceding_space' => true));
                                break;
                            }
                        }
                    }
                }
            }

            // Boundary horizontal space movement (spaces/tabs at body edges).
            $allowStrongEdgeStrip = (!$bodyStartIsSourceLineStart
                && preg_match('/^\*\*[ \t]+\z/', $body) === 1
                && strpos(substr($source, $fullEnd), '**') === false);
            $edge = Text_Wiki_Internal_WikidotInlineEdgeHelper::hoistHorizontalEdges(
                $body,
                array(
                    'preserve_block_markers' => 'anchor',
                    'trail_anchor' => 'end_only',
                    'allow_strong_edge_strip' => $allowStrongEdgeStrip,
                )
            );
            $leadSpace = ($edge['lead'] !== '');
            $trailSpace = ($edge['trail'] !== '');
            $body = $edge['body'];

            // REFCORR216 (#519): on live Wikidot, empty `@@@@` renders an empty
            // `<span style="white-space: pre-wrap;"></span>` in Stage 1, which
            // prevents libtidy from trimming a following space inside `<a>` when
            // the anchor follows a block element (e.g. `[[note]]...[[/note]]`).
            // Replace the leading empty non-angle Raw token with an empty Span
            // pair so Tighten does not strip it and Stage 2 libtidy preserves the
            // space after block elements while still trimming it at BOF.
            if ($scored
                && preg_match('/\A' . $delimQ . '(\d+)' . $delimQ . '([ \t]+)(?=\S)/', $body, $erawm)
                && isset($this->wiki->tokens[(int)$erawm[1]])
                && $this->wiki->tokens[(int)$erawm[1]][0] === 'Raw'
                && isset($this->wiki->tokens[(int)$erawm[1]][1]['text'])
                && $this->wiki->tokens[(int)$erawm[1]][1]['text'] === ''
                && empty($this->wiki->tokens[(int)$erawm[1]][1]['angle'])) {
                $emptySpanS = $this->wiki->addToken('Span', array('type' => 'start', 'args' => array('style' => 'white-space: pre-wrap;')));
                $emptySpanE = $this->wiki->addToken('Span', array('type' => 'end'));
                $body = $emptySpanS . $emptySpanE . substr($body, strlen($erawm[0]) - strlen($erawm[2]));
            }

            $nextPos = $fullEnd;
            $bqScoredJoin = false;
            $scoredCollapsedTrailBreak = false;
            if ($scored) {
                // If followed by 1-2 newlines and then non-newline content, join the following line,
                // EXCEPT do not pull a following block directive (e.g. [[div_]]), heading,
                // horizontal rule (----), or blockquote (> ) onto the scored anchor line
                // (REFCORR94 #2461, REFCORR141 #257); closing directives such as [[/div]]
                // are NOT excluded so scored [[a_]] joins them (REFCORR137 #243).
                // REFCORR173 (#369): when on a > blockquote line, do not pull a non-blockquote
                // pipe table (|| ...) into the blockquote; conversely, when the next line is a
                // same-depth blockquote pipe-table line (> || ...), splice it onto the scored
                // anchor before Table runs so it stays literal inside <blockquote>.
                $afterScored = substr($source, $fullEnd);
                $inBqLine = (preg_match('/(?:^|\n)(>+) [^\n]*\z/', $out, $bqm) === 1);
                $inHeadingLine = (strpos($m[3][0], "\n") === false
                    && preg_match('/(?:^|\n)\+{1,6}\*?[ \t]+[^\n]*\z/', $out) === 1);
                // REFCORR286 (#810): also detect when the scored anchor body itself
                // ends on a `> ` blockquote line (opened outside blockquote, closed inside).
                $endsInBqLine = (!$scoredBqWrap && preg_match('/(?:^|\n)(>+) [^\n]*$/', $m[3][0], $bodyBqm) === 1);
                $nextIsBlock = $inHeadingLine
                    || (preg_match('/^\n{1,2}(?:[ \t]*(?:\[\[(?:div_?(?:[ \t][^\n\]]*)?\]\][ \t]*(?:\n|\z)|ul_|ol_|collapsible|note|(?:f[<>])?toc(?:[ \t]|\]\]))|\+{1,6}\*?[ \t]+)|-{4,}(?:\n|\z)|~{4,}[><]?(?:\n|\z)|>+(?: |\n|\z))/i', $afterScored) === 1);
                if (!$nextIsBlock
                    && preg_match('/^\n{1,2}' . $delimQ . '(\d+)' . $delimQ . '/', $afterScored, $nbm)
                    && isset($this->wiki->tokens[(int)$nbm[1]])
                    && $this->wiki->tokens[(int)$nbm[1]][0] === 'Bibliography'
                    && isset($this->wiki->tokens[(int)$nbm[1]][1]['type'])
                    && $this->wiki->tokens[(int)$nbm[1]][1]['type'] === 'start') {
                    // REFCORR209 (#487): Bibliography runs before Anchor; do not pull
                    // an already-tokenized Bibliography block onto a preceding scored [[a_]].
                    $nextIsBlock = true;
                }
                // REFCORR216 (#520): `[[note]]` only forms a block if it has a
                // newline after `[[note]]`, a matching `[[/note]]`, and its opener
                // newline will not be collapsed by an immediately following scored
                // `[[a_]]` or `[[span_]]` (which leaves `[[note]]` literal).
                if ($nextIsBlock
                    && preg_match('/^\n{1,2}[ \t]*\[\[note\]\](.*)$/si', $afterScored, $nmNote)) {
                    $noteRest = $nmNote[1];
                    $noteValid = (preg_match('/\A\n(?!\[\[(?:a_|span_)(?:\s.[^\]]*)?\]\])/is', $noteRest) === 1
                        && stripos($noteRest, '[[/note]]') !== false);
                    if (!$noteValid) {
                        $nextIsBlock = false;
                    }
                }
                // REFCORR302 (#877): mirror the [[note]] validity check for [[div]]/[[div_]]:
                // if the opener newline after [[div...]] will be collapsed by an immediately
                // following scored [[a_]] or [[span_]], [[div]] is demoted to literal text.
                if ($nextIsBlock
                    && preg_match('/^\n{1,2}[ \t]*\[\[div_?(?:[ \t][^\n\]]*)?\]\][ \t]*(.*)$/si', $afterScored, $nmDiv)) {
                    $divRest = $nmDiv[1];
                    $divValid = (preg_match('/\A\n(?!\[\[(?:a_|span_)(?:\s.[^\]]*)?\]\])/is', $divRest) === 1
                        && stripos($divRest, '[[/div]]') !== false);
                    if (!$divValid) {
                        $nextIsBlock = false;
                    }
                }
                if ($nextIsBlock && !$inBqLine
                    && preg_match('/(?:^|\n)[ \t]*\|\|[^\n]*\z/', $out) === 1
                    && preg_match('/^\n{1,2}(?:[ \t]*\+{1,6}\*?[ \t]+|-{4,}(?:\n|\z)|~{4,}[><]?(?:\n|\z))/', $afterScored) === 1) {
                    // REFCORR312 (#914) + REFCORR313 (#916): on live Wikidot, Heading,
                    // Horiz, and Clearfloat run before scored [[a_]], so scored [[a_]]
                    // after a `||` pipe-table row collapses the newline before those block
                    // tokens and Table swallows them into the table row.
                    $nextIsBlock = false;
                }
                if (!$nextIsBlock && $inBqLine && preg_match('/^\n{1,2}[ \t]*\|\|/', $afterScored) === 1) {
                    $nextIsBlock = true;
                }
                // REFCORR297 (#859): when a scored [[a_]] sits on a `> ` blockquote line
                // following a `> ||` pipe-table line and is followed by a blank line (`\n\n`)
                // exiting the blockquote, do not consume `\n\n` and pull the post-blockquote
                // paragraph inside the blockquote (matching live Wikidot, where Blockquote
                // closes before `\n\n` and Table swallows only the closing `</blockquote>`).
                // REFCORR298 (#862): also stop before any single-newline exit from
                // the blockquote (e.g. plain text, `* item`, `: term : def`).
                // REFCORR300 (#869): any `> ` blockquote line ending in a scored
                // `[[a_]]` followed by `\n(?!>)` exits the blockquote on live Wikidot
                // (Blockquote closes before scored `[[a_]]` runs).
                // REFCORR304 (#887): also stop before malformed `>text` (no space
                // after `>`), which Blockquote drops at start-of-line on live Wikidot.
                if (!$nextIsBlock && $inBqLine
                    && !(($scoredBqWrap || $scoredBqLeadClosed) && preg_match('/^\n{2,}(?!>)/', $afterScored) === 1 && preg_match('/(?:^|\n)>+ [^\n]*\z/', $m[3][0]) !== 1)
                    && !($scoredVoidBlockBody && preg_match('/^\n{1,2}(?!>)/', $afterScored) === 1)
                    && preg_match('/^\n/', $afterScored) === 1) {
                    $nextIsBlock = true;
                }
                if (!$nextIsBlock && $scoredBqWrap && preg_match('/^\n>/', $afterScored) === 1) {
                    $nextIsBlock = true;
                }
                // REFCORR184 (#413): outside `> ` blockquote lines (where Blockquote
                // requires a trailing newline to match), also consume trailing \n{1,2}
                // at EOF so a final `* item` / `# item` line inside scored `[[a_ ...]]`
                // is not matched by List as a separate <ul>/<ol>.
                // REFCORR268 (#737) + REFCORR270 (#745): on follow-up sibling passes
                // ($pass > 0), only suppress trailing-\n consumption when the sibling
                // scored [[a_]] sits on a native list line (`# ` / `* `), so non-list
                // sibling [[a_]] still collapses \n before `* `, `# `, or `: ` lines.
                $inListLine = (preg_match('/(?:^|\n)[ \t]*(?:[*#][ \t]|:[^\n:]*: )[^\n]*\z/', $out) === 1);
                $sibInsideDeferredOuter = false;
                if ($pass > 0 && !empty($deferredOuterCloseTokens)) {
                    foreach ($deferredOuterCloseTokens as $dTok) {
                        if (strpos($afterScored, $dTok) !== false) {
                            $sibInsideDeferredOuter = true;
                            break;
                        }
                    }
                }
                $trailNlRe = ($pass > 0)
                    ? ($sibInsideDeferredOuter ? '/^\n{1,2}(?=[^\n])/s' : '/^\n(?=[^\n])/s')
                    : ($inBqLine ? '/^\n{1,2}(?=[^\n])/s' : '/^\n{1,2}(?=[^\n]|\z)/s');
                if (($pass === 0 || !$inListLine || $sibInsideDeferredOuter) && !$nextIsBlock && !$endsInBqLine && preg_match($trailNlRe, $afterScored, $nm)) {
                    $nextPos += strlen($nm[0]);
                    $scoredCollapsedTrailBreak = true;
                } elseif (($pass === 0 || !$inListLine) && !$nextIsBlock && !$inBqLine && !$endsInBqLine
                    && preg_match('/^\n{1,4}(?=' . $delimQ . '(\d+)' . $delimQ . ')/', $afterScored, $cm)
                    && isset($this->wiki->tokens[(int)$cm[1]])
                    && $this->wiki->tokens[(int)$cm[1]][0] === 'Code') {
                    // REFCORR312 (#912): Code::process() frames its token with leading \n\n,
                    // turning a blank line before [[code]] into \n\n\n\n; consume all 1-4
                    // newlines so scored [[a_]] on a native list item keeps <div class="code">
                    // inside <li>, matching live Wikidot.
                    $nextPos += strlen($cm[0]);
                    $scoredCollapsedTrailBreak = true;
                } elseif ($pass === 0 && !$nextIsBlock && preg_match($inBqLine ? '/^[ \t]+(?=\n*\z)/' : '/^[ \t]+\n*\z/', $afterScored, $nm)) {
                    // REFCORR200 (#462): consume trailing horizontal whitespace at EOF
                    // after scored [[a_ ...]]...[[/a]] so Paragraph leaves it unwrapped
                    // (matching live Wikidot, which trims trailing whitespace at EOF);
                    // inside `> ` blockquote lines, preserve the trailing newline for
                    // Blockquote.
                    $nextPos += strlen($nm[0]);
                    if (!$inBqLine) {
                        $scoredCollapsedTrailBreak = true;
                    }
                } elseif ($nextIsBlock
                    && ($inBqLine || $endsInBqLine)
                    // REFCORR299 (#865, #866): allow literal `>` text after the
                    // same-depth `>+ ` prefix (removing `(?!>)`) and skip any number
                    // of blank same-depth `>+` lines (which Blockquote collapses).
                    && preg_match('/^\n(?:' . preg_quote($endsInBqLine ? $bodyBqm[1] : $bqm[1], '/') . '[ \t]*\n|>+[^ >\n][^\n]*\n)*' . preg_quote($endsInBqLine ? $bodyBqm[1] : $bqm[1], '/') . ' (?!-{4,}(?:\n|\z)|[ \t]*(?:\[\[(?:div_?(?:[ \t][^\n\]]*)?\]\][ \t]*(?:\n|\z)|table|ul_?|ol_?|collapsible|note)|\+{1,6}\*?[ \t]+))[^\n]/i', $afterScored) === 1) {
                    // REFCORR288 (#820): match continuation blockquote prefix against the
                    // closer's depth ($bodyBqm[1]) when $body crosses blockquote depths.
                    if (preg_match('/^\n' . preg_quote($endsInBqLine ? $bodyBqm[1] : $bqm[1], '/') . ' (?=[ \t]*\|\|)/', $afterScored, $bqpm) === 1) {
                        $nextPos += strlen($bqpm[0]);
                    }
                    // REFCORR141 (#257) + REFCORR286 (#810): defer line joining inside >
                    // blockquotes until after Blockquote strips the continuation "> " prefix.
                    $bqScoredJoin = true;
                }
            }

            $prefix = '';
            // REFCORR147 (#269), REFCORR192 (#438), REFCORR307 (#896) & REFCORR308 (#902):
            // scored [[a_]] never hoists leading inner horizontal whitespace outside <a>.
            if ($leadSpace && !$scored) {
                $prevChar = ($out !== '') ? substr($out, -1) : '';
                if ($prevChar !== '' && $prevChar !== "\n" && $prevChar !== ' ' && $prevChar !== "\t") {
                    $prefix = ' ';
                }
            }

            // REFCORR190 (#425): when scored [[a_]] collapses a trailing line
            // break, do not hoist trailing inner horizontal whitespace outside </a>.
            $suffix = '';
            if ($trailSpace && !$scoredCollapsedTrailBreak) {
                $nextChar = ($nextPos < $srcLen) ? $source[$nextPos] : '';
                if ($nextChar !== '' && $nextChar !== "\n" && $nextChar !== ' ' && $nextChar !== "\t") {
                    // REFCORR141 (#254): emit the hoisted trailing space with edge_trail on
                    // $endOpts so Colortext::parse() restores it inside <Anchor_end> before
                    // paired inline delimiters run and Tighten ejects it cleanly afterwards.
                    $suffix = ' ';
                }
            }

            $blockLedBare = preg_match('/\[\[\/(?:div|divalign|=|>|collapsible)\]\]\n$/i', $out) === 1;
            $hasMathBlock = false;
            if (strpos($body, $this->wiki->delim) !== false) {
                $delimQ = preg_quote($this->wiki->delim, '/');
                if (preg_match_all('/' . $delimQ . '([0-9]+)' . $delimQ . '/', $body, $btms)) {
                    foreach ($btms[1] as $btid) {
                        $btok = isset($this->wiki->tokens[(int)$btid]) ? $this->wiki->tokens[(int)$btid] : null;
                        if ($btok !== null && ($btok[0] === 'Math' || $btok[0] === 'Bibliography')) {
                            $hasMathBlock = true;
                            break;
                        }
                    }
                }
            }
            // REFCORR123 (#185, #186): do not pre-split [[a]] at blank lines when
            // the body holds native list items or a [[math]] block token; let
            // Stage 2 libtidy redistribute <a> cleanly across blocks.
            if (!$scored && !$blockLedBare && !$hasMathBlock && strpos($body, "\n\n") !== false && strpos($body, '[[') === false
                && preg_match('/^\s*\|\|/m', $body) !== 1
                && preg_match('/^[ \t]*[*#][ \t]/m', $body) !== 1) {
                // Paragraph split inside plain [[a ...]]...[[/a]]: wrap each paragraph run.
                $parts = preg_split('/(\n{2,})/', $body, -1, PREG_SPLIT_DELIM_CAPTURE);
                $rebuilt = '';
                $lastIdx = count($parts) - 1;
                foreach ($parts as $idx => $part) {
                    if ($idx % 2 === 1) {
                        $rebuilt .= $part;
                    } else {
                        $startTok = $this->wiki->addToken($this->rule, array('type' => 'start', 'attrs' => $attrs));
                        $segEndOpts = array('type' => 'end', 'blank_line_split' => true);
                        if ($idx === $lastIdx && $suffix !== '') {
                            $segEndOpts['edge_trail'] = $suffix;
                        }
                        $endTok = $this->wiki->addToken($this->rule, $segEndOpts);
                        $rebuilt .= $startTok . $part . $endTok;
                    }
                }
                $out .= $prefix . $rebuilt . $suffix;
            } else {
                $startOpts = array('type' => 'start', 'attrs' => $attrs);
                if ($prefix !== '') {
                    $startOpts['edge_lead'] = $prefix;
                }
                $endOpts = array('type' => 'end');
                if ($scoredCollapsedTrailBreak) {
                    $endOpts['scored_collapsed_trail_break'] = true;
                }
                if ($suffix !== '') {
                    $endOpts['edge_trail'] = $suffix;
                }
                if ($scored) {
                    $startOpts['scored'] = true;
                    $endOpts['scored'] = true;
                    if ($bqScoredJoin) {
                        $endOpts['bq_scored_join'] = true;
                        // REFCORR288 (#820) + REFCORR293 (#843, #845): when scored [[a_]]
                        // drops blockquote depth (e.g. `>>` -> `>`, or `>>>` -> `>` -> `>>`)
                        // and joins a continuation blockquote line, emit a literal "\n"
                        // token at each depth-drop line boundary (unless that line already
                        // ends with a trailing ` _` Break, whose `<br />\n` provides the
                        // newline) so Stage 2 libtidy matches live's `\n</blockquote>` flush.
                        if ($inBqLine && $endsInBqLine && strpos($body, "\n") !== false) {
                            $bLines = explode("\n", $body);
                            $curDepth = strlen($bqm[1]);
                            $nlTok = null;
                            for ($bi = 1, $bn = count($bLines); $bi < $bn; $bi++) {
                                $nextDepth = 0;
                                if (preg_match('/^(>+) /', $bLines[$bi], $dm) === 1) {
                                    $nextDepth = strlen($dm[1]);
                                }
                                if ($nextDepth > 0 && $nextDepth < $curDepth) {
                                    if (preg_match('/ _\z/', $bLines[$bi - 1]) !== 1) {
                                        if ($nlTok === null) {
                                            $nlTok = $this->wiki->addToken($this->rule, array('type' => 'literal', 'text' => "\n"));
                                        }
                                        $bLines[$bi - 1] .= $nlTok;
                                    }
                                }
                                if ($nextDepth > 0) {
                                    $curDepth = $nextDepth;
                                }
                            }
                            if ($nlTok !== null) {
                                $body = implode("\n", $bLines);
                            }
                        }
                    }
                    if ($scoredBqWrap) {
                        $startOpts['scored_bq_wrap'] = true;
                        $endOpts['scored_bq_wrap'] = true;
                    }
                    if (!empty($prevIsBlock) || ($pass === 0 && preg_match('/(?:^|\n)>+ \z/', $out) === 1)) {
                        $startOpts['scored_after_block'] = true;
                    }
                }
                if ($scoredVoidBlockBody) {
                    $closeOpts = array('type' => 'end', 'scored' => true);
                    $sentinelOpts = array('type' => 'literal', 'text' => '', 'scored' => true, 'scored_bq_wrap' => true);
                    if ($suffix !== '') {
                        $sentinelOpts['edge_trail'] = $suffix;
                    }
                    $startTok = $this->wiki->addToken($this->rule, $startOpts);
                    $closeTok = $this->wiki->addToken($this->rule, $closeOpts);
                    $sentinelTok = $this->wiki->addToken($this->rule, $sentinelOpts);
                    $this->wiki->vars['scored_anchors'][$closeTok] = $startTok;
                    $this->wiki->vars['scored_anchors'][$sentinelTok] = $startTok;
                    $out .= $prefix . $startTok . $closeTok . "\n" . $body . "\n" . $sentinelTok . $suffix;
                } else {
                    $startTok = $this->wiki->addToken($this->rule, $startOpts);
                    $endTok = $this->wiki->addToken($this->rule, $endOpts);
                    // REFCORR268 (#737, #740): only register pass-0 scored anchors in
                    // scored_anchors; sibling inner [[a_]] parsed on follow-up passes
                    // inside an outer anchor must not suppress <p> wrapping.
                    if ($scored && !($scoredBqLeadClosed && $scoredCollapsedTrailBreak) && ($pass === 0 || (!empty($nextIsBlock) && empty($inBqLine) && preg_match('/^\n{1,2}(?:[ \t]*(?:\+{1,6}\*?[ \t]+|\[\[(?:collapsible|note)(?:[ \t\n\]]|\z))|-{4,}(?:\n|\z)|~{4,}[><]?(?:\n|\z)|>+ )/i', $afterScored) === 1))) {
                        $this->wiki->vars['scored_anchors'][$endTok] = $startTok;
                        if ($scoredHeadingLead) {
                            $this->wiki->vars['scored_anchors'][$startTok] = $startTok;
                        }
                        // REFCORR286 (#809) + REFCORR288 (#821): when a scored [[a_]] opens
                        // anywhere on a `>+ ` blockquote line and spans across a `>+ ` depth
                        // transition in $body, register $startTok in scored_anchor_starts so
                        // Paragraph keeps the opening segment bare (no <p> wrapper) and Stage 2
                        // libtidy closes <a> before the nested <blockquote> rather than duplicating it.
                        if ($pass === 0 && $inBqLine && preg_match('/\n>+ /', $body) === 1) {
                            if (!isset($this->wiki->vars['scored_anchor_starts']) || !is_array($this->wiki->vars['scored_anchor_starts'])) {
                                $this->wiki->vars['scored_anchor_starts'] = array();
                            }
                            $this->wiki->vars['scored_anchor_starts'][$startTok] = true;
                        }
                    }
                    $out .= $prefix . $startTok . $body . $endTok . $suffix;
                }
            }

            $cursor = $nextPos;
        }

        if ($cursor < $srcLen) {
            $out .= substr($source, $cursor);
        }

        $this->wiki->source = $out;
        if (!$hasNestedSiblings) {
            break;
        }
        }
    }

    function collapseEmptyAnchorMultiplicity()
    {
        $source = $this->wiki->source;
        $out = '';
        $cursor = 0;
        $pos = 0;
        $len = strlen($source);
        $changed = false;

        while (($start = stripos($source, '[[a]]', $pos)) !== false) {
            $openers = 0;
            $scan = $start;
            while (substr_compare($source, '[[a]]', $scan, 5, true) === 0) {
                $openers++;
                $scan += 5;
                $wsStart = $scan;
                while ($scan < $len && ($source[$scan] === "\n" || $source[$scan] === "\r")) {
                    $scan++;
                }
                if (substr_compare($source, '[[a]]', $scan, 5, true) !== 0) {
                    $afterOpeners = $scan;
                    break;
                }
            }
            if ($openers < 2 || !isset($afterOpeners)) {
                $pos = $start + 5;
                continue;
            }

            $closeScan = $afterOpeners;
            $closes = 0;
            while (substr_compare($source, '[[/a]]', $closeScan, 6, true) === 0) {
                $closes++;
                $closeScan += 6;
                $wsStart = $closeScan;
                while ($closeScan < $len && ($source[$closeScan] === "\n" || $source[$closeScan] === "\r")) {
                    $closeScan++;
                }
                if (substr_compare($source, '[[/a]]', $closeScan, 6, true) !== 0) {
                    $closeScan = $wsStart;
                    break;
                }
            }
            if ($closes === 0) {
                $pos = $start + 5;
                continue;
            }

            $out .= substr($source, $cursor, $start - $cursor);
            for ($i = 0; $i < $openers; $i++) {
                $out .= $this->wiki->addToken($this->rule, array('type' => 'start', 'attrs' => array('href' => '')));
                $out .= $this->wiki->addToken($this->rule, array('type' => 'end'));
            }
            $cursor = $closeScan;
            $pos = $closeScan;
            $changed = true;
        }

        if (!$changed) {
            return;
        }
        $out .= substr($source, $cursor);
        $this->wiki->source = $out;
    }

    /**
    *
    * Parses and normalizes attributes for [[a ...]] / [[a_ ...]] according to
    * live Wikidot's allowlist, u- id isolation, data-* lowercasing, href
    * verbatim vs slug classification, and target="_blank" star handling.
    *
    * @param string $attrStr Raw attribute string from opener head.
    * @return array Normalized attribute map in canonical emission order.
    *
    */
    function buildAnchorAttrs($attrStr)
    {
        $rawAttrs = (trim($attrStr) !== '') ? $this->getAttrs($attrStr) : array();
        $delim = $this->wiki->delim;

        $ordered = Text_Wiki_Internal_WikidotAttrNormalizer::parseStandardAttrs(
            $rawAttrs,
            array(
                'keep_empty_data' => true,
                'delim' => $delim,
                'normalize_id_controls' => true,
            )
        );

        $rawHref = null;
        $target = null;
        foreach ($rawAttrs as $key => $rawVal) {
            if (!is_string($key)) {
                continue;
            }
            if ($key === 'href') {
                $rawHref = $rawVal;
            } elseif ($key === 'target') {
                // REFCORR129 (#216): live drops falsy "0" on target attribute.
                if ($rawVal === '' || $rawVal === '0') {
                    $target = null;
                } elseif (strpos($rawVal, $delim) !== false) {
                    $target = '';
                } else {
                    $target = $this->normalizeAttrValue($rawVal);
                }
            }
        }

        // Normalize href and starred target="_blank"
        $finalHref = '';
        if ($rawHref !== null && $rawHref !== '') {
            $starred = false;
            $hrefRest = $rawHref;
            if ($hrefRest[0] === '*') {
                $starred = true;
                $hrefRest = substr($hrefRest, 1);
            }

            if ($this->isVerbatimHref($hrefRest)) {
                if ($starred && $target === null) {
                    $target = '_blank';
                }
                if (strpos($hrefRest, $delim) !== false) {
                    $finalHref = '';
                } else {
                    $normHref = $this->normalizeAttrValue($hrefRest);
                    $normHref = str_replace(' ', '%20', $normHref);
                    // REFCORR13: after normalizeAttrValue keeps ESC, live
                    // percent-encodes it in a verbatim href (#a\x1b b becomes
                    // #a%1Bb, C-R5F-R3-2). Encode every non-printable byte —
                    // C0 controls, DEL and non-ASCII — one %XX per byte; the
                    // printable ASCII bytes and the '#' lead pass through.
                    $normHref = preg_replace_callback('/[^\x20-\x7E]/', function ($m) {
                        $bytes = unpack('C*', $m[0]);
                        $enc = '';
                        foreach ($bytes as $b) {
                            $enc .= '%' . strtoupper(str_pad(dechex($b), 2, '0', STR_PAD_LEFT));
                        }
                        return $enc;
                    }, $normHref);
                    $finalHref = $normHref;
                }
            } else {
                $finalHref = $this->normalizeUnsafeHref($hrefRest);
            }
        }

        // Assemble in canonical emission order:
        // 1. id, class, style, role, type
        // 2. data-* (in authored order)
        // 3. href (always emitted)
        // 4. target
        $ordered['href'] = $finalHref;
        if ($target !== null) {
            $ordered['target'] = $target;
        }

        return $ordered;
    }

    /**
    *
    * REFCORR13: strips the live-discarded C0 class D — every byte below 0x20
    * except TAB 9, LF 10, CR 13 and ESC 27 — then collapses runs of ASCII
    * whitespace to a single space and trims both ends. DEL 0x7F is kept. The
    * former [\x00-\x08\x0B\x0C\x0E-\x1F\x7F] also removed ESC, but live
    * keeps ESC in an id (C-R5F-R3-1) and percent-encodes it in a verbatim
    * href (C-R5F-R3-2); D is the same class REFCORR12 narrowed in the notes
    * rules and R13 narrows in Div/Span/Image.
    *
    */
    function normalizeAttrValue($val)
    {
        return Text_Wiki_Internal_WikidotAttrNormalizer::normalizeValue($val);
    }

    /**
    *
    * Checks whether an anchor href (after optional leading '*') is in live
    * Wikidot's verbatim href class.
    *
    */
    function isVerbatimHref($href)
    {
        if ($href === '') {
            return false;
        }
        if ($href[0] === '#' || $href[0] === '/') {
            return true;
        }
        $prefixes = array(
            'http://',
            'https://',
            'ftp://',
            'mailto:',
            'gopher://',
            'news://',
            'mms://',
            'git://',
            'sftp://',
            'ssh://',
            'svn://',
            'telnet://',
            'cvs://',
        );
        foreach ($prefixes as $p) {
            if (strpos($href, $p) === 0) {
                return true;
            }
        }
        return false;
    }

    /**
    *
    * Normalizes a non-verbatim anchor href into a lowercased page-slug form.
    *
    */
    function normalizeUnsafeHref($href)
    {
        $norm = $this->normalizeAttrValue($href);
        $norm = preg_replace('/^(?:\xC2\xA0)+|(?:\xC2\xA0)+$/', '', $norm);
        $norm = str_replace(array('\\', "\xC2\xA0"), '', $norm);

        $out = '';
        $pendingSep = false;
        $pendingColon = false;
        $len = strlen($norm);

        for ($i = 0; $i < $len; $i++) {
            $ch = $norm[$i];
            if (ctype_alnum($ch)) {
                if ($pendingSep) {
                    $out .= $pendingColon ? ':' : '-';
                    $pendingSep = false;
                    $pendingColon = false;
                }
                $out .= strtolower($ch);
            } elseif ($ch === ':') {
                if ($out !== '') {
                    $pendingSep = true;
                    $pendingColon = true;
                }
            } else {
                if ($out !== '') {
                    $pendingSep = true;
                }
            }
        }

        return $out;
    }
}
?>

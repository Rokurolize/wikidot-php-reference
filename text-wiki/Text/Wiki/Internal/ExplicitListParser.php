<?php

require_once __DIR__ . '/TokenTraits.php';
require_once __DIR__ . '/TokenStream.php';
require_once __DIR__ . '/WikidotAttrNormalizer.php';

/**
 * Slim Stage-1 parser for explicit Wikidot [[ul]] / [[ol]] / [[li]] list blocks.
 *
 * Emits raw Stage-1 list/item tokens and delegates HTML list repair (loose-text
 * wrapping, nested-list inline wrappers, empty-list pruning, and implicit </li>
 * closure) to unconditional Stage 2 libtidy.so.58.
 */
class Text_Wiki_Internal_ExplicitListParser
{
    private $wiki; private $parseRule; private $rule;
    protected $explicitBlocks = array();
    public function __construct($wiki, $parseRule, $rule) { $this->wiki = $wiki; $this->parseRule = $parseRule; $this->rule = $rule; }
    public function parse()
    {
        $this->explicitBlocks = array();
        $source = $this->wiki->source;
        $pattern = '/\[\[(ul|ol|li)(_)?(?:\s+([^\s\]][^\]]*))?\]\]|\[\[\/(ul|ol|li)\]\](\])?/i';
        if (!preg_match_all($pattern, $source, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) { return; }
        $delim = $this->wiki->delim; $d = preg_quote($delim, '/'); $srcLen = strlen($source); $stack = array(); $out = ''; $pos = 0;

        foreach ($matches as $m) {
            $mStart = $m[0][1];
            if ($mStart < $pos) { continue; }
            $chunk = substr($source, $pos, $mStart - $pos);
            $pos = $mStart + strlen($m[0][0]);
            $isClose = (isset($m[4][0]) && $m[4][0] !== '');
            $residual = (isset($m[5][0]) && $m[5][0] === ']') ? ']' : '';
            if (!$isClose) {
                $rawTag = $m[1][0];
                $tag = strtolower($rawTag);
                $scored = (isset($m[2][0]) && $m[2][0] === '_');
                $attrStr = isset($m[3][0]) ? $m[3][0] : '';
                if ($tag === 'ul' || $tag === 'ol') {
                    $isUpper = ($rawTag !== $tag);
                    if (!$isUpper && stripos($source, '[[/ul]]', $pos) === false && stripos($source, '[[/ol]]', $pos) === false) {
                        $out .= $chunk . $m[0][0];
                        continue;
                    }
                    $depth = count($stack);
                    if ($depth > 0) {
                        $chunk = $this->processBeforeNestedList($chunk, !empty($stack[$depth - 1]['in_li']), $out);
                    }
                    // Stage-1 uppercase quirk: raw-case [[UL]]/[[OL]] enters <ul> unclosed.
                    $emitType = $isUpper ? 'ul' : $tag;
                    $out .= $chunk;
                    $stack[] = array(
                        'tag' => $tag, 'emit_type' => $emitType, 'is_upper' => $isUpper,
                        'raw' => $m[0][0], 'src' => $mStart,
                        'scored' => $scored, 'attrs' => $this->buildListAttrs($attrStr),
                        'start_tok' => null, 'start_out' => strlen($out),
                        'in_li' => false, 'has_li' => false,
                        'in_span' => ($this->openTokenDepth($out, 'Span') > 0),
                        'in_div' => ($this->openTokenDepth($out, 'Div') > 0),
                    );
                    while ($pos < $srcLen && $source[$pos] === "\n") { $pos++; }
                } else {
                    $depth = count($stack);
                    if ($depth <= 0) {
                        $out .= $chunk . $m[0][0];
                        continue;
                    }
                    if (substr($chunk, -1) === "\n") { $chunk = substr($chunk, 0, -1); }
                    $top = $stack[$depth - 1];
                    if ($top['in_li']) { $out .= $chunk . $m[0][0]; continue; } // s129 stream: inner [[li]] stays literal in the open item body
                    if ($top['is_upper'] && !$top['has_li'] && trim($chunk) === '' && $depth >= 2 && $stack[$depth - 2]['in_li']) { $out .= $this->addListTok('explicit_item_end', array('omit_close' => empty($stack[$depth - 2]['loose_wrapped']))); $sw = 'swallow_' . $top['tag']; $stack[$depth - 2][$sw] = (isset($stack[$depth - 2][$sw]) ? $stack[$depth - 2][$sw] + 1 : 1); array_pop($stack); $depth--; $stack[$depth - 1]['in_li'] = false; $top = $stack[$depth - 1]; $chunk = ''; } // REFCORR12: nested raw-case opener is an item boundary (flatten)
                    if (!$top['has_li'] && !$top['in_li'] && trim($chunk) !== '') { // s129: loose chunk wraps even when it holds tokens (e.g. Blockquote end)
                        $stack[$depth - 1]['loose_wrapped'] = true; $out .= $this->addListTok('explicit_none_item_start') . rtrim($chunk, "\n") . $this->addListTok('explicit_none_item_end');
                    } else { $out .= $chunk; }
                    $out .= $this->addListTok('explicit_item_start', array(
                        'attrs' => $this->buildListAttrs($attrStr), 'lead' => '',
                    ));
                    $stack[$depth - 1]['in_li'] = true;
                    $stack[$depth - 1]['has_li'] = true;
                    // REFCORR93 (#2399): strip leading blank lines inside [[li]] (keep REFCORR85 center-line guard).
                    if ($pos < $srcLen && preg_match('/^(?:[ \t]*\n)+/', substr($source, $pos), $lm)
                        && !($lm[0][0] === ' ' && substr($source, $pos + strlen($lm[0]), 2) === '= ')) {
                        $pos += strlen($lm[0]);
                    }
                }
            } else {
                $closeTag = strtolower($m[4][0]);
                if ($closeTag === 'ul' || $closeTag === 'ol') {
                    if (count($stack) > 0 && !empty($stack[count($stack) - 1]['swallow_' . $closeTag])) { $stack[count($stack) - 1]['swallow_' . $closeTag]--; $stack[count($stack) - 1]['flatten_tail'] = true; $out .= $chunk; continue; } // REFCORR12 flattened closer swallowed
                    list($foundIdx, $absorbed) = $this->findMatchingOpener($stack, $closeTag);
                    if ($absorbed) {
                        $stack[$foundIdx]['absorbed_close'] = true; $out .= $chunk; // s129 degrade: no-item uppercase opener+swallowed closer strip at EOF flush
                        if ($pos < $srcLen && $source[$pos] === "\n") {
                            $out .= $this->wiki->addToken('Newline', array());
                            while ($pos < $srcLen && $source[$pos] === "\n") { $pos++; }
                        } elseif ($pos >= $srcLen) {
                            $out .= $this->wiki->addToken('Newline', array());
                        }
                        continue;
                    }
                    if ($foundIdx === -1) {
                        $out .= $chunk . $m[0][0];
                        continue;
                    }
                    $override = false;
                    if ($foundIdx > 0 && !$stack[0]['is_upper'] && $closeTag === $stack[0]['tag']
                        && stripos(substr($source, $stack[0]['src'], $mStart - $stack[0]['src']), '[[/li]]') === false
                        && !(preg_match('/\[\[li(?:\s[^\]]*)?\]\]/i', substr($source, $stack[0]['src'], $stack[$foundIdx]['src'] - $stack[0]['src'])) === 1
                            && stripos(substr($source, $pos), '[[/li]]') !== false)) {
                        $override = true; $foundIdx = 0;
                        for ($i = count($stack) - 1; $i >= 1; $i--) {
                            $rp = $stack[$i]['start_out'];
                            $out = substr($out, 0, $rp) . $stack[$i]['raw'] . substr($out, $rp);
                        }
                    }
                    $opener = $stack[$foundIdx];
                    if ($opener['in_li']) {
                        $chunk = $this->formatLiChunk($chunk, $opener['in_span']);
                    }
                    $chunk = $this->trimBeforeListClose($chunk, $d);
                    $out .= $chunk;
                    array_splice($stack, $foundIdx);
                    $isRoot = (count($stack) === 0);
                    $endOpts = array('list_type' => $opener['emit_type'], 'trail' => '');
                    if ($isRoot && !$opener['has_li'] && !$opener['in_div']
                        && preg_match('/\n[ \t]*\n/', substr($out, $opener['start_out'])) === 1) {
                        $endOpts['no_li_root'] = true;
                        $endOpts['trail'] = "\n";
                    }
                    // ak-101: empty list with a stray block closer gets a none-item wrap.
                    $akNone = !$opener['has_li'] && ($override || Text_Wiki_Internal_TokenStream::anyToken($chunk, $this->wiki->tokens,
                        function ($tk) { return in_array($tk[0], Text_Wiki_Internal_TokenTraits::EXPLICIT_LIST_BLOCK_RULES, true)
                            && Text_Wiki_Internal_TokenTraits::isEndType(Text_Wiki_Internal_TokenTraits::tokenType($tk)); }, $delim));
                    $noneStart = $akNone ? $this->addListTok('explicit_none_item_start') : null;
                    $noneEnd = $akNone ? $this->addListTok('explicit_none_item_end') : null;
                    $startTok = $this->addListTok('explicit_list_start', array(
                        'list_type' => $opener['emit_type'], 'attrs' => $opener['attrs'],
                    ));
                    $out = substr($out, 0, $opener['start_out']) . $startTok . substr($out, $opener['start_out']);
                    if ($akNone) {
                        $np = $opener['start_out'] + strlen($startTok);
                        $out = substr($out, 0, $np) . $noneStart . substr($out, $np);
                    }
                    $endTok = $this->addListTok('explicit_list_end', $endOpts);
                    $out .= ($noneEnd !== null ? $noneEnd : '') . $endTok . $residual;

                    if ($isRoot) {
                        $this->explicitBlocks[$startTok] = array(
                            'end_tok' => $endTok,
                            'end_key' => Text_Wiki_Internal_TokenStream::singlePlaceholderId($endTok, $delim),
                            'scored' => $opener['scored'],
                        );
                    } elseif ($pos < $srcLen && $source[$pos] === "\n") {
                        $pos++;
                    }
                } else {
                    // [[/li]] — omit </li> (omit_close => true) for uniform Stage 2 libtidy repair.
                    $depth = count($stack);
                    if ($depth > 0 && !$stack[$depth - 1]['in_li'] && !empty($stack[$depth - 1]['flatten_tail'])) { $stack[$depth - 1]['flatten_tail'] = false; $out .= $chunk; continue; } // REFCORR12: outer [[/li]] after flattened closer is consumed
                    if ($depth <= 0 || !$stack[$depth - 1]['in_li']) {
                        $out .= $chunk . $m[0][0];
                        continue;
                    }
                    $chunk = $this->formatLiChunk($chunk, $stack[$depth - 1]['in_span']);
                    $out .= $chunk . $this->addListTok('explicit_item_end', array('omit_close' => empty($stack[$depth - 1]['loose_wrapped']))) . $residual; // crossed loose-wrap lists need a real </li> for tidy repair
                    $stack[$depth - 1]['in_li'] = false;
                    if ($pos < $srcLen && $source[$pos] === "\n") {
                        while ($pos < $srcLen && preg_match('/^\n[ \t]*(?=\n|$)/', substr($source, $pos), $nlm)) {
                            $pos += strlen($nlm[0]);
                        }
                        if ($pos < $srcLen && $source[$pos] === "\n") { $pos++; }
                    }
                }
            }
        }

        for ($i = count($stack) - 1; $i >= 0; $i--) {
            $st = ($stack[$i]['is_upper'] && $stack[$i]['has_li']) ? $this->addListTok('explicit_list_start', array(
                'list_type' => $stack[$i]['emit_type'], 'attrs' => $stack[$i]['attrs'])) : (($stack[$i]['is_upper'] && !empty($stack[$i]['absorbed_close'])) ? '' : $stack[$i]['raw']);
            $out = substr($out, 0, $stack[$i]['start_out']) . $st . substr($out, $stack[$i]['start_out']);
        }
        $eofUpper = false; foreach ($stack as $stDead) { if ($stDead['is_upper'] && $stDead['has_li']) { $eofUpper = true; break; } }
        if ($eofUpper && trim(substr($source, $pos)) === '' && !(preg_match('/' . $d . '(\d+)' . $d . '$/', $out, $em4) && $this->isTok($em4[1], 'Newline', ''))) { $out .= $this->wiki->addToken('Newline', array()); } // s129 unclosed uppercase EOF trailing break
        $out = $this->stripNativeListStartNewline($out . substr($source, $pos), $d);
        $this->wiki->source = $this->finalizeExplicitListBoundaries($out);
    }
    protected function findMatchingOpener(array $stack, $closeTag)
    {
        $firstUpper = -1; for ($i = count($stack) - 1; $i >= 0; $i--) {
            if ($stack[$i]['is_upper']) {
                if ($stack[$i]['tag'] === $closeTag) { return array($i, true); }
                $firstUpper = $i; continue;
            }
            return array($i, false);
        }
        return array($firstUpper, $firstUpper >= 0); // s129 synthetic: cross-type closer with only uppercase openers degrades the bottom-most one
    }
    protected function trimBeforeListClose($chunk, $d)
    {
        if (preg_match('/(' . $d . '(\d+)' . $d . ')\n+$/', $chunk, $ntm)
            && ($this->isTok($ntm[2], $this->rule, 'bullet_list_end') || $this->isTok($ntm[2], $this->rule, 'number_list_end'))) {
            return rtrim($chunk, "\n");
        }
        // ak-098: token-only chunk (e.g. Blockquote end before [[/ol]]) is contiguous in s129; a retained "\n" becomes a stray <br />.
        if (preg_match('/^(?:' . $d . '\d+' . $d . '|\s)*$/', $chunk) === 1) { return rtrim($chunk, "\n"); }
        return (substr($chunk, -1) === "\n") ? substr($chunk, 0, -1) : $chunk;
    }
    protected function stripNativeListStartNewline($out, $d)
    {
        // Native `* [[ul]]\n` cleanup (REFCORR110 ak-004): drop stray \n after native list end.
        return preg_replace_callback(
            '/(' . $d . '(\d+)' . $d . ')(' . $d . '(\d+)' . $d . ')(' . $d . '(\d+)' . $d . ')\n/',
            function ($nm) {
                $ok = $this->isTok($nm[2], $this->rule, 'explicit_list_start')
                    && ($this->isTok($nm[4], $this->rule, 'bullet_item_end') || $this->isTok($nm[4], $this->rule, 'number_item_end'))
                    && ($this->isTok($nm[6], $this->rule, 'bullet_list_end') || $this->isTok($nm[6], $this->rule, 'number_list_end'));
                return $ok ? ($nm[1] . $nm[3] . $nm[5]) : $nm[0];
            },
            $out
        );
    }
    protected function processBeforeNestedList($chunk, $inLi, $outSoFar)
    {
        if (!$inLi) { return (substr($chunk, -1) === "\n") ? substr($chunk, 0, -1) : $chunk; }
        $inSpan = ($this->openTokenDepth($outSoFar, 'Span') > 0);
        if (preg_match('/^(.*?)(\n[ \t]*\n+)$/s', $chunk, $bm)) {
            return $this->formatLiChunk($bm[1], $inSpan) . $this->addListTok('explicit_raw_nl');
        }
        return $this->formatLiChunk($chunk, $inSpan);
    }
    protected function formatLiChunk($chunk, $insideSpan)
    {
        $chunk = preg_replace('/(?:\n[ \t]*){2,}$/', '', $chunk);
        if (preg_match('/\|\|[ \t]*\n$/', $chunk) === 1) { $chunk = substr($chunk, 0, -1); }
        if (preg_match('/\n[ \t]*\n/', $chunk) !== 1) { return $chunk; }
        $segments = $this->splitExplicitItemSegments($chunk);
        if (count($segments) <= 1) { return $chunk; }
        $rebuilt = array_shift($segments);
        foreach ($segments as $seg) {
            if (trim($seg) === '') { continue; }
            if ($this->explicitSegmentStartsWithBlock($seg)) {
                $d = preg_quote($this->wiki->delim, '/');
                $inline = preg_match('/^\s*' . $d . '(\d+)' . $d . '/', $seg, $sm)
                    && isset($this->wiki->tokens[(int)$sm[1]])
                    && in_array($this->wiki->tokens[(int)$sm[1]][0], array('Math', 'Tabview'), true);
                $rebuilt .= $inline ? "\n\n" . $seg
                    : $this->addListTok('explicit_raw_nl') . $seg;
                continue;
            }
            if ($insideSpan) {
                $rebuilt .= $this->addListTok('explicit_br_no_nl') . $this->addListTok('explicit_raw_nl') . $this->addListTok('explicit_br_no_nl');
            }
            $rebuilt .= $this->addListTok('explicit_raw_nl')
                . $this->wiki->addToken('Paragraph', array('type' => 'start')) . $seg
                . $this->wiki->addToken('Paragraph', array('type' => 'end'));
        }
        return $rebuilt;
    }
    protected function splitExplicitItemSegments($body)
    {
        $delim = $this->wiki->delim; $len = strlen($body);
        $segments = array(); $segStart = 0; $depth = 0;
        for ($pos = 0; $pos < $len; ) {
            if ($body[$pos] === $delim && ($closePos = strpos($body, $delim, $pos + 1)) !== false) {
                $idStr = substr($body, $pos + 1, $closePos - $pos - 1);
                if (ctype_digit($idStr) && isset($this->wiki->tokens[(int)$idStr])
                    && in_array($this->wiki->tokens[(int)$idStr][0], Text_Wiki_Internal_TokenTraits::EXPLICIT_LIST_BLOCK_RULES, true)) {
                    $ty = Text_Wiki_Internal_TokenTraits::tokenType($this->wiki->tokens[(int)$idStr]);
                    $depth = ($ty === 'start' || $ty === 'tabStart') ? $depth + 1
                        : ((($ty === 'end' || $ty === 'tabEnd') && $depth > 0) ? $depth - 1 : $depth);
                }
                $pos = $closePos + 1;
            } elseif ($depth === 0 && $body[$pos] === "\n" && preg_match('/\G\n[ \t]*\n+/', $body, $bm, 0, $pos)) {
                $segments[] = substr($body, $segStart, $pos - $segStart);
                $pos += strlen($bm[0]);
                $segStart = $pos;
            } else {
                $pos++;
            }
        }
        $segments[] = substr($body, $segStart);
        return $segments;
    }
    protected function explicitSegmentStartsWithBlock($segment)
    {
        $d = preg_quote($this->wiki->delim, '/');
        if (!preg_match('/^' . $d . '(\d+)' . $d . '/', ltrim($segment, " \t\n"), $m) || !isset($this->wiki->tokens[(int)$m[1]])) {
            return false;
        }
        $tok = $this->wiki->tokens[(int)$m[1]];
        if (in_array($tok[0], Text_Wiki_Internal_TokenTraits::EXPLICIT_LIST_STANDALONE_BLOCK_RULES, true)) { return true; }
        $ty = Text_Wiki_Internal_TokenTraits::tokenType($tok);
        if (in_array($tok[0], Text_Wiki_Internal_TokenTraits::EXPLICIT_LIST_BLOCK_RULES, true)) {
            return ($ty === 'start' || $ty === 'tabStart' || $ty === '');
        }
        return ($tok[0] === $this->rule && in_array($ty, Text_Wiki_Internal_TokenTraits::LIST_START_TYPES, true));
    }
    protected function finalizeExplicitListBoundaries($source)
    {
        $delim = $this->wiki->delim;
        $d = preg_quote($delim, '/');
        foreach ($this->explicitBlocks as $sTok => $info) {
            $eTok = $info['end_tok'];
            $endKey = $info['end_key'];
            $scored = $info['scored'];
            $sPos = strpos($source, $sTok);
            if ($sPos === false || ($ePos = strpos($source, $eTok, $sPos + strlen($sTok))) === false) { continue; }
            $afterEnd = $ePos + strlen($eTok);
            $beforeSpan = substr($source, 0, $sPos);
            // Preceding prose line before root explicit list -> \n\n paragraph signal
            if ($sPos >= 2 && $source[$sPos - 1] === "\n" && $source[$sPos - 2] !== "\n") {
                $ls = strrpos(substr($source, 0, $sPos - 1), "\n");
                $prevLine = substr($source, ($ls === false) ? 0 : $ls + 1, ($sPos - 1) - (($ls === false) ? 0 : $ls + 1));
                $insideCell = (preg_match_all('/\[\[(?:h)?cell(?:\s[^\]]*)?\]\]/i', $beforeSpan, $_m1)
                    > preg_match_all('/\[\[\/(?:h)?cell\]\]/i', $beforeSpan, $_m2));
                if ($prevLine !== '' && $prevLine !== '--' && strpos($prevLine, '||') === false
                    && substr($prevLine, -1) !== $delim && !$insideCell
                    && !$this->isOnlyBlockquoteEnds(substr($source, $afterEnd), $delim, $d)) {
                    $hasQuote = Text_Wiki_Internal_TokenStream::anyToken(
                        substr($source, $sPos, $ePos - $sPos), $this->wiki->tokens,
                        function ($tk) { return $tk[0] === 'Blockquote' && Text_Wiki_Internal_TokenTraits::tokenType($tk) === 'start'; },
                        $delim
                    );
                    $brTok = $this->addListTok('explicit_br_no_nl', $hasQuote
                        ? array('inline_list_lead' => true, 'quote_list_lead' => true)
                        : array('inline_list_lead' => true));
                    $sep = ($this->openTokenDepth($beforeSpan, 'Anchor') > 0) ? '' : "\n\n";
                    $source = substr($source, 0, $sPos - 1) . $brTok . $sep . substr($source, $sPos);
                    $delta = strlen($brTok) + strlen($sep) - 1;
                    $sPos += $delta; $ePos += $delta; $afterEnd += $delta;
                }
            }

            $rest = substr($source, $afterEnd);
            if (preg_match('/^(\s*\[\[\/(?:h)?cell\]\]\s*\[\[\/row\]\]\s*\[\[\/table\]\])\n(?=[^\n])/i', $rest, $tm)) {
                $pLen = strlen($tm[1]);
                $source = substr($source, 0, $afterEnd + $pLen) . "\n\n" . substr($rest, $pLen + 1);
                continue;
            }
            // REFCORR110 (ak-002): `> [[a href="#x"]]\n> [[ul]]...[[/ul]]\n> [[/a]]`
            if ($sPos >= 2 && $source[$sPos - 1] === "\n"
                && preg_match('/(' . $d . '(\d+)' . $d . ')\n*(' . $d . '(\d+)' . $d . ')$/', substr($source, 0, $sPos - 1), $abm)
                && preg_match('/^\n(' . $d . '(\d+)' . $d . ')\n*(' . $d . '(\d+)' . $d . ')/', $rest, $aam)
                && $this->isTok($abm[2], 'Blockquote', 'start') && $this->isTok($abm[4], 'Anchor', 'start')
                && $this->isTok($aam[2], 'Anchor', 'end') && $this->isTok($aam[4], 'Blockquote', 'end')) {
                $this->wiki->tokens[$endKey][1]['trail'] = "\n";
                // REFCORR119: the anchor-start placeholder does not
                // necessarily end at $sPos - 1 (PCRE `$` also matches
                // just before one trailing newline), so locate it
                // instead of subtracting its length.
                $head = substr($source, 0, $sPos - 1);
                $anchorAt = strrpos($head, $abm[3]);
                if ($anchorAt === false) { $anchorAt = ($sPos - 1) - strlen($abm[3]); }
                $source = substr($source, 0, $anchorAt)
                    . $this->wiki->addToken('Paragraph', array('type' => 'start'))
                    . $abm[3] . "\n" . substr($source, $sPos, $afterEnd - $sPos) . $aam[1]
                    . $this->wiki->addToken('Paragraph', array('type' => 'end'))
                    . substr($source, $afterEnd + 1 + strlen($aam[1]));
                continue;
            }
            // Adjacent explicit lists: 1 \n eaten, 2+ \n emit <br /> (REFCORR110 ak-003)
            if (preg_match('/^(\n+)(' . $d . '\d+' . $d . ')/', $rest, $rm) && isset($this->explicitBlocks[$rm[2]])) {
                if (strlen($rm[1]) === 1) {
                    $source = substr($source, 0, $afterEnd) . substr($rest, 1);
                } else {
                    $this->wiki->tokens[$endKey][1]['trail'] = "\n";
                    $source = substr($source, 0, $afterEnd) . $this->addListTok('explicit_br_no_nl')
                        . $this->addListTok('explicit_raw_nl') . substr($rest, strlen($rm[1]));
                }
                continue;
            }
            // EOF trailing <br /> (skip scored, empty, or inline-preceded including `* [[ul]]`)
            if (preg_match('/^\n*$/', $rest)) {
                $inlinePrev = ($sPos > 0 && $source[$sPos - 1] !== "\n" && $source[$sPos - 1] !== $delim);
                if (!$inlinePrev && $sPos > 0 && $source[$sPos - 1] === $delim
                    && preg_match('/' . $d . '(\d+)' . $d . '$/', substr($source, 0, $sPos), $pmPrev)
                    && ($this->isTok($pmPrev[1], $this->rule, 'bullet_item_start') || $this->isTok($pmPrev[1], $this->rule, 'number_item_start'))) {
                    $inlinePrev = true;
                }
                if (!$scored && !$inlinePrev && trim(substr($source, $sPos + strlen($sTok), $ePos - ($sPos + strlen($sTok)))) !== '') {
                    $source = substr($source, 0, $afterEnd) . $this->wiki->addToken('Newline', array()) . $rest;
                }
                continue;
            }
            // Before Blockquote end(s) at EOF (REFCORR85/95) or Heading/Horiz (REFCORR93)
            if (!$scored && ($this->isOnlyBlockquoteEnds($rest, $delim, $d)
                || (preg_match('/^\n{1,2}(' . $d . '(\d+)' . $d . ')/', $rest, $hm)
                    && isset($this->wiki->tokens[(int)$hm[2]]) && in_array($this->wiki->tokens[(int)$hm[2]][0], array('Heading', 'Horiz'), true)))) {
                $source = substr($source, 0, $afterEnd) . $this->wiki->addToken('Newline', array()) . $rest;
                continue;
            }
            // Single newline + prose
            if (substr($rest, 0, 1) === "\n" && substr($rest, 0, 2) !== "\n\n"
                && isset($rest[1]) && $rest[1] !== $delim
                && !preg_match('/^\[\[\/(?:h?cell|row|table|div|collapsible|tab|tabview)\]/i', substr($rest, 1))) {
                $this->wiki->tokens[$endKey][1]['trail'] = "\n";
                $tail = substr($rest, 1);
                if (preg_match('/^[^\n]+\n(?=\n)/', $tail, $pm)) {
                    $ins = strlen($pm[0]) - 1;
                    $tail = substr($tail, 0, $ins) . $this->addListTok('explicit_raw_nl') . substr($tail, $ins);
                }
                $source = substr($source, 0, $afterEnd) . $tail;
                continue;
            }
            // Blank line + prose (REFCORR3 C-SUSPECT-G15-1)
            if (preg_match('/^\n{2,}/', $rest, $nm)) {
                $nlLen = strlen($nm[0]);
                if (isset($rest[$nlLen]) && $rest[$nlLen] !== $delim && substr($rest, $nlLen, 3) !== '[[/' && substr($rest, $nlLen, 2) !== '= ') {
                    $this->wiki->tokens[$endKey][1]['trail'] = "\n";
                    $source = substr($source, 0, $afterEnd) . $this->addListTok('explicit_br_no_nl')
                        . $this->addListTok('explicit_raw_nl') . substr($rest, $nlLen);
                }
            }
        }
        return $source;
    }
    protected function addListTok($type, array $extra = array())
    {
        $extra['type'] = $type; return $this->wiki->addToken($this->rule, $extra);
    }
    protected function isTok($id, $rule, $type)
    {
        $tk = isset($this->wiki->tokens[(int)$id]) ? $this->wiki->tokens[(int)$id] : null;
        return ($tk !== null && $tk[0] === $rule && Text_Wiki_Internal_TokenTraits::tokenType($tk) === $type);
    }
    protected function isOnlyBlockquoteEnds($rest, $delim, $d)
    {
        if (!preg_match('/^\n*((?:' . $d . '\d+' . $d . '\s*)+)\n*$/', $rest, $bqm)) { return false; }
        $ids = Text_Wiki_Internal_TokenStream::findAllIds($bqm[1], $delim);
        if (empty($ids)) { return false; }
        foreach ($ids as $id) {
            if (!$this->isTok($id, 'Blockquote', 'end')) { return false; }
        }
        return true;
    }
    protected function openTokenDepth($prefix, $ruleName)
    {
        if ($prefix === '' || strpos($prefix, $this->wiki->delim) === false) { return 0; }
        $depth = 0;
        foreach (Text_Wiki_Internal_TokenStream::findAllIds($prefix, $this->wiki->delim) as $tid) {
            $tok = isset($this->wiki->tokens[$tid]) ? $this->wiki->tokens[$tid] : null;
            if ($tok !== null && $tok[0] === $ruleName) {
                $ty = Text_Wiki_Internal_TokenTraits::tokenType($tok);
                $depth = ($ty === 'start') ? $depth + 1 : (($ty === 'end' && $depth > 0) ? $depth - 1 : $depth);
            }
        }
        return $depth;
    }
    protected function buildListAttrs($attrStr)
    {
        if (trim($attrStr) === '') { return array(); }
        return Text_Wiki_Internal_WikidotAttrNormalizer::parseStandardAttrs($this->parseRule->getAttrs($attrStr), array(
            'keep_empty_data' => true, 'delim' => $this->wiki->delim, 'normalize_id_controls' => true,
            'strip_esc_and_del' => true, 'check_u_prefix_after_normalize' => true,
        ));
    }
}

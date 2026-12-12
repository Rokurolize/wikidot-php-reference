<?php
require_once __DIR__ . '/../../Internal/WikidotEntityCodec.php';

/**
 * Parses @@...@@ raw spans (R2 Form/Raw/Rawold corrected).
 *
 * Original Wikidot used a single lazy regex, which could not express the live
 * Wikidot/ftml run shapes and cross-line closer. The corrected rule is a
 * left-to-right scanner over the source mirroring ftml's
 * parsing/rule/impls/raw.rs special cases, verified against live probes
 * (muse-probe-r2formraw-*, muse-probe-r2formraw2-*) and ftml's raw corpus pins:
 *
 *   @@body@@        -> Raw token with body (markup inside stays literal)
 *   @@@@            -> vanishes (empty raw)
 *   @@@@@           -> literal "@"
 *   @@@@@@          -> literal "@@"
 *   @@@x@@@         -> Raw token with body "@x", plus a literal "@"
 *   @@@@x@@@@       -> plain literal "x" (the two empty raws cancel)
 *   @@@@@x@@@@@     -> literal "@x@"
 *   @@\n@@          -> a single space (cross-line empty raw)
 *   @@x\n@@         -> Raw token with body "x" (cross-line close)
 *   @@x\ny@@        -> no match (a non-empty multi-line body aborts)
 *   unterminated @@ -> literal text
 */
class Text_Wiki_Parse_Raw extends Text_Wiki_Parse {

    public $regex = "/(?<!@)@@(.*[^@]?)@@/U"; // retained for inventory tools

    function parse()
    {
        $this->wiki->vars['rawCancelOwners'] = array();
        $startTokCount = count($this->wiki->tokens);
        $src = $this->wiki->source;
        if (strpos($src, '@') === false) {
            return;
        }
        $n = strlen($src);
        $out = '';
        $i = 0;
        $atRawBoundary = false;
        while ($i < $n) {
            if ($src[$i] !== '@') {
                $nextAt = strpos($src, '@', $i);
                if ($nextAt === false) {
                    $out .= substr($src, $i);
                    break;
                }
                $out .= substr($src, $i, $nextAt - $i);
                $i = $nextAt;
                $atRawBoundary = false;
            }
            // REFCORR15: single left-to-right pass over @<...>@ and @@...@@ so
            // earlier @< wins over interior @@@@ (formraw basic AT4: @<@@@@>@)
            // and earlier @@ wins over interior @<...>@ (@@foo @< >@ bar@@).
            // REFCORR37: the closing @ of a completed raw is still a token
            // boundary on live, so an angle opener glued to it starts a new
            // angle raw instead of being suppressed as an interior opener.
            if ($src[$i] === '@' && $i + 1 < $n && $src[$i + 1] === '<'
                && ($atRawBoundary || !($i > 0 && $src[$i - 1] === '@'))) {
                $close = strpos($src, '>@', $i + 2);
                $nl = strpos($src, "\n", $i + 2);
                if ($close !== false && ($nl === false || $close < $nl)) {
                    $body = substr($src, $i + 2, $close - ($i + 2));
                    // REFCORR-NEXT (m2 FIX 1): live Wikidot decodes
                    // semicolon-terminated HTML entities in the angle-raw
                    // body before the raw-escape/serialize step. ftml mirrors
                    // this in decode_semicolon_entities(); the @@...@@ form
                    // deliberately does not decode. Single left-to-right
                    // pass, unknown/unterminated entities preserved.
                    $body = Text_Wiki_Internal_WikidotEntityCodec::decodeRawEntities($body);
                    $out .= $this->wiki->addToken(
                        $this->rule,
                        array('text' => $body, 'angle' => true),
                        false,
                        substr($src, $i, $close + 2 - $i)
                    );
                    $i = $close + 2;
                    $atRawBoundary = true;
                    continue;
                }
            }
            if ($src[$i] !== '@' || $i + 1 >= $n || $src[$i + 1] !== '@'
                || (!$atRawBoundary && $i > 0 && $src[$i - 1] === '@')) {
                $out .= $src[$i];
                $i++;
                $atRawBoundary = false;
                continue;
            }
            $atRawBoundary = false;
            $j = $i;
            while ($j < $n && $src[$j] === '@') $j++;
            $run = $j - $i;
            // REFCORR81 / REFCORR140 (#250): when a completable angle raw is
            // glued to the end of an @ run, live resolves @<...>@ before
            // @@...@@ for all run lengths (including $run === 2 and $run === 3
            // even when a later @@ exists on the same line, e.g. @@<span>x</span>@@).
            // For $run >= 5, the leading 4 bytes form an empty Raw token and
            // $run - 5 stay literal. For $run === 3 or $run === 4, the $run - 1
            // preceding @ bytes (@@ or @@@) form a double-at opener; if a
            // closing @@ follows the angle raw on the same line (e.g. @@@<a>@@@),
            // the enclosing double-at span containing the angle raw is discarded
            // just like REFCORR85/90/97/98. Otherwise the preceding $run - 1
            // bytes remain literal @ residue before the angle Raw span.
            if ($this->completeAngleRawAt($src, $n, $j - 1)) {
                if ($run >= 5) {
                    $out .= $this->wiki->addToken($this->rule, array('text' => ''), false, str_repeat('@', 4));
                    $out .= str_repeat('@', $run - 5);
                    $i = $j - 1;
                    $atRawBoundary = true;
                    continue;
                }
                if ($run === 3 || $run === 4) {
                    $angleClose = strpos($src, '>@', $j + 1);
                    $afterAngle = $angleClose + 2;
                    $afterClose = $this->findDoubleAtClose($src, $n, $afterAngle);
                    $nl = strpos($src, "\n", $afterAngle);
                    if ($afterClose !== false && ($nl === false || $afterClose < $nl)) {
                        // REFCORR164 (#336): like REFCORR160 (#319), live's
                        // `@@...@@` closer consumes only 2 `@` bytes
                        // (`$afterClose + 2`), not the whole trailing `@`-run.
                        // Surplus `@` bytes stay literal (failing `(?<!@)`),
                        // except a final `@` opening a complete same-line
                        // `@<...>@`.
                        $k = $afterClose;
                        while ($k < $n && $src[$k] === '@') {
                            $k++;
                        }
                        $end = $afterClose + 2;
                        $afterLine = ($i >= 2 && $src[$i - 1] === "\n" && $src[$i - 2] !== "\n");
                        $beforeLine = ($end + 1 < $n && $src[$end] === "\n" && $src[$end + 1] !== "\n");
                        $inPipeCell = ($i >= 2 && $src[$i - 1] === '|' && $src[$i - 2] === '|')
                            || ($end + 1 < $n && $src[$end] === '|' && $src[$end + 1] === '|');
                        if ($afterLine || $beforeLine || $inPipeCell) {
                            $out .= $this->wiki->addToken($this->rule, array('text' => ''), false, substr($src, $i, $end - $i));
                        }
                        if ($k - $afterClose > 2 && $this->completeAngleRawAt($src, $n, $k - 1)) {
                            $out .= str_repeat('@', $k - 1 - $end);
                            $i = $k - 1;
                            $atRawBoundary = true;
                        } else {
                            $i = $end;
                        }
                        continue;
                    }
                }
                $out .= str_repeat('@', $run - 1);
                $i = $j - 1;
                $atRawBoundary = true;
                continue;
            }
            if ($run > 2) {
                // A run of four or more @ with no closer on its own line is
                // itself the whole construct (ftml's meta-raw special cases).
                // C-SUSPECT-RAWHEAD-1/4: a bare run of exactly three is NOT
                // consumed here — live keeps all three @ (bare-at3) and a
                // three-run still forms a cross-line raw when a closer exists
                // (xline-open3, xline-open3b). Only run>=4 keeps the
                // line-confined early exit. The kept count is $run for a bare
                // three-run and $run-4 otherwise (bare-at5/6/7).
                $close = $this->findDoubleAtClose($src, $n, $j);
                $nl = strpos($src, "\n", $j);
                $lineEnd = $nl === false ? $n : $nl;
                // REFCORR5 Batch 6, threshold corrected by REFCORR14: a 4+
                // run is its own empty-Raw construct even when a later @@
                // sits on the same line, provided that later run is itself
                // 2+ (the p22 forge shape @@@@@@123@@@@@@ and the W-EQ shape
                // @@@@a@@@b@@). A lone short closer with no later run stays
                // the scanner's literal trailing-@ shaping (trail-4).
                $closeRun = 0;
                if ($close !== false) {
                    $cr = $close;
                    while ($cr < $n && $src[$cr] === '@') { $closeRun++; $cr++; }
                }
                // REFCORR10, threshold corrected by REFCORR14: a closer run
                // of two or three bytes is only a final closer when no later
                // 2+ run follows on the same line. With a later run, the ftml
                // finish_double_at_raw re-association claims that later run
                // as the real closer and leaves the intervening text in a Raw
                // span (C-R5C-S1-2), so this opener must take the empty-Raw
                // early exit and be re-scanned rather than emitting the
                // short-run surplus here. Live W-EQ (`@@@@a@@@b@@`,
                // `<p>a<span style="white-space: pre-wrap;">@b</span></p>`)
                // shows the later run need only be two bytes; the old
                // `$q - $p >= 4` and the mirror's `4 <= n` were both too
                // strict and are lowered to two symmetrically.
                $laterQuad = false;
                if ($close !== false && $closeRun <= 3) {
                    $scan = $close + $closeRun;
                    while (($p = $this->findDoubleAtClose($src, $n, $scan)) !== false && $p < $lineEnd) {
                        $q = $p;
                        while ($q < $n && $src[$q] === '@') $q++;
                        if ($q - $p >= 2) { $laterQuad = true; break; }
                        $scan = $q;
                    }
                }
                if ($close === false || ($run >= 4 && ($close >= $lineEnd || $closeRun >= 4 || $laterQuad))) {
                    // REFCORR5 Batch 6 (C-RAW-COMPOSITE-1): a run of four or
                    // more @ is one empty Raw token (elided at render)
                    // followed by run-4 literal @ bytes, exactly once per
                    // run. A bare three-run stays literal with no token.
                    if ($run === 3) {
                        $out .= '@@@';
                    } else {
                        // REFCORR6: this empty Raw claims four @ bytes;
                        // the run's surplus is returned outside the token.
                        $out .= $this->wiki->addToken($this->rule, array('text' => ''), false, str_repeat('@', 4));
                        $out .= str_repeat('@', $run - 4);
                    }
                    $i = $j;
                    continue;
                }
            }
            // Find the closer: next @@ after the opener run. It may be on the
            // following line only if the body is empty (cross-line close).
            $close = $this->findDoubleAtClose($src, $n, $j);
            $k = $close === false ? $n : $close;
            while ($k < $n && $src[$k] === '@') $k++;
            $closeRun = $k - $close;
            $body = $close === false ? '' : substr($src, $j, $close - $j);
            if ($close === false) {
                $out .= substr($src, $i, $run);
                $i = $j;
                continue;
            }
            // Cross-line forms: @@\n@@ -> " ", @@x\n@@ -> Raw(x).
            // C-SUSPECT-RAWHEAD-2: a closer run of two or more on the next
            // line is a close; bytes beyond the first two are literal @
            // (xline-close3 -> one, xline-close4 -> two).
            // C-SUSPECT-RAWHEAD-3: the body must contain exactly one newline,
            // its trailing one; rtrim of several newlines is not live
            // (xline-two-nl and xline-empty2 abort instead of matching).
            // C-SUSPECT-RAWHEAD-4: a three-run opener's extra @ belongs to the
            // body (xline-open3/3b -> Raw("@x")); run>=4 never reaches here.
            if (substr($body, -1) === "\n" && substr_count($body, "\n") === 1
                && $closeRun >= 2) {
                $trimmed = substr($body, 0, -1);
                $hasTrailingAngle = ($closeRun > 2 && $this->completeAngleRawAt($src, $n, $k - 1));
                $afterClose = $hasTrailingAngle ? ($k - 1) : $k;
                // REFCORR253 (#683): emit a Delimiter(' ') token instead of the
                // raw "\xFE\xFE" space sentinel when the cross-line raw sits
                // immediately adjacent to an inline formatting delimiter, so
                // Newline does not materialize a literal space before inline
                // rules run while Stage 2 Tidy still hoists/drops the rendered
                // space identically to live Wikidot.
                $inlineDelims = array('**', '//', '__', '--', '^^', ',,');
                $adjInline = ($i >= 2 && in_array(substr($src, $i - 2, 2), $inlineDelims, true))
                    || ($afterClose + 2 <= $n && in_array(substr($src, $afterClose, 2), $inlineDelims, true));
                $spaceToken = $adjInline
                    ? $this->wiki->addToken('Delimiter', array('text' => ' '))
                    : "\xFE\xFE";
                // REFCORR167 (#347): only a 2-@ opener with empty trimmed body
                // (`@@\n@@`) is a pure cross-line space; a 3-@ opener (`@@@\n@@`)
                // carries its extra `@` as the raw body (`@`) before the space.
                if ($trimmed === '' && $run === 2) {
                    $out .= $spaceToken;
                } elseif (($run === 2 || $run === 3) && preg_match('/@<[^\n]*?>@/', $trimmed)) {
                    // REFCORR152 (#288): cross-line @@...\n@@ whose body
                    // contains a complete @<...>@ discards the raw payload just
                    // like same-line REFCORR85/90 while still consuming to the
                    // next-line closer and emitting the cross-line space.
                    $out .= $this->wiki->addToken($this->rule, array('text' => ''), false, substr($src, $i, $afterClose - $i));
                    $out .= $spaceToken;
                } else {
                    // $lead is assigned below the cross-line branch in the
                    // original scanner; recompute the opener's extra @ here.
                    $text = (($run - 2) === 1 ? '@' : '') . $trimmed;
                    // REFCORR6: exact consumed source span of the scanner.
                    $out .= $this->wiki->addToken($this->rule, array('text' => $text), false, substr($src, $i, $afterClose - $i));
                    $out .= $spaceToken;
                }
                // REFCORR253 (#682): match same-line REFCORR160 (#319) so a
                // trailing `@` of a 3+-`@` cross-line closer that opens a
                // complete same-line `@<...>@` is left for the angle-raw pass.
                if ($hasTrailingAngle) {
                    $out .= str_repeat('@', $closeRun - 3);
                    $i = $k - 1;
                    $atRawBoundary = true;
                } else {
                    if ($closeRun > 2) {
                        $out .= str_repeat('@', $closeRun - 2);
                    }
                    $i = $k;
                }
                continue;
            }
            // A newline anywhere else in the body aborts the construct.
            if (strpos($body, "\n") !== false) {
                $out .= substr($src, $i, $run);
                $i = $j;
                continue;
            }
            // REFCORR85 / REFCORR90 (#2274): a @@...@@ or @@@...@@ body
            // containing a complete @<...>@ discards the whole double-at raw
            // on live (for $run === 3 the third @ is part of the raw body).
            // REFCORR97 (#2618) / REFCORR98: emit an empty Raw token when the
            // discarded span follows a non-empty line so both lines-between
            // (`<br /><br />`) and paragraph-end before a blank line/heading
            // (trailing `<br />`) preserve the line break, while standalone
            // spans emit no Raw token (preserving refcorr81/85/90 pins).
            if (($run === 2 || $run === 3) && preg_match('/@<[^\n]*?>@/', $body)) {
                // REFCORR152 (#287): also emit an empty Raw token when the
                // discarded span sits inside a native `||` table cell so
                // Table::process() keeps the empty `<td></td>` instead of
                // collapsing `||||` into a colspan marker, while standalone
                // spans still emit 0 Raw tokens (preserving refcorr81).
                // REFCORR160 (#319): live's `@@...@@` closer consumes only 2
                // `@` bytes (`$close + 2`), not the whole `$closeRun`. Surplus
                // `@` bytes stay literal (failing `(?<!@)`), except a final `@`
                // that opens a complete same-line `@<...>@` (angle raw runs first).
                $end = $close + 2;
                $afterLine = ($i >= 2 && $src[$i - 1] === "\n" && $src[$i - 2] !== "\n");
                $beforeLine = ($end + 1 < $n && $src[$end] === "\n" && $src[$end + 1] !== "\n");
                $inPipeCell = ($i >= 2 && $src[$i - 1] === '|' && $src[$i - 2] === '|')
                    || ($end + 1 < $n && $src[$end] === '|' && $src[$end + 1] === '|');
                if ($afterLine || $beforeLine || $inPipeCell) {
                    $out .= $this->wiki->addToken($this->rule, array('text' => ''), false, substr($src, $i, $end - $i));
                }
                if ($closeRun > 2 && $this->completeAngleRawAt($src, $n, $k - 1)) {
                    $out .= str_repeat('@', $k - 1 - $end);
                    $i = $k - 1;
                    $atRawBoundary = true;
                } else {
                    $i = $end;
                }
                continue;
            }
            $lead = $run - 2;
            $trail = $closeRun - 2;
            if ($body === '') {
                $total = $run + $closeRun;
                if ($total <= 4) {
                    // @@@@ -> nothing
                } elseif ($total === 5) {
                    $out .= '@';
                } else {
                    $out .= str_repeat('@', $total - 4);
                }
                $i = $k;
                continue;
            }
            if ($lead >= 2) {
                // An empty raw immediately before the body cancels it: the
                // body becomes plain text, with extra @ emitted literally.
                $ownerId = $this->wiki->addToken($this->rule, array('text' => ''), true, str_repeat('@', 4));
                $this->wiki->vars['rawCancelOwners'][$ownerId] = true;
                $out .= $this->wiki->delim . $ownerId . $this->wiki->delim;
                $out .= str_repeat('@', max(0, $lead - 2));
                $out .= $body;
                // REFCORR8 C-R5-P3-1: a bare three-run closer after a
                // 4+ opener and plain body stays literal (the opener run
                // is already its own empty Raw); @@@@ZQ@@@ surfaces ZQ@@@.
                // REFCORR9 C-R5B-P3-1: the two-run closer sibling keeps both
                // of its bytes literal as well; @@@@ZQ@@ surfaces ZQ@@.
                // For a closer run of two or three bytes the literal count
                // equals the closer run length (trail + 2); longer runs keep
                // the established shed-four shaping.
                // REFCORR10 general surplus formula: a final closer run of
                // length c emits c literal bytes when c is two or three and
                // c-4 when c is four or more. In terms of trail = c-2 this
                // is trail<=1 ? trail+2 : trail-2, unchanged on every cached
                // bare case; it is factored out so the general rule is
                // explicit and shared with the mirror.
                $out .= str_repeat('@', $this->surplusCloser($closeRun));
            } elseif ($trail >= 2) {
                // The closer run is an empty raw plus an opener for whatever
                // follows; the body is still a raw span, and the extra @ are
                // left as literal text (live probe raw-adjacent).
                // REFCORR10: a three-run opener's extra @ belongs to the span
                // body in every branch, not just the plain-claim branch. With
                // a later 4+ run, lead=1 here (the short run re-scanned as the
                // opener) and the leading @ is body, giving @ B + two literal
                // @ after the later closer, exactly as live (C-R5C-S1-2).
                $text = ($lead === 1 ? '@' : '') . $body;
                $out .= $this->wiki->addToken($this->rule, array('text' => $text), false, substr($src, $i, $k - $i));
                // REFCORR81: the last byte of a multi-@ surplus close is a
                // token boundary too. If it opens a complete angle raw, only
                // the earlier surplus bytes are literal; the final byte is
                // scanned as the angle opener (@@x@@@@<<>>@@).
                if ($this->completeAngleRawAt($src, $n, $k - 1)) {
                    $out .= str_repeat('@', $trail - 1);
                    $i = $k - 1;
                    $atRawBoundary = true;
                    continue;
                }
                $out .= str_repeat('@', $trail);
            } else {
                $text = ($lead === 1 ? '@' : '') . $body;
                $out .= $this->wiki->addToken($this->rule, array('text' => $text), false, substr($src, $i, $k - $i));
                if ($trail === 1) {
                    // REFCORR37: in a two-at opener / three-at closer run,
                    // live reuses the closer's surplus @ as the opener of a
                    // glued angle raw when that angle raw is complete on the
                    // line (@@x@@@<&nbsp;>@). Otherwise it remains literal.
                    $reserveAngle = ($closeRun === 3 && $k < $n && $src[$k] === '<');
                    if ($reserveAngle) {
                        $angleClose = strpos($src, '>@', $k + 1);
                        $angleNl = strpos($src, "\n", $k + 1);
                        $reserveAngle = $angleClose !== false
                            && ($angleNl === false || $angleClose < $angleNl);
                    }
                    if ($reserveAngle) {
                        $i = $k - 1;
                        $atRawBoundary = true;
                        continue;
                    }
                    $out .= '@';
                }
            }
            $i = $k;
        }
        // REFCORR95 (#2499): live allocates @<...>@ raw tokens before @@...@@
        // raw tokens; renumber when both kinds occur while keeping single-pass
        // left-to-right precedence intact.
        $endTokCount = count($this->wiki->tokens);
        $angleIds = array();
        $plainIds = array();
        for ($tid = $startTokCount; $tid < $endTokCount; $tid++) {
            if (!isset($this->wiki->tokens[$tid]) || $this->wiki->tokens[$tid][0] !== $this->rule) {
                continue;
            }
            if (!empty($this->wiki->tokens[$tid][1]['angle'])) {
                $angleIds[] = $tid;
            } else {
                $plainIds[] = $tid;
            }
        }
        if (!empty($angleIds) && !empty($plainIds)) {
            $allOld = array_merge($angleIds, $plainIds);
            $sortedSlots = $allOld;
            sort($sortedSlots, SORT_NUMERIC);
            $oldToNew = array();
            $origTokens = array();
            $origSources = array();
            $origCancel = $this->wiki->vars['rawCancelOwners'];
            foreach ($allOld as $idx => $oldId) {
                $newId = $sortedSlots[$idx];
                $oldToNew[$oldId] = $newId;
                $origTokens[$oldId] = $this->wiki->tokens[$oldId];
                if (isset($this->wiki->tokenSource[$oldId])) {
                    $origSources[$oldId] = $this->wiki->tokenSource[$oldId];
                }
            }
            $newCancel = array();
            foreach ($oldToNew as $oldId => $newId) {
                $this->wiki->tokens[$newId] = $origTokens[$oldId];
                if (isset($origSources[$oldId])) {
                    $this->wiki->tokenSource[$newId] = $origSources[$oldId];
                } else {
                    unset($this->wiki->tokenSource[$newId]);
                }
                if (!empty($origCancel[$oldId])) {
                    $newCancel[$newId] = true;
                }
            }
            $this->wiki->vars['rawCancelOwners'] = $newCancel;
            $d = preg_quote($this->wiki->delim, '/');
            $out = preg_replace_callback('/' . $d . '(\d+)' . $d . '/', function ($m) use ($oldToNew) {
                $oid = (int)$m[1];
                if (isset($oldToNew[$oid])) {
                    return $this->wiki->delim . $oldToNew[$oid] . $this->wiki->delim;
                }
                return $m[0];
            }, $out);
        }
        $this->wiki->source = $out;
    }

    function process($matches) {
        $options = array('text' => $matches[1]);
        return $this->wiki->addToken($this->rule, $options, false, $matches[0]);
    }

    // REFCORR10: the general surplus-closer formula for a FINAL closer run of
    // length c after a 4+-opener body. Two- and three-byte runs stay fully
    // literal (the opener is already its own empty Raw); runs of four or more
    // shed four bytes as an empty Raw and leave c-4 literal. Derived from the
    // cached bare cases c=2 (ZQ@@), c=3 (ZQ@@@), c=4 (ZQ) and c=5 (@ZQ@).
    private function surplusCloser($closeRun) {
        $c = $closeRun;
        return $c <= 3 ? $c : max(0, $c - 4);
    }

    // REFCORR145 (#267) / REFCORR164 (#335): find the next @@ closer starting
    // at $from, skipping any complete same-line @<...>@ (which live resolves
    // before @@...@@) so @@ bytes inside @<...>@, overlapping its closing >@,
    // or glued as a 2-@ opener (@@<...>@) cannot close an earlier @@.
    private function findDoubleAtClose($src, $n, $from) {
        $pos = $from;
        while (($close = strpos($src, '@@', $pos)) !== false) {
            $angle = strpos($src, '@<', $pos);
            while ($angle !== false && $angle < $close) {
                if ($this->completeAngleRawAt($src, $n, $angle)) {
                    $angleClose = strpos($src, '>@', $angle + 2);
                    $angleEnd = $angleClose + 2;
                    if ($close < $angleEnd) {
                        $pos = $angleEnd;
                        continue 2;
                    }
                    $angle = strpos($src, '@<', $angleEnd);
                    continue;
                }
                $angle = strpos($src, '@<', $angle + 2);
            }
            $k = $close;
            while ($k < $n && $src[$k] === '@') {
                $k++;
            }
            if ($k - $close === 2 && $this->completeAngleRawAt($src, $n, $k - 1)) {
                $angleClose = strpos($src, '>@', $k + 1);
                $pos = $angleClose + 2;
                continue;
            }
            return $close;
        }
        return false;
    }

    // REFCORR81: whether position $at is the opening @ of an angle raw whose
    // >@ close occurs on the same line. The scanner uses byte positions rather
    // than emitted text so a residue byte can be handed back once as an opener.
    private function completeAngleRawAt($src, $n, $at) {
        if ($at < 0 || $at + 1 >= $n || $src[$at] !== '@' || $src[$at + 1] !== '<') {
            return false;
        }
        $close = strpos($src, '>@', $at + 2);
        if ($close === false) {
            return false;
        }
        $nl = strpos($src, "\n", $at + 2);
        return $nl === false || $close < $nl;
    }
}

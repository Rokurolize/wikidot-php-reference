<?php
require_once __DIR__ . '/../../Internal/WikidotRecursiveScanner.php';
require_once __DIR__ . '/../../Internal/WikidotInlineEdgeHelper.php';

/**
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
* Parses for [[size]] tags.
*
* @category Text
* 
* @package Text_Wiki
* 
* @author Michal Frackowiak
* 
*/

class Text_Wiki_Parse_Size extends Text_Wiki_Parse {

    /**
    * 
    * The regular expression used to find source text matching this
    * rule.
    * 
    * @access public
    * 
    * @var string
    * 
    */

	// R2-contain: original Wikidot used ((?:(?R)|.)*?) for the body, which pairs an
	// outer opener with a whole nested pair and tokenizes it before the inner
	// pair is seen. That leaves an empty outer <span> when the nested pair is
	// empty (live probe empty-nested renders nothing). Matching innermost pairs
	// first and letting parse() recurse gives the same nesting for non-empty
	// pairs while letting the empty-body suppression below apply inside-out.
	// REFCORR5 Batch 8 (p26): a recursive body lets a valid outer pair claim a
	// span containing an invalid inner pair, which stays literal in the body.
	public $regex = '/\[\[size\s([^\]]+)\]\]((?:(?R)|.)*?)\[\[\/size\]\]/msi'; 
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
    
    function process($matches)
    {
    		
    		// REFCORR94 (#2448): isolated live captures prove leading/trailing newlines
    		// around the size argument (e.g. `[[size 2em\n]]`, `[[size \n2em\n]]`) are
    		// accepted by live Wikidot; only newlines inside the size value fail trim()
    		// + $allowedSizes below.
    		$content =$matches[2];
    
    		$size = trim($matches[1]);
    		
    		$allowedSizes = array(
    			'/^[0-9\.]{1,5}(em|px|%)$/',
    			'/^xx\-small$/',
			'/^x\-small$/',
			'/^small$/',
			'/^medium$/',
			'/^large$/',
			'/^x\-large$/',
			'/^xx\-large$/',
			'/^smaller$/',
			'/^larger$/'
    		);
    
    		$good = false;
    		foreach($allowedSizes as $as){
    			if(preg_match($as, $size)){
    				$good=true;
    				break;
    			}
    		}
    		
    		if($good==false){
    			return $matches[0];	
    		}
    
        // R2-contain corrections, settled by live saved-page probes and ftml's
        // Wikidot-layout pins. (1) Live discards the C0 control bytes Wikidot
        // treats as discarded controls (pin whitespace-size-body-nul: A<NUL>B
        // renders as AB); original Wikidot kept them in the body. (2) Live drops
        // trailing ASCII spaces and tabs at a line end, including immediately
        // before [[/size]] (probes space-before-close, multi-space-close,
        // tab-close, internal-space-newline) but keeps the line break itself
        // (newline-close) and keeps a non-breaking space (nbsp-close).
        // (3) Live drops a size construct whose body has no visible content
        // (empty-body, ws-body, empty-nested probes) where original Wikidot emitted
        // an empty <span>. Consuming the whole construct also lets the
        // recursive parse() collapse nested pairs that become empty.
        $content = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1A\x1C-\x1F]/', '', $content);
        // REFCORR32: horizontal whitespace at the inline scope edge is not
        // content of the size span. Live hoists a leading space before the
        // element and ejects a trailing space after it; JP corpus witnesses
        // in not-fade-away show both shapes with following text. Internal
        // line-end spaces still use the settled strip below. Keep these
        // bytes outside the token pair so the final Tighten pass can drop
        // them when the scope sits at a paragraph edge.
        $edge = Text_Wiki_Internal_WikidotInlineEdgeHelper::hoistHorizontalEdges($content);
        $leadSpace = $edge['lead'];
        $trailSpace = $edge['trail'];
        $content = $edge['body'];
        $stripped = '';
        $offset = 0;
        $contentLen = strlen($content);
        while ($offset < $contentLen) {
            $lineEnd = strpos($content, "\n", $offset);
            $hasNewline = $lineEnd !== false;
            if (!$hasNewline) {
                $lineEnd = $contentLen;
            }
            $line = substr($content, $offset, $lineEnd - $offset);
            if (preg_match('/^[ \t]+$/', $line) && $hasNewline) {
                $line = ' ';
            } elseif (!($hasNewline && preg_match('/\[\[(?:note|li|\/tab|tab(?:\s[^\]]*)?|collapsible(?:\s[^\]]*)?)\]\][ \t]+$/i', $line))) {
                // REFCORR154 (#291): preserve trailing spaces after [[note]] before \n
                // so the downstream Note rule does not falsely parse `[[note]] \n` as
                // a <div class="wiki-note"> block; Newline/Tighten still trim the
                // space before <br /> when rendered as literal text.
                $line = preg_replace('/[ \t]+$/', '', $line);
            }
            $stripped .= $line . ($hasNewline ? "\n" : '');
            $offset = $lineEnd + 1;
        }
        $content = $stripped;
        if($content === '' || $this->_onlyEmptySizeAtoms($content)){
            // REFCORR29: live does not serve the empty element, but the
            // whitespace-only construct is still an inline atom while the
            // Newline and Paragraph rules run. JP corpus pages use such
            // size-only lines as vertical spacing; deleting the construct
            // here collapses adjacent source newlines and loses live's
            // <br /> / empty-paragraph framing. Claim it with a token whose
            // renderer emits nothing instead.
            // REFCORR94 (#2457): keep hoisted horizontal whitespace outside
            // the empty atom so inline `a[[size 120%]]   [[/size]]b` preserves
            // its separating space (`a b`), while Tighten trims paragraph-edge
            // spaces when standalone.
            return $this->emitEmptyAtom($this->rule, $leadSpace, $trailSpace);
        }

        $split = null;
        $seenVisible = false;
        $emptyRawAfterVisible = false;
        $visibleAfterEmptyRaw = false;
        $lastVisibleLineEnd = null;
        $lineStart = 0;
        $contentLen = strlen($content);
        $emptyRawLine = '/^' . preg_quote($this->wiki->delim, '/')
            . '(\d+)' . preg_quote($this->wiki->delim, '/') . '$/';
        while ($lineStart < $contentLen) {
            $lineEnd = strpos($content, "\n", $lineStart);
            if ($lineEnd === false) {
                $lineEnd = $contentLen;
            }
            $line = substr($content, $lineStart, $lineEnd - $lineStart);
            $isEmptyRaw = false;
            if ((preg_match($emptyRawLine, $line, $rawMatch)
                && isset($this->wiki->tokens[(int)$rawMatch[1]])
                && $this->wiki->tokens[(int)$rawMatch[1]][0] === 'Raw'
                && $this->wiki->tokens[(int)$rawMatch[1]][1]['text'] === '')
                || $line === "\xFE\xFE") {
                $isEmptyRaw = true;
            }
            if ($seenVisible && $isEmptyRaw) {
                $nextStart = $lineEnd + 1;
                $nextLine = '';
                while ($nextStart < $contentLen) {
                    $nextEnd = strpos($content, "\n", $nextStart);
                    if ($nextEnd === false) {
                        $nextEnd = $contentLen;
                    }
                    $nextLine = substr($content, $nextStart, $nextEnd - $nextStart);
                    if (trim($nextLine) !== '') {
                        break;
                    }
                    $nextStart = $nextEnd + 1;
                }
                $blockAfter = $nextLine !== '' && substr($nextLine, 0, 2) === '= ';
                if (!$blockAfter && preg_match('/\A' . preg_quote($this->wiki->delim, '/')
                    . '(\d+)' . preg_quote($this->wiki->delim, '/') . '/', $nextLine, $blockMatch)) {
                    $blockToken = isset($this->wiki->tokens[(int)$blockMatch[1]])
                        ? $this->wiki->tokens[(int)$blockMatch[1]] : null;
                    $blockAfter = $blockToken !== null && ($blockToken[0] === 'Horiz'
                        || ($blockToken[0] === 'Blockquote' && isset($blockToken[1]['type'])
                            && $blockToken[1]['type'] === 'start'));
                }
                if (!$blockAfter && preg_match('/\A\[\[(?:f)?[<>=]image\s+/i', $nextLine)) {
                    $blockAfter = true;
                }
                if ($blockAfter) {
                    $split = $lineStart;
                    break;
                }
                $emptyRawAfterVisible = true;
            }
            if (!$isEmptyRaw && $emptyRawAfterVisible) {
                if (trim($line) === '' && $visibleAfterEmptyRaw && $lastVisibleLineEnd !== null) {
                    $split = $lastVisibleLineEnd;
                    break;
                }
                $lineIsBlock = substr($line, 0, 2) === '= ';
                if (!$lineIsBlock && preg_match('/\A' . preg_quote($this->wiki->delim, '/')
                    . '(\d+)' . preg_quote($this->wiki->delim, '/') . '/', $line, $lineBlockMatch)) {
                    $lineBlockToken = isset($this->wiki->tokens[(int)$lineBlockMatch[1]])
                        ? $this->wiki->tokens[(int)$lineBlockMatch[1]] : null;
                    $lineIsBlock = $lineBlockToken !== null && ($lineBlockToken[0] === 'Horiz'
                        || ($lineBlockToken[0] === 'Blockquote' && isset($lineBlockToken[1]['type'])
                            && $lineBlockToken[1]['type'] === 'start'));
                }
                if (!$lineIsBlock && preg_match('/\A\[\[(?:f)?[<>=]image\s+/i', $line)) {
                    $lineIsBlock = true;
                }
                if ($lineIsBlock) {
                    $split = $lastVisibleLineEnd !== null ? $lastVisibleLineEnd : $lineStart;
                    break;
                }
            }
            if (!$isEmptyRaw && trim($line) !== '') {
                if ($emptyRawAfterVisible) {
                    $visibleAfterEmptyRaw = true;
                }
                $seenVisible = true;
                $lastVisibleLineEnd = $lineEnd;
            }
            $lineStart = $lineEnd + 1;
        }

        $options = array('size'=>$size, 'type'=>'start');
        if ($leadSpace !== '') {
            $options['edge_lead'] = $leadSpace;
        }
      	
        $start = $this->wiki->addToken($this->rule, $options);

        $endOptions = array('type' => 'end');
        if ($trailSpace !== '') {
            $endOptions['edge_trail'] = $trailSpace;
        }
        $end = $this->wiki->addToken(
            $this->rule, $endOptions
        );
        
        if ($split !== null) {
            return $start . substr($content, 0, $split) . $end
                . substr($content, $split)
                . $this->wiki->addToken($this->rule, array('type' => 'empty'));
        }
        return $leadSpace . $start . $content . $end . $trailSpace;

    }

    /**
     * Whether a nested Size body consists only of horizontal whitespace and
     * empty-size placeholder atoms already produced by this rule. Such a
     * body is itself invisible, but must retain one atom for line framing;
     * without this recursion the nested empty-pair suppression settled in
     * R2-contain would regress to an empty outer span.
     */
    private function _onlyEmptySizeAtoms($content) {
        $rest = preg_replace_callback(
            '/' . preg_quote($this->wiki->delim, '/') . '([0-9]+)'
                . preg_quote($this->wiki->delim, '/') . '/',
            function ($m) {
                $token = isset($this->wiki->tokens[(int)$m[1]])
                    ? $this->wiki->tokens[(int)$m[1]] : null;
                return ($token !== null && $token[0] === 'Size'
                    && isset($token[1]['type']) && $token[1]['type'] === 'empty')
                    ? '' : $m[0];
            }, $content);
        return $rest !== $content && preg_match('/^[ \t]*$/', $rest) === 1;
    }

    /**
     * REFCORR192 (#435): when an attributeless Span start/end pair sits inline
     * between content and its body consists solely of Span/Size empty atoms
     * plus horizontal whitespace ([ \t]+), collapse the Span pair into a
     * single emptyAtom(..., $space) so Tighten does not erase the separating
     * space when suppressing the invisible Span container.
     */
    private function _collapseEmptyAtomOnlySpans() {
        $delim = $this->wiki->delim;
        $src = $this->wiki->source;
        if ($src === '' || strpos($src, $delim) === false) {
            return;
        }
        $dq = preg_quote($delim, '/');
        $tokPattern = '/' . $dq . '(\d+)' . $dq . '/';
        $changed = false;
        do {
            $before = $src;
            $srcLen = strlen($src);
            if (!preg_match_all($tokPattern, $src, $matches, PREG_OFFSET_CAPTURE)) {
                break;
            }
            $out = '';
            $cursor = 0;
            foreach ($matches[1] as $idx => $idCap) {
                $startOff = $matches[0][$idx][1];
                if ($startOff < $cursor) {
                    continue;
                }
                $startId = (int)$idCap[0];
                $endId = $startId + 1;
                $startTok = isset($this->wiki->tokens[$startId]) ? $this->wiki->tokens[$startId] : null;
                $endTok = isset($this->wiki->tokens[$endId]) ? $this->wiki->tokens[$endId] : null;
                if ($startTok === null || $endTok === null
                    || $startTok[0] !== 'Span' || $endTok[0] !== 'Span'
                    || !isset($startTok[1]['type']) || $startTok[1]['type'] !== 'start'
                    || !isset($endTok[1]['type']) || $endTok[1]['type'] !== 'end'
                    || !empty($startTok[1]['args'])) {
                    continue;
                }
                $bodyOff = $startOff + strlen($matches[0][$idx][0]);
                $endMarker = $delim . $endId . $delim;
                $endOff = strpos($src, $endMarker, $bodyOff);
                if ($endOff === false) {
                    continue;
                }
                $afterOff = $endOff + strlen($endMarker);
                if ($startOff === 0 || $afterOff >= $srcLen) {
                    continue;
                }
                $prevCh = $src[$startOff - 1];
                $nextCh = $src[$afterOff];
                if ($prevCh === "\n" || $prevCh === "\r" || $nextCh === "\n" || $nextCh === "\r") {
                    continue;
                }
                $inner = substr($src, $bodyOff, $endOff - $bodyOff);
                $hasEmptyAtom = false;
                $ok = true;
                $spaceOnly = preg_replace_callback($tokPattern, function ($im) use (&$hasEmptyAtom, &$ok) {
                    $tok = isset($this->wiki->tokens[(int)$im[1]]) ? $this->wiki->tokens[(int)$im[1]] : null;
                    if ($tok !== null
                        && ($tok[0] === 'Size' || $tok[0] === 'Span')
                        && isset($tok[1]['type']) && $tok[1]['type'] === 'empty') {
                        $hasEmptyAtom = true;
                        return '';
                    }
                    $ok = false;
                    return $im[0];
                }, $inner);
                if (!$ok || !$hasEmptyAtom || $spaceOnly === '' || preg_match('/\A[ \t]+\z/', $spaceOnly) !== 1) {
                    continue;
                }
                $out .= substr($src, $cursor, $startOff - $cursor);
                $out .= $this->emitEmptyAtom('Span', $spaceOnly);
                $cursor = $afterOff;
                $changed = true;
            }
            if ($cursor > 0) {
                $out .= substr($src, $cursor);
                $src = $out;
            }
        } while ($src !== $before);
        if ($changed) {
            $this->wiki->source = $src;
        }
    }

    function parse(){
        $scanConfig = array(
            'open_prefix' => '[[size',
            'open_regex' => '/\G\[\[size\s([^\]]+)\]\]/i',
            'close_needle' => '[[/size]]',
            'close_regex' => '/\G\[\[\/size\]\]/i',
        );
        do {
            $oldSource = $this->wiki->source;
            $this->wiki->source = Text_Wiki_Internal_WikidotRecursiveScanner::scanPaired(
                $oldSource, $scanConfig, array($this, 'process')
            );
        } while ($oldSource != $this->wiki->source);
        $this->_collapseEmptyAtomOnlySpans();
        // REFCORR121: the cross-line empty-raw sentinel is
        // flattened in Newline (immediately before Paragraph) instead, so Div
        // can still tell a raw-derived space from source whitespace.
        // The sentinel is deliberately left in the source here.
    }

    private function emitEmptyAtom($rule, $leadSpace = '', $trailSpace = '') {
        $atom = Text_Wiki_Internal_WikidotInlineEdgeHelper::emptyAtom(
            $this->wiki, $rule, $leadSpace, $trailSpace
        );
        if ($leadSpace !== '' || $trailSpace !== '') {
            $d = preg_quote($this->wiki->delim, '/');
            if (preg_match_all('/' . $d . '(\d+)' . $d . '/', $atom, $m)) {
                foreach ($m[1] as $tid) {
                    $this->wiki->tokens[(int)$tid][1]['ws_pair'] = true;
                }
            }
        }
        return $atom;
    }

}

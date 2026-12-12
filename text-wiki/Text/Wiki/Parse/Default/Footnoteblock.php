<?php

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
* Defines the place where footnotes whould be placed.
*
* @category Text
* 
* @package Text_Wiki
* 
* @author Michal Frackowiak
* 
*/

class Text_Wiki_Parse_Footnoteblock extends Text_Wiki_Parse {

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

	public $regex = null;
    protected $matchedAtEof = false;
    protected $matchedAtBof = false;
    protected $matchedBeforeScoredList = false;
    protected $matchedBofBeforeScoredList = false;
    
    function parse(){
    		$this->wiki->vars['empty_footnoteblock_at_eof'] = false;
    		$this->matchedAtEof = false;
    		$this->matchedAtBof = false;
    		$this->matchedBeforeScoredList = false;
    		$this->matchedBofBeforeScoredList = false;
    		// REFCORR160 (#317) / REFCORR171 (#363): consume trailing horizontal
		// whitespace on the [[footnoteblock]] line when followed by EOL or EOF,
		// and track whether *this* matched [[footnoteblock]] sits at EOF (so a
		// later duplicate [[footnoteblock]] at EOF does not suppress mid-doc ws).
		$regex = '/(\[\[footnoteblock(\s+[^\]]+)?\]\])([ \t]*(?=\n|\z))?|($)/s';
    		if (preg_match($regex, $this->wiki->source, $m, PREG_OFFSET_CAPTURE)) {
    			$matchStart = $m[0][1];
    			$matchEnd = $matchStart + strlen($m[0][0]);
    			$afterMatch = substr($this->wiki->source, $matchEnd);
    			$beforeMatch = substr($this->wiki->source, 0, $matchStart);
    			$this->matchedAtBof = (isset($m[1][0]) && $m[1][0] !== '' && trim($beforeMatch, " \t\r\n") === '');
    			$this->matchedBeforeScoredList = (isset($m[1][0]) && $m[1][0] !== '' && preg_match('/^\n(?:[ \t]*\n)*\[\[(?:ul|ol)_(?:\s[^\]]*)?\]\]/i', $afterMatch) === 1);
    			$this->matchedBofBeforeScoredList = ($this->matchedAtBof && $this->matchedBeforeScoredList);
    			$this->matchedAtEof = (isset($m[1][0]) && $m[1][0] !== '' && trim($afterMatch, " \t\r\n") === '');
    			$plain = array();
    			foreach ($m as $k => $v) {
    				$plain[$k] = $v[0];
    			}
    			$replacement = $this->process($plain);
    			$this->wiki->source = substr($this->wiki->source, 0, $matchStart)
    				. $replacement
    				. $afterMatch;
    		}
    }
    
    function process($matches)
    {
    		$footnotes = $this->wiki->vars['footnotes'] ?? array();
    		if(count($footnotes) == 0){
    			// REFCORR157 (#313): explicit empty [[footnoteblock]] at EOF suppresses
    			// ExplicitListParser's trailing EOF <br /> after [[/ul]]/[[/ol]].
    			if (!empty($matches[1]) && $this->matchedAtEof) {
    				$this->wiki->vars['empty_footnoteblock_at_eof'] = true;
    			}
    			// REFCORR180 (#401): preserve trailing horizontal whitespace on a
    			// mid-document empty [[footnoteblock]] line so Newline emits <br />
    			// before the following block/heading; keep BOF and EOF trailing
    			// whitespace consumed (REFCORR160 #317 / REFCORR163).
    			if (!empty($matches[3]) && !$this->matchedAtEof && !$this->matchedBofBeforeScoredList) {
    				return $matches[3];
    			}
    			return '';
    		} // render nothing if no footnotes.
    		$inside = '';
    		$fni = $this->wiki->parseObj['Footnoteitem'];

    		foreach($footnotes as $id => $content){
    			// A footnote body of two paragraphs is re-parsed after this
    			// assembly. The Paragraph rule leaves the blank line between
    			// the unwrapped lead and the next paragraph as raw newlines,
    			// and Tighten then deletes every remaining newline, so the
    			// rendered body was "first para<p>second para</p>". Live
    			// (muse-probe-r2notes-fnb24) keeps the break:
    			// "first para\n<p>second para</p>". A parabreak token placed
    			// on the lead side of the first blank line renders that
    			// newline itself. Later paragraphs already separate through
    			// the paragraph-end renderer, so only the first break is marked.
    			$marked = false;
    			$delim = preg_quote($this->wiki->delim, '/');
    			$content = preg_replace_callback(
    				'/\n[ ]*\n(?=\s*' . $delim . '(\d+)' . $delim . ')?/',
    				function ($m) use ($fni, &$marked, $content) {
    					if ($marked) {
    						return $m[0][0];
    					}
    					// REFCORR194 (#440): scored [[span_...]]...[[/span]] and
    					// [[a_...]]...[[/a]] collapse an adjacent blank line when
    					// Span/Anchor run after Footnoteblock. Skip inserting
    					// parabreak at a blank line consumed by a scored inline
    					// container, leaving $marked false for any later real break.
    					if ($this->isBlankLineCollapsedByScoredInline($content, $m[0][1], strlen($m[0][0]))
    					|| $this->isBlankLineInsideExplicitList($content, $m[0][1], strlen($m[0][0]))) {
    						return $m[0][0];
    					}
    					$marked = true;
    					// REFCORR128 (#206): Math::process() wraps [[math]] in
    					// leading \n\n and renders starting with an inline
    					// <span class="equation-number">; inserting a parabreak
    					// newline before a Math token folds into a spurious space
    					// in Stage 2 libtidy.
    					if (isset($m[1][0]) && $m[1][0] !== '') {
    						$tok = $this->wiki->tokens[(int) $m[1][0]] ?? null;
    						if ($tok !== null && $tok[0] === 'Math') {
    							return $m[0][0];
    						}
    					}
    					return $this->wiki->addToken(
    						$fni->rule, array('type' => 'parabreak')) . $m[0][0];
    				},
    				$content,
    				-1,
    				$count,
    				PREG_OFFSET_CAPTURE
    			);
    			$inside.=$this->wiki->addToken($fni->rule, array('type'=>'start', 'id' => $id+1))
    					.$content."\n\n"
    					.$this->wiki->addToken($fni->rule, array('type'=>'end', 'id' => $id+1));
    		}
    	
    	$args = $this->getAttrs($matches[2] ?? '');
    	$title = $args['title'] ?? null;
    	// REFCORR169 (#353): preserve trailing horizontal whitespace on a
    	// mid-document non-empty [[footnoteblock]] line so Newline emits <br />;
    	// keep EOF trailing whitespace consumed (REFCORR160 #317).
    	// REFCORR214 (#514): also omit trailing horizontal whitespace when a
    	// non-empty [[footnoteblock]] is immediately followed by a scored [[ul_]]/[[ol_]].
    	$trailWs = '';
    	if (!empty($matches[3]) && !$this->matchedAtEof && !$this->matchedBeforeScoredList) {
    		$trailWs = $matches[3];
    	}
        return "\n".$this->wiki->addToken($this->rule, array('type'=>'start', 'title' => $title))
        		.$inside
        		.$this->wiki->addToken($this->rule, array('type'=>'end'))."\n".$trailWs;
    }

    /**
     * REFCORR194 (#440): Return true if the blank line at [$offset, $offset + $len)
     * inside a footnote body is immediately preceded by the closer of a scored
     * [[span_...]]/[[a_...]] or immediately followed by a closed scored
     * [[span_...]]/[[a_...]] opener, so Span/Anchor will collapse the blank line.
     */
    private function isBlankLineCollapsedByScoredInline($content, $offset, $len)
    {
        $before = substr($content, 0, $offset);
        $after = substr($content, $offset + $len);

        if (preg_match('/\[\[\/(span|a)\]\][ \t]*$/i', $before, $cm)) {
            $tag = strtolower($cm[1]);
            if ($this->endsWithClosedScoredTag($before, $tag)) {
                return true;
            }
        }

        if (preg_match('/^[ \t]*\[\[(span|a)_(?:\s[^\]]*)?\]\]/i', $after, $om)) {
            $tag = strtolower($om[1]);
            if (stripos($after, '[[/' . $tag . ']]') !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check whether the final [[/span]] or [[/a]] at the end of $before pairs
     * with a scored [[span_...]] or [[a_...]] opener.
     */
    private function endsWithClosedScoredTag($before, $tag)
    {
        $pattern = ($tag === 'span')
            ? '/\[\[span(_?)(?:\s[^\]]*)?\]\]|\[\[\/span\]\]/is'
            : '/\[\[a(_?)(?:\s[^\]]*)?\]\]|\[\[\/a\]\]/is';
        if (!preg_match_all($pattern, $before, $all, PREG_SET_ORDER)) {
            return false;
        }
        $stack = array();
        $lastClosedScored = false;
        foreach ($all as $tok) {
            $full = $tok[0];
            if (strncasecmp($full, '[[/', 3) === 0) {
                if (!empty($stack)) {
                    $lastClosedScored = array_pop($stack);
                } else {
                    $lastClosedScored = false;
                }
            } else {
                $stack[] = (isset($tok[1]) && $tok[1] === '_');
            }
        }
        return $lastClosedScored;
    }

    /**
     * REFCORR211 (#499): Return true if the blank line at $offset inside a
     * footnote body sits inside a closed explicit list ([[ul]]/[[ul_]]/[[ol]]/[[ol_]]).
     * ExplicitListParser owns blank-line collapsing/paragraphing inside [[li]],
     * so inserting a Footnoteitem parabreak token there would leave a spurious
     * newline/space after Stage 2 Tidy.
     */
    private function isBlankLineInsideExplicitList($content, $offset, $len = 0)
    {
        $before = substr($content, 0, $offset);
        $after = substr($content, $offset);
        $afterBlank = substr($content, $offset + $len);
        // REFCORR214 (#513): skip parabreak immediately before a closed scored
        // [[ul_]]/[[ol_]] so ExplicitListParser can join the preceding prose line
        // and Strikethrough can cross the collapsed blank line.
        if (preg_match('/^[ \t]*\[\[(ul|ol)_(?:\s[^\]]*)?\]\]/i', $afterBlank, $om)) {
            $tag = strtolower($om[1]);
            if (stripos($afterBlank, '[[/' . $tag . ']]') !== false) {
                return true;
            }
        }
        if (stripos($before, '[[ul') === false && stripos($before, '[[ol') === false) {
            return false;
        }
        // REFCORR211 (#499) + REFCORR214 (#512): skip parabreak immediately after
        // any closed [[/ul]]/[[/ol]] (scored or unscored) so ExplicitListParser
        // owns the post-list blank line (collapsing for scored, <br /> for unscored).
        if (preg_match('/\[\[\/(ul|ol)\]\][ \t]*$/i', $before)) {
            $stack = array();
            $lastClosed = false;
            if (preg_match_all('/\[\[(?:ul|ol)(_?)(?:\s[^\]]*)?\]\]|\[\[\/(?:ul|ol)\]\]/i', $before, $all2, PREG_SET_ORDER)) {
                foreach ($all2 as $tok) {
                    if (strncasecmp($tok[0], '[[/', 3) === 0) {
                        $lastClosed = !empty($stack);
                        if (!empty($stack)) {
                            array_pop($stack);
                        }
                    } else {
                        $stack[] = true;
                    }
                }
            }
            if ($lastClosed) {
                return true;
            }
        }
        if (stripos($after, '[[/ul]]') === false && stripos($after, '[[/ol]]') === false) {
            return false;
        }
        $pattern = '/\[\[(?:ul|ol)_?(?:\s[^\]]*)?\]\]|\[\[\/(?:ul|ol)\]\]/i';
        $depth = 0;
        if (preg_match_all($pattern, $before, $all)) {
            foreach ($all[0] as $tok) {
                if (strncasecmp($tok, '[[/', 3) === 0) {
                    if ($depth > 0) {
                        $depth--;
                    }
                } else {
                    $depth++;
                }
            }
        }
        return $depth > 0;
    }
}

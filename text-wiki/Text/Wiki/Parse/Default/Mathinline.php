<?php
require_once __DIR__ . '/../../Internal/OpaqueBodyInspector.php';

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
* Parses for text marked as inline math.
* 
* This class implements a Text_Wiki_Parse to find math invocation code, 
* i.e. [[$ equation $]]
*
* @category Text
* 
* @package Text_Wiki
* 
* @author Michal Frackowiak
* 
*/

class Text_Wiki_Parse_Mathinline extends Text_Wiki_Parse {

    /**
    * REFCORR6 C-SUSPECT3-1: the four rules the M1 battery proves make
    * live suppress the whole formula wherever they occur in the body,
    * including inside a described email's or URL's claimed source.
    */
    // REFCORR8 C-R5-P2-4: a Date token suppresses the whole formula on
    // live (`[[$x [[date 0]] y$]]` -> `<span class="math-inline">$$</span>`),
    // just like the REFCORR6 four. The check in expandSource is recursive,
    // so a Date at any depth suppresses; the four-rule set is otherwise
    // unchanged, as is the recursive source-span expansion itself.
    // REFCORR87 (#2162): saved live pages confirm Span, Size, Iframe, File,
    // Embed, and Table tokens inside [[$ ... $]] suppress the whole formula to
    // "$$" just like the existing suppressRules set, and a Footnote token
    // swallowed by a suppressed formula leaves no footnote footer behind.
    // REFCORR95 (#2520): Rawold (``...``) also suppresses inline math to "$$".
    public static $suppressRules = Text_Wiki_Internal_OpaqueBodyInspector::MATHINLINE_SUPPRESS_RULES;

    protected $swallowedFootnotes = array();

    /**
    * REFCORR6: the one-level option-value replacement retained as a
    * fallback for a token whose addToken call did not carry a source
    * span. It is the pre-correction behavior and keeps every rule the
    * battery does not exercise byte-identical.
    */
    function optionReplacement($token)
    {
        return Text_Wiki_Internal_OpaqueBodyInspector::optionReplacement($token);
    }

    /**
    * REFCORR6: expand every placeholder in $bytes back to its token's
    * original authored source text, recursively. Returns
    * array($suppressed, $expandedBytes); a suppressed result means the
    * whole formula is to be rendered as "$$". $seen bounds recursion on
    * a cyclic placeholder chain, and $depth bounds accidental deep
    * nesting; unknown tokens stay as literal placeholder bytes.
    */
    function expandSource($bytes, $seen, $depth)
    {
        return Text_Wiki_Internal_OpaqueBodyInspector::expandOrSuppress(
            $this->wiki,
            $bytes,
            self::$suppressRules,
            $seen,
            $depth,
            64
        );
    }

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

     public $regex = '/\[\[\$(.*?)\$\]\]/';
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
    
    function parse()
    {
        $this->swallowedFootnotes = array();
        parent::parse();
        if (!empty($this->swallowedFootnotes)) {
            $this->pruneSwallowedFootnotes();
        }
    }

    protected function collectFootnoteIds($bytes)
    {
        $tokens = Text_Wiki_Internal_OpaqueBodyInspector::collectTokensByRule($this->wiki, $bytes, 'Footnote');
        foreach ($tokens as $tok) {
            if (isset($tok[1]['id'])) {
                $this->swallowedFootnotes[(int) $tok[1]['id']] = true;
            }
        }
    }

    protected function pruneSwallowedFootnotes()
    {
        $delim = preg_quote($this->wiki->delim, '/');
        $src = $this->wiki->source;
        // Remove Footnoteitem spans whose Footnote reference was swallowed by
        // a suppressed inline math formula.
        foreach (array_keys($this->swallowedFootnotes) as $fid) {
            $startId = null;
            $endId = null;
            foreach ($this->wiki->tokens as $tid => $tok) {
                if (is_array($tok) && isset($tok[0]) && $tok[0] === 'Footnoteitem'
                    && isset($tok[1]['id']) && (int) $tok[1]['id'] === $fid) {
                    if (isset($tok[1]['type']) && $tok[1]['type'] === 'start') {
                        $startId = $tid;
                    } elseif (isset($tok[1]['type']) && $tok[1]['type'] === 'end') {
                        $endId = $tid;
                    }
                }
            }
            if ($startId !== null && $endId !== null) {
                $pat = '/' . $delim . $startId . $delim . '.*?' . $delim . $endId . $delim . '/s';
                $src = preg_replace($pat, '', $src);
            }
        }
        // If a Footnoteblock now holds no remaining Footnoteitem tokens, strip
        // the empty block so no orphaned Footnotes footer is emitted.
        $fbStarts = array();
        $fbEnds = array();
        foreach ($this->wiki->tokens as $tid => $tok) {
            if (is_array($tok) && isset($tok[0]) && $tok[0] === 'Footnoteblock'
                && isset($tok[1]['type'])) {
                if ($tok[1]['type'] === 'start') {
                    $fbStarts[] = $tid;
                } elseif ($tok[1]['type'] === 'end') {
                    $fbEnds[] = $tid;
                }
            }
        }
        foreach ($fbStarts as $idx => $sTid) {
            if (!isset($fbEnds[$idx])) {
                continue;
            }
            $eTid = $fbEnds[$idx];
            $pat = '/\n?' . $delim . $sTid . $delim . '(.*?)' . $delim . $eTid . $delim . '\n?/s';
            $src = preg_replace_callback($pat, function ($m) use ($delim) {
                if (preg_match_all('/' . $delim . '(\d+)' . $delim . '/', $m[1], $inner)) {
                    foreach ($inner[1] as $itid) {
                        $itok = isset($this->wiki->tokens[(int) $itid]) ? $this->wiki->tokens[(int) $itid] : null;
                        if ($itok !== null && isset($itok[0]) && $itok[0] === 'Footnoteitem') {
                            return $m[0];
                        }
                    }
                }
                return '';
            }, $src);
        }
        $this->wiki->source = $src;
    }

    function process($matches)
    {
    	$content = trim($matches[1]);

        // Earlier rules have already replaced their own spans with
        // \xFF<token-id>\xFF placeholders by the time this late rule runs.
        // REFCORR6 C-SUSPECT3-1: live preserves the trimmed authored body
        // and expands each placeholder back to that token's original
        // source text, recursively, suppressing the whole formula to
        // "$$" for a Freelink, Raw, Newline or Image token at any depth.
        // Comments are elided by their own rule and leave no placeholder,
        // so they do not suppress.
        list($suppressed, $content) = $this->expandSource($content, array(), 0);
        if ($suppressed) {
            $this->collectFootnoteIds($matches[1]);
            $content = '';
        } else {
            // REFCORR99 (#2631): live Wikidot's purifyHtml collapses
            // consecutive ASCII spaces/tabs inside inline math (e.g. after
            // eliding a comment).
            $content = preg_replace('/[ \t]+/', ' ', $content);
        }

        $options = array('content'=>$content);

        // REFCORR6: the whole [[$ ... $]] match is this token's source.
        return $this->wiki->addToken($this->rule, $options, false, $matches[0]);
    }
}

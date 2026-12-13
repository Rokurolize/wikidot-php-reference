<?php

/**
* 
* Parse for URLS in the source text.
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
* Parse for URLS in the source text.
* 
* Various URL markings are supported: inline (the URL by itself),
* numbered or footnote reference (where the URL is enclosed in square
* brackets), and named reference (where the URL is enclosed in square
* brackets and has a name included inside the brackets).  E.g.:
*
* inline    -- http://example.com or www.example.com
* numbered  -- [http://example.com]
* described -- [http://example.com Example Description]
*
* When rendering a URL token, this will convert URLs pointing to a .gif,
* .jpg, or .png image into an inline <img /> tag (for the 'xhtml'
* format).
*
* Token options are:
* 
* 'type' => ['inline'|'footnote'|'descr'] the type of URL
* 
* 'href' => the URL link href portion
* 
* 'text' => the displayed text of the URL link
* 
* @category Text
* 
* @package Text_Wiki
* 
* @author Paul M. Jones <pmjones@php.net>
* 
*/

class Text_Wiki_Parse_Url extends Text_Wiki_Parse {

    /**
    * 
    * Keeps a running count of numbered-reference URLs.
    * 
    * @access public
    * 
    * @var int
    * 
    */
    
    public $footnoteCount = 0;

    public $regexLiberal = null;

    /**
    * 
    * URL schemes recognized by this rule.
    * 
    * @access public
    * 
    * @var array
    * 
    */
    
    public $conf = array(
        'schemes' => array(
            'http://',
            'https://',
            'ftp://',
            'gopher://',
            'news://',
            'mailto:',
            'mms://',
            // R2-inlined: live Wikidot autolinks these additional schemes
            // (ftml URL rule WIKIDOT_ONLY_AUTOLINK_SCHEMES plus the corpus pin
            // test/link/autolink-wikidot-schemes/wikidot.html). The original Wikidot list
            // predates them; this is a legacy Wikidot artifact correction (C1).
            'ssh://',
            'git://',
            'sftp://',
            'svn://',
            'telnet://',
            'cvs://'
        )
    );

    /**
    * 
    * Constructor.
    * 
    * We override the constructor so we can comment the regex nicely.
    * 
    * @access public
    * 
    */
    
    function __construct(&$obj)
    {
        parent::__construct($obj);
        
        // convert the list of recognized schemes to a regex-safe string,
        // where the pattern delim is a slash
        $tmp = array();
        $list = $this->getConf('schemes', array());
        foreach ($list as $val) {
            $tmp[] = preg_quote($val, '/');
        }
        $schemes = implode('|', $tmp);
        
        // build the regex
        $this->regex =
            "(?:(?:$schemes)" . // allowed schemes
            "(?:" . // start pattern
            "[^ \\/\"\'{$this->wiki->delim}]*\\/" . // no spaces, backslashes, slashes, double-quotes, single quotes, or delimiters;
            ")*" . // end pattern
            "[^ \\t\\n\\/\"\'{$this->wiki->delim}]*" .
            "[A-Za-z%0-9\\/?=&~_])";
        $this->regexLiberal =
            "(?:(?:$schemes)" . // allowed schemes
            "(?:" . // start pattern
            "[^ \\/\"\'{$this->wiki->delim}]*\\/" . // no spaces, backslashes, slashes, double-quotes, single quotes, or delimiters;
            ")*" . // end pattern
            "[^ \\t\\n\\/\"{$this->wiki->delim}]*)";
            
    }

    /**
    * 
    * Find three different kinds of URLs in the source text.
    *
    * @access public
    * 
    */
    
    function parse()
    {
        // -------------------------------------------------------------
        // 
        // Described-reference (named) URLs.
        // 
        
        // the regular expression for this kind of URL.
        // REFCORR16: the anchor alternative must not claim the reserved
        // parser-function heads #expr and #ifexpr: in [[#expr ...]] and
        // [[#ifexpr ...]] the inner bracket span is a parser function,
        // not an anchor link, and this rule mangled both into
        // <a href="#expr"> anchors. Their expression evaluation is a
        // separate unmodeled remainder (EXPR-EVAL); with the heads
        // excluded here the constructs pass through as literal text,
        // as [[#if]] did before its own evaluation was modeled.
        $tmp_regex = '/\[(\*)?((?:' . $this->regexLiberal . ')|(?:#[a-zA-Z0-9_\-%]*)|(?:\/[^ \\t\\n\"\''.$this->wiki->delim.']*)) ([^\]'.$this->wiki->delim.']+)\]/';
        
        // use a custom callback processing method to generate
        // the replacement text for matches.
        // REFCORR253 (#681): capture match offsets so processDescr() can check
        // whether a trailing `$]` actually closes an unclosed `[[$` on the same
        // line instead of rejecting standalone described URLs containing `]]`.
        $src = $this->wiki->source;
        $this->wiki->source = preg_replace_callback(
            $tmp_regex,
            function ($m) use ($src) {
                $offset = $m[0][1];
                $plain = array();
                foreach ($m as $k => $v) {
                    $plain[$k] = $v[0];
                }
                return $this->processDescr($plain, $src, $offset);
            },
            $src,
            -1,
            $count,
            PREG_OFFSET_CAPTURE
        );
        
        $postVars = $this->getConf("post_vars");
        
        if($postVars){
        		// enable %%foo%% variables to act in described links
        		$tmp_regex = 	'/\[(\*)?(%%[^%]+%%[^ ]*) ([^\]]+)\]/';
        		$this->wiki->source = preg_replace_callback(
	            $tmp_regex,
	            array(&$this, 'processPV'),
	            $this->wiki->source
	        );
        }

        // -------------------------------------------------------------
        // 
        // Normal inline URLs.
        // 
        
        // the regular expression for this kind of URL
        
        $tmp_regex = '/(^|[^A-Za-z])(\*)?(' . $this->regex . ')(.*?)/';
        
        // use the standard callback for inline URLs
        $this->wiki->source = preg_replace_callback(
            $tmp_regex,
            array(&$this, 'process'),
            $this->wiki->source
        );
    }

    /**
    * 
    * Process inline URLs.
    * 
    * @param array &$matches
    * 
    * @param array $matches An array of matches from the parse() method
    * as generated by preg_replace_callback.  $matches[0] is the full
    * matched string, $matches[1] is the first matched pattern,
    * $matches[2] is the second matched pattern, and so on.
    * 
    * @return string The processed text replacement.
    * 
    */ 
    
    function process($matches)
    {
        // R2-inline1: original Wikidot's bare-URL matching is preserved here. An
        // earlier owner attempt split a double-bracket URL target at a pipe,
        // following ftml; the coordinator's live probe
        // muse-probe-r2in1-x-x04 shows live keeps the pipe inside the target,
        // reproducing the PRE-correction reference byte-for-byte and confirming
        // the standing F-R2-44 finding. That split was therefore reverted; the
        // pipe-in-target mismatch is a candidate ftml divergence, not a
        // reference correction.
        // C4 (reference bug, live-settled by muse-probe-r2in1-x-x45): an
        // inline-math opener is a boundary for a bare URL, as ftml's
        // wikidot_automatic_url_end stops at '[['. Stop the automatic URL
        // there and leave the opener for the Mathinline rule rather than
        // swallowing it into the href. This does not touch pipe handling.
        $url = $matches[3];
        // Built regex has no capture group 6; trailing only ever carries
        // the inline-math tail split out below.
        $trailing = '';
        // REFCORR95 (#2502): C4 stops a bare URL at an inline-math opener (`[[$`),
        // not at an arbitrary `[[` such as `[[/image]]`.
        $math = strpos($url, '[[$');
        if ($math !== false) {
            // A pipe immediately before the opener belongs to the label
            // surface, not the target, when the opener follows it.
            if ($math > 0 && $url[$math - 1] === '|') {
                $math -= 1;
            }
            $trailing = substr($url, $math);
            $url = substr($url, 0, $math);
        }
        // set options
        $options = array(
            'type' => 'inline',
            'href' => $url,
            'text' => $url
        );

        $isStar = isset($matches[2]) && $matches[2] == '*';
        if($isStar){
        		$options['target']='_blank';
        }
        // tokenize
        // REFCORR6: the token claims only the URL bytes (and a leading
        // star), while $matches[1] and $trailing are returned outside it.
        $claimed = ($isStar ? '*' : '') . $url;
        return $matches[1] . $this->wiki->addToken($this->rule, $options, false, $claimed) . $trailing;
    }

    /**
    * 
    * Process described-reference (named-reference) URLs.
    * 
    * Token options are:
    *     'type' => ['inline'|'footnote'|'descr'] the type of URL
    *     'href' => the URL link href portion
    *     'text' => the displayed text of the URL link
    * 
    * @param array &$matches
    * 
    * @param array $matches An array of matches from the parse() method
    * as generated by preg_replace_callback.  $matches[0] is the full
    * matched string, $matches[1] is the first matched pattern,
    * $matches[2] is the second matched pattern, and so on.
    * 
    * @return string The processed text replacement.
    * 
    */ 
    
    function processDescr($matches, $src = null, $matchOffset = null)
    {
        // C5 (reference bug, live-settled by muse-probe-r2in1-x-x02): a
        // described URL whose label contains an inline-math opener is not
        // claimed by Url; ftml and live leave the described form to be split
        // into a bare autolink plus a Mathinline span. Yield the whole match
        // so the later rules can claim their shapes.
        if (isset($matches[3]) && strpos($matches[3], '[[$') !== false) {
            return $matches[0];
        }
        // REFCORR257 (#698): a described URL whose href ($matches[2]) contains
        // an inline-math opener `[[$` that is closed by `$]]` later on the same
        // line (inside the href, across the label, or after the match) yields
        // so bare-URL C4 stops at `[[$` and Mathinline claims `[[$...$]]`.
        // An unclosed `[[$` in the href (no `$]]` on the line) stays claimed.
        if (isset($matches[2])) {
            $hrefMathOpen = strpos($matches[2], '[[$');
            if ($hrefMathOpen !== false) {
                if ($src !== null && $matchOffset !== null) {
                    $lineEnd = strpos($src, "\n", $matchOffset);
                    $lineEnd = ($lineEnd === false) ? strlen($src) : $lineEnd;
                    $absOpen = $matchOffset + strpos($matches[0], '[[$');
                    $mathClose = strpos($src, '$]]', $absOpen + 3);
                    if ($mathClose !== false && $mathClose < $lineEnd) {
                        return $matches[0];
                    }
                } elseif (strpos($matches[2], '$]]', $hrefMathOpen + 3) !== false) {
                    return $matches[0];
                }
            }
        }
        // REFCORR6 C-SUSPECT3-1 (m1-code): a described match that has
        // swallowed the math closer's `$]` fragment must yield, so
        // Mathinline can claim the whole `[[$ ... $]]` body live
        // preserves. Narrowed deliberately to the math surface: a
        // generic `]]` guard would also stop unrelated described URLs
        // from being claimed and move cases outside this correction.
        // REFCORR13 D05: the REFCORR6 `$]` yield is a math-surface
        // guard. It fires only when the described match has swallowed
        // the math closer's `$]]` tail (the doubled `]]` before `$]`),
        // as in the m1-code pin. A plain described link ending in `$`
        // has no doubled closer and must be claimed normally.
        // REFCORR253 (#681): only yield when the match actually swallows a
        // `$]]` closer for an unclosed `[[$` earlier on the same line, so a
        // standalone described URL whose href contains `]]` and whose label
        // ends in `$` (e.g. `[http://example.com/a]]b foo$]`) is still claimed.
        if ($src !== null && $matchOffset !== null) {
            $len = strlen($matches[0]);
            $afterIsBracket = ($matchOffset + $len < strlen($src) && $src[$matchOffset + $len] === ']');
            $swallowedCloser = (substr($matches[0], -2) === '$]' && $afterIsBracket)
                || strpos($matches[0], '$]]') !== false;
            if ($swallowedCloser) {
                $lineStart = strrpos(substr($src, 0, $matchOffset), "\n");
                $lineStart = ($lineStart === false) ? 0 : $lineStart + 1;
                $linePrefix = substr($src, $lineStart, $matchOffset - $lineStart);
                $mathOpen = strrpos($linePrefix, '[[$');
                if ($mathOpen !== false && strpos($linePrefix, '$]]', $mathOpen + 3) === false) {
                    return $matches[0];
                }
            }
        } elseif (strpos($matches[0], '$]') !== false &&
                strpos($matches[0], ']]') !== false) {
            return $matches[0];
        }
        // set options
        // REFCORR95 (#2512) & REFCORR96 (#2566): live Wikidot hoists leading
        // spaces/tabs from the described URL label outside <a>; Tighten folds
        // or trims the hoisted space at whitespace / paragraph boundaries while
        // preserving ` <a ...>` when immediately preceded by non-whitespace.
        $leadSpace = '';
        $label = $matches[3];
        if (preg_match('/\A[ \t]+/', $label, $lm)) {
            $trimmed = substr($label, strlen($lm[0]));
            if ($trimmed !== '') {
                $leadSpace = ' ';
                $label = $trimmed;
            }
        }
        $options = array(
            'type' => 'descr',
            'href' => $matches[2],
            'text' => $label
        );
        
        if($matches[1] == '*'){
        		$options['target']='_blank';
        }
        
        // tokenize; the described form is claimed whole (REFCORR6).
        return $leadSpace . $this->wiki->addToken($this->rule, $options, false, $matches[0]);
    }
    
     function processPV($matches)
    {
        // set options
        $options = array(
            'type' => 'descr',
            'href' => $matches[2],
            'text' => $matches[3]
        );
        
        if($matches[1] == '*'){
        		$options['target']='_blank';
        }
        
        // tokenize; the %%var%% described form is claimed whole (REFCORR6).
        return $this->wiki->addToken($this->rule, $options, false, $matches[0]);
    }
}

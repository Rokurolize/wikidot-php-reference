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

    public $hasSafeRegexDelim = true;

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
        $this->hasSafeRegexDelim = Text_Wiki::isLiteralParseDelimiter($this->wiki->delim);
        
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
        if (!$this->hasSafeRegexDelim
            || !Text_Wiki::isLiteralParseDelimiter($this->wiki->delim)
            || strpos($this->wiki->source, '[') !== false) {
            $this->wiki->source = preg_replace_callback(
                $tmp_regex,
                array(&$this, 'processDescr'),
                $this->wiki->source
            );
        }
        
        $postVars = $this->getConf("post_vars");
        
        if($postVars){
        		// enable %%foo%% variables to act in described links
        		$tmp_regex = 	'/\[(\*)?(%%[^%]+%%[^ ]*) ([^\]]+)\]/';
        		$this->wiki->source = preg_replace_callback(
	            $tmp_regex,
	            array(&$this, 'processDescr'),
	            $this->wiki->source
	        );
        }

        // -------------------------------------------------------------
        // 
        // Normal inline URLs.
        // 
        
        // the regular expression for this kind of URL
        
        $schemes = $this->getConf('schemes', array());
        // An empty scheme list leaves an empty alternative in $this->regex,
        // so the historical inline scan still runs and can match text without
        // a scheme; only skip it when configured schemes are absent.
        $hasScheme = count($schemes) === 0
            || !$this->hasSafeRegexDelim
            || !Text_Wiki::isLiteralParseDelimiter($this->wiki->delim);
        foreach ($schemes as $scheme) {
            if (strpos($this->wiki->source, $scheme) !== false) {
                $hasScheme = true;
                break;
            }
        }
        if ($hasScheme) {
            $tmp_regex = '/(^|[^A-Za-z])(\*)?(' . $this->regex . ')(.*?)/';

            // use the standard callback for inline URLs
            $this->wiki->source = preg_replace_callback(
                $tmp_regex,
                array(&$this, 'process'),
                $this->wiki->source
            );
        }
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
        return $matches[1] . $this->link('inline', $matches[2], $matches[3], $matches[3]);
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
    
    function processDescr($matches)
    {
        return $this->link('descr', $matches[1], $matches[2], $matches[3]);
    }

    private function link($type, $star, $href, $text)
    {
        $options = array('type' => $type, 'href' => $href, 'text' => $text);
        if ($star === '*') {
            $options['target'] = '_blank';
        }
        return $this->wiki->addToken($this->rule, $options);
    }
}

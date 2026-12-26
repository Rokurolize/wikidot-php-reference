<?php

/**
* 
* "Pre-filter" the source text.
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
* "Pre-filter" the source text.
* 
* Convert DOS and Mac line endings to Unix, concat lines ending in a
* backslash \ with the next line, convert tabs to 4-spaces, add newlines
* to the top and end of the source text, compress 3 or more newlines to
* 2 newlines.
*
* @category Text
* 
* @package Text_Wiki
* 
* @author Paul M. Jones <pmjones@php.net>
* 
*/

class Text_Wiki_Parse_Prefilter extends Text_Wiki_Parse {

    /**
    * 
    * Simple parsing method.
    *
    * @access public
    * 
    */
    
    function parse()
    {
        // convert DOS line endings
        $this->wiki->source = str_replace("\r\n", "\n",
            $this->wiki->source);
        
        // convert Macintosh line endings
        $this->wiki->source = str_replace("\r", "\n",
            $this->wiki->source);
        
        // REFCORR396: U+FFFD recovery needs to know which marked numbers follow
        // a line of blanks, and the next step erases that line. Each number
        // maps to one flag per occurrence.
        preg_match_all('/(?:^([ \t]+)\n)?\xEF\xBF\xBD(\d+)\xEF\xBF\xBD($)?/m', $this->wiki->source, $pairs, PREG_SET_ORDER);
        $this->wiki->vars['ufffd_after_blanks'] = array();
        foreach ($pairs as $pair) {
            $this->wiki->vars['ufffd_after_blanks'][$pair[2]][] = $pair[1] !== '' && isset($pair[3]);
        }

        // trim "whitespace lines" 
        $this->wiki->source = preg_replace("/^\s+$/m", '', $this->wiki->source);
        
       // // concat lines ending in a backslash
       // $this->wiki->source = str_replace("\\\n", "",
        
        // REFCORR95 (#2528): preserve literal tabs inside [[#if ... | ...]]
        // conditions across tab-to-spaces expansion so `\t0\t` stays truthy
        // when Iftags evaluates [[#if]].
        if (stripos($this->wiki->source, '[[#if') !== false && strpos($this->wiki->source, "\t") !== false) {
            $this->wiki->source = preg_replace_callback(
                '/(\[\[#if[ \t])(.*?)([ \t]\|)/si',
                function ($m) {
                    return $m[1] . str_replace("\t", "\x01", $m[2]) . $m[3];
                },
                $this->wiki->source
            );
        }

        // convert tabs to four-spaces
        $this->wiki->source = str_replace("\t", "    ",
            $this->wiki->source);
           
        // REFCORR37: remember whether the unpadded input ended in an
        // empty center marker. The synthetic end padding would otherwise
        // make that EOF-only shape indistinguishable from a mid-document
        // empty marker line, which live does consume.
        $this->wiki->vars['prefilter_terminal_empty_center'] =
            preg_match('/(?:^|\n)= [ \t]*\z/', $this->wiki->source) === 1;

        // add extra newlines at the top and end; this
        // seems to help many rules.
        $this->wiki->source =  "\n".$this->wiki->source . "\n\n";
        // finally, compress all instances of 3 or more newlines
        // down to two newlines.
        $find = "/(\n[ ]*){3,}/m";
        $replace = "\n\n";
        $this->wiki->source = preg_replace($find, $replace,
            $this->wiki->source);
        
        // R2 CORRECTION (2026-11-20): original Wikidot's next step
        // stripped the sequence utf8_encode("\xFC") twice
        // ('\u{00fc}\u{00fc}') from the source. Live does NOT
        // strip it: probe muse-probe-r2f-frame1 renders the
        // sequence intact (conformance-refphp/frame/). Removed.
    }

}

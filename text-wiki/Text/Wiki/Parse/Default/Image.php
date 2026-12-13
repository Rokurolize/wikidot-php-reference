<?php

/**
 *
 * Parses for image placement.
 *
 * @category Text
 *
 * @package Text_Wiki
 *
 * @author Paul M. Jones <pmjones@php.net>
 * @author Michal Frackowiak
 *
 * @license LGPL
 *
 * @version $Id$
 *
 */

require_once dirname(__FILE__) . '/../../Internal/WikidotUri.php';

/**
 *
 * Parses for image placement.
 *
 * @category Text
 *
 * @package Text_Wiki
 *
 * @author Paul M. Jones <pmjones@php.net>
 * @author Michal Frackowiak
 *
 */

class Text_Wiki_Parse_Image extends Text_Wiki_Parse {
    
    /**
     * URL schemes recognized by this rule.
     *
     * @access public
     * @var array
     */
    public $conf = array('schemes' => 'http|https|ftp|gopher|news', 
        'host_regexp' => '(?:[^.\s/"\'<\\\#delim#\ca-\cz]+\.)*[a-z](?:[-a-z0-9]*[a-z0-9])?\.?', 
        'path_regexp' => '(?:/[^\s"<\\\#delim#\ca-\cz]*)?');
    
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
    
    // R2-PARA correction C2: original Wikidot consumed an optional `[[/image]]`
    // closer and captured its body as a "caption" that the renderer never
    // used. Live (probes p01 and p02) and the pinned ftml behaviour leave the
    // body and the unmatched `[[/image]]` as ordinary text after the image,
    // and corpus pin image/basic shows no caption wrapper. C4: an empty head
    // (`[[image ]]`) is a real live image with an empty filename (probe p07
    // and pin image/empty-head), so the source group is `.*?` rather than
    // `.+?`. The alignment/name prefix group is unchanged.
    public $regex = '/(\[\[((?:f)?[<>=])?image\s+)(.*?)\]\]/is';

    /**
     * The regular expressions used to check ecternal urls
     *
     * @access public
     * @var string
     * @see parse()
     */
    public $url = '';
    private $deflistDepthPoints = array();
    private $currentMatchOffset = 0;

    function parse() {
        $this->deflistDepthPoints = array();
        $this->currentMatchOffset = 0;
        $delim = $this->wiki->delim;
        $src = $this->wiki->source;
        if ($src !== '' && strpos($src, $delim) !== false
            && preg_match_all('/' . preg_quote($delim, '/') . '(\d+)' . preg_quote($delim, '/') . '/', $src, $allToks, PREG_OFFSET_CAPTURE)) {
            $depth = 0;
            foreach ($allToks[1] as $idx => $tokMatch) {
                $tid = (int)$tokMatch[0];
                $tok = isset($this->wiki->tokens[$tid]) ? $this->wiki->tokens[$tid] : null;
                if ($tok && $tok[0] === 'Deflist' && isset($tok[1]['type'])) {
                    if ($tok[1]['type'] === 'list_start') {
                        $depth++;
                        $this->deflistDepthPoints[] = array($allToks[0][$idx][1], $depth);
                    } elseif ($tok[1]['type'] === 'list_end') {
                        if ($depth > 0) {
                            $depth--;
                        }
                        $this->deflistDepthPoints[] = array($allToks[0][$idx][1], $depth);
                    }
                }
            }
        }
        $this->wiki->source = preg_replace_callback(
            $this->regex,
            function ($matches) {
                $this->currentMatchOffset = $matches[0][1];
                $plain = array();
                foreach ($matches as $k => $v) {
                    $plain[$k] = is_array($v) ? $v[0] : $v;
                }
                return $this->process($plain);
            },
            $this->wiki->source,
            -1,
            $count,
            PREG_OFFSET_CAPTURE
        );
    }

    private function _inDeflistAt($offset) {
        $depth = 0;
        foreach ($this->deflistDepthPoints as $pt) {
            if ($pt[0] >= $offset) {
                break;
            }
            $depth = $pt[1];
        }
        return $depth > 0;
    }

    /**
     * Constructor.
     * We override the constructor to build up the url regex from config
     *
     * @param object &$obj the base conversion handler
     * @return The parser object
     * @access public
     */
    function __construct(&$obj) {
        $default = $this->conf;
        parent::__construct($obj);
        
        // convert the list of recognized schemes to a regex OR,
        $schemes = $this->getConf('schemes', $default['schemes']);
        // REFCORR3 C-SUSPECT-SERVING-3: anchor the scheme at the head of the
        // link value. The old unanchored pattern claimed a value whose only
        // valid scheme appears embedded later (link="://x http://example.com/y")
        // and rendered a malformed clickable image; live leaves the whole
        // opener literal. The accepted controls (http, gopher) are unchanged.
        $this->url = str_replace('#delim#', $this->wiki->delim, '#^(?:' . (is_array($schemes) ? implode('|', $schemes) : $schemes) . ')://' . $this->getConf('host_regexp', $default['host_regexp']) . $this->getConf('path_regexp', $default['path_regexp']) . '#');
    }

    /**
     *
     * Generates a token entry for the matched text.  Token options are:
     *
     * 'src' => The image source, typically a relative path name.
     *
     * 'opts' => Any macro options following the source.
     *
     * @access public
     *
     * @param array &$matches The array of matches from parse().
     *
     * @return A delimited token number to be used as a placeholder in
     * the source text.
     *
     */
    
    function process($matches) {
        // REFCORR27 C3: a line break immediately after the image opener is
        // head whitespace on live, not part of the file name. The scorpion-pit
        // corpus page authors `[[image `, then breaks the line before the URL;
        // live serves the image normally. Space-only empty-head behavior is
        // unchanged because this trims the same whitespace original Wikidot later
        // treats as the source/attribute separator only when it is leading.
        $matches[3] = ltrim($matches[3], "\r\n");
        // R2-PARA correction C7: a complete raw inline construct (`@@...@@`)
        // in the opener head makes live reject the whole image block and
        // leave the opener literal, with the raw token rendered in place
        // (pin image/raw-head-literal, battery i37-67). By the time this rule
        // runs the Raw rule has replaced that construct with a delimited
        // token, so detect the delimiter and bail out with the original
        // matched text; the token then resolves normally in the source.
        if (strpos($matches[0], $this->wiki->delim) !== false) {
            return $matches[0];
        }

        $pos = strpos($matches[3], ' ');
        
        if ($pos === false) {
            $options = array('src' => $matches[3], 
                'attr' => array());
        } else {
            // everything after the space is attribute arguments

            // from the list of arguments leave ONLY:
            // class, link and style
            $attr = $this->getAttrs(substr($matches[3], $pos + 1));
            $attr2 = array();
            // R2-PARA correction C1: live emits a `title` attribute (probes
            // p09 and p17 and pin image/basic) and it precedes style, class,
            // alt, height and width in live's fixed attribute order. The
            // original Wikidot whitelist omitted it entirely. Putting it first in the
            // option array makes the renderer's existing attribute loop emit
            // it in that position without disturbing the other attributes.
            foreach (array('title', 'link', 'style', 'class', 'alt', 'height', 'width') as $attrKey) {
                if (isset($attr[$attrKey])) {
                    $attr2[$attrKey] = $attr[$attrKey];
                }
            }
            if (isset($attr['size'])) {
                $attr2['size'] = strtolower($attr['size']);
            }
            $options = array(
                'src' => substr($matches[3], 0, $pos), 
                'attr' => $attr2);

            // fix the target="_blank"

            $link = isset($options['attr']['link']) ? $options['attr']['link'] : null;
            if ($link && $link[0] == '*') {
                $link = substr($link, 1);
                $options['target'] = '_blank';
                $options['attr']['link'] = $link;
            }

            // R2-PARA correction C3: a link value that starts with whitespace,
            // either directly or after the new-tab `*`, is not accepted by
            // live; the whole opener stays literal (probes p03 and p04, pin
            // image/basic's `link=" https://..."` row). Original Wikidot accepted
            // it and emitted a broken href with a leading space.
            // REFCORR27 C3: unlike a leading space or tab (the settled C3
            // rejection), a line break at the start of a quoted link value is
            // consumed as image-head line folding on live. scorpion-pit breaks
            // the line immediately after link=" and live uses the URL without
            // the break. Remove CR/LF before the leading-whitespace guard;
            // literal spaces and tabs still reject the opener exactly as C3
            // pinned them.
            // REFCORR87 (#2190): saved live pages accept leading ASCII
            // whitespace in non-external (wikilink) link values such as
            // link=" x" and percent-encode it to href="/%20x". External
            // link values containing "://" with leading whitespace (space,
            // tab, CR/LF) are still rejected by the anchored $this->url check
            // immediately below.
            // REFCORR339 (oc-probe2b-20261214-12): live Wikidot accepts leading
            // discarded C0 whitespace such as VT (\x0B) in non-external link=
            // values (stripping it via stripDiscardedC0 / PHP trim() semantics so
            // link="\x0bx" renders href="/x"), and Prefilter already expands \t
            // to spaces before Image runs. Keep only the leading CR/LF line-break
            // rejection here; external URLs with any leading whitespace are still
            // rejected by the anchored $this->url check immediately below.
            if (isset($options['attr']['link']) && $options['attr']['link'] !== ''
                && strpos("\r\n", $options['attr']['link'][0]) !== false) {
                return $matches[0];
            }

            // check the scheme case of external link
            if (array_key_exists('link', $options['attr'])) {
                // external url ?
                if (($pos = strpos($options['attr']['link'], '://')) !== false) {
                    if (!preg_match($this->url, $options['attr']['link'])) {
                        return $matches[0];
                    }
                }
            }

            // REFCORR11 C-R5D-P3-1: an accepted Image link value is
            // right-trimmed of trailing whitespace before it becomes the
            // anchor href. Original Wikidot's getAttrs (Parse.php 224-247) keeps
            // every byte before the closing quote, so an authored trailing
            // space survived into href while live serves the trimmed URL.
            // This trims only the `link` value, after every acceptance guard
            // (the leading-space rejection and the scheme anchoring above
            // still see the authored bytes) and before token emission. title,
            // style, class, alt, height, width and size, the `*` new-tab
            // handling, the _blank target, the C3 leading-space rejection,
            // the REFCORR3 scheme anchoring and the HTMLCHARS escaping are
            // all untouched. The byte set is the rule's own ctype_space / PCRE
            // \s class {space, tab, LF, VT, FF, CR}, the same set the leading-
            // whitespace guard above rejects, and it removes an entire run.
            // REFCORR12 general rule: the accepted technical attributes
            // link, width and class are right-trimmed over the same ctype_space
            // / PCRE \s byte set at this single consumer point (C-R5D-P3-1,
            // C-R5E-P3-1/2/3). The text/label attributes title, alt, style,
            // height and size keep their authored whitespace byte-for-byte,
            // which is the boundary evidence of P3E-06/P3E-07 and P3E-10.
            // The trim stays after every acceptance guard so the C3
            // leading-space rejection, the scheme anchoring and the `*`
            // new-tab strip still see the authored bytes.
            // REFCORR13: the accepted technical/presentation keys are
            // link, width, class, style and height (C-R5F-P3-1/2 and
            // C-R5F-R2-2/3 add style and height to the REFCORR12 three).
            // Each value first drops the live-discarded C0 class D — every
            // byte below 0x20 except TAB 9, LF 10, CR 13 and ESC 27, with
            // DEL kept — which is why an interior form feed vanishes on
            // live (C-R5F-S1-3), then loses one trailing ctype_space / PCRE
            // \s run. The text/label keys title and alt stay byte-verbatim
            // (title with ESC is byte-clear under S12); size is dropped by
            // both sides. Every acceptance guard above still sees the
            // authored bytes.
            foreach (array('link', 'width', 'class', 'style', 'height') as $trimKey) {
                if (isset($options['attr'][$trimKey])) {
                    if ($trimKey === 'link') {
                        // REFCORR345 (oc-ood-20261214-09): live uses PHP's
                        // native trim() charset (" \t\n\r\0\x0B"), which
                        // trims VT (\x0B) but NOT form feed (\x0C). Strip
                        // the discarded-C0 class except \x0C and right-trim
                        // with the native charset, so a leading "\x0c/dest"
                        // keeps its \x0C: the renderer prepends '/' giving
                        // "/\x0c/dest" and Stage-2 libtidy strips the \x0C,
                        // yielding href="//dest" as live serves. Stripping
                        // \x0C here (REFCORR339) collapsed it to "/dest".
                        // Other keys keep stripDiscardedC0 + \f-inclusive
                        // trim unchanged; this stays after every acceptance
                        // guard above, so leading CR/LF rejection and the
                        // anchored external-scheme check are untouched.
                        $clean = preg_replace('/[\x00-\x08\x0B\x0E-\x1A\x1C-\x1F]/', '', (string) $options['attr'][$trimKey]);
                        $options['attr'][$trimKey] = rtrim($clean);
                    } else {
                        $clean = Text_Wiki_Internal_WikidotUri::stripDiscardedC0($options['attr'][$trimKey]);
                        // REFCORR28 R28-IMG-1: live trims leading whitespace
                        // from width, height and class as well as the trailing
                        // run (probe I04 and r28x T01). link keeps the earlier
                        // asymmetric boundary because a leading-space link is
                        // rejected before this normalization point.
                        $options['attr'][$trimKey] = trim($clean, " \t\n\r\f\v");
                    }
                    // REFCORR90 (#2298) / REFCORR126 (#201): live post-Tidy
                    // collapses spaces/tabs/newlines in quoted [[image]]
                    // attributes to a single space; for `link`, collapse
                    // horizontal [ \t]+ runs while leaving newlines for the
                    // existing strip path.
                    if ($trimKey !== 'link') {
                        $options['attr'][$trimKey] = preg_replace('/[ \t\r\n]+/', ' ', $options['attr'][$trimKey]);
                    } else {
                        $options['attr'][$trimKey] = preg_replace('/[ \t]+/', ' ', $options['attr'][$trimKey]);
                    }
                }
            }
            foreach (array('title', 'alt') as $textKey) {
                if (isset($options['attr'][$textKey])) {
                    // REFCORR90 (#2298): collapse interior spaces, tabs, and
                    // newlines to a single space while preserving edge spaces.
                    $options['attr'][$textKey] = preg_replace('/[ \t\r\n]+/', ' ', $options['attr'][$textKey]);
                }
            }
        }
        
        $align = $matches[2];
        
        if ($align != null) {
            $options['align'] = $align;
        }
        
        // R2-PARA correction C2: the caption option sourced from the removed
        // [[/image]] group is gone; live keeps any text after the image as
        // ordinary source text (probes p01 and p02).

        // fix the target="_blank"

        $src = $options['src'];
        if ($src && $src[0] == '*') {
            $src = substr($src, 1);
            $options['target'] = '_blank';
            $options['src'] = $src;
        }
        
        // REFCORR6: the alignment newlines are returned outside the
        // token; the claimed source span is the whole [[image ...]].
        // REFCORR230 (#586): inside a Deflist (<dl>/<dd>), do not inject
        // blank-line paragraph breaks around aligned images, so trailing
        // text in the final <dd> stays unwrapped on live Wikidot.
        $wrapBreaks = ($align && !$this->_inDeflistAt($this->currentMatchOffset));
        return ($wrapBreaks ? "\n\n" : '') . $this->wiki->addToken($this->rule, $options, false, $matches[0]) . ($wrapBreaks ? "\n\n" : '');
    }
}

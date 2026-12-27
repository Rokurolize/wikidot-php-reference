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
    // R2-PARA correction C7 + REFCORR393: the head cannot contain an earlier
    // rule's token. A raw inline construct (`@@...@@`) in the opener leaves it
    // literal, and the scan resumes right after, so an unclosed
    // `[[image a.png] ]` does not swallow a complete image further down.
    public $regex = '/(\[\[((?:f)?[<>=])?image\s+)([^\xFF]*?)\]\]/is';

    /**
     * The regular expressions used to check ecternal urls
     *
     * @access public
     * @var string
     * @see parse()
     */
    public $url = '';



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
        return ($align ? "\n\n" : '') . $this->wiki->addToken($this->rule, $options, false, $matches[0]) . ($align ? "\n\n" : '');
    }
}

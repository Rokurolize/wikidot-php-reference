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
    
    function process($matches)
    {
        list(, , $align, $head) = $matches;
        list($src, $text) = explode(' ', $head, 2) + array('', '');
        $given = $this->getAttrs($text);
        $options = array('src' => $src, 'attr' => array());
        // Live prints the attributes in this order.
        foreach (array('title', 'link', 'style', 'class', 'alt', 'height', 'width', 'size') as $name) {
            if (isset($given[$name])) {
                $options['attr'][$name] = $given[$name];
            }
        }
        if (isset($given['size'])) {
            $options['attr']['size'] = strtolower($given['size']);
        }

        $link = $options['attr']['link'] ?? '';
        if ($link !== '' && $link[0] === '*') {
            $options['target'] = '_blank';
            $options['attr']['link'] = $link = substr($link, 1);
        }
        // An address elsewhere must be a good one, or the image is literal text.
        if (strpos($link, '://') !== false && !preg_match($this->url, $link)) {
            return $matches[0];
        }
        if ($src !== '' && $src[0] === '*') {
            $options['target'] = '_blank';
            $options['src'] = substr($src, 1);
        }

        if ($align === '') {
            return $this->wiki->addToken($this->rule, $options);
        }
        $options['align'] = $align;
        return "\n\n" . $this->wiki->addToken($this->rule, $options) . "\n\n";
    }
}

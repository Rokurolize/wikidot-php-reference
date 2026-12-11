<?php
require_once __DIR__ . '/../../Internal/WikidotPageName.php';

/**
* 
* Parses for wiki freelink text.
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
* Parses for freelinked page links.
* 
* This class implements a Text_Wiki_Parse to find source text marked as a
* wiki freelink, and automatically create a link to that page.
* 
* A freelink is any page name not conforming to the standard
* StudlyCapsStyle for a wiki page name.  For example, a page normally
* named MyHomePage can be renamed and referred to as ((My Home Page)) --
* note the spaces in the page name.  You can also make a "nice-looking"
* link without renaming the target page; e.g., ((MyHomePage|My Home
* Page)).  Finally, you can use named anchors on the target page:
* ((MyHomePage|My Home Page#Section1)).
*
* @category Text
* 
* @package Text_Wiki
* 
* @author Paul M. Jones <pmjones@php.net>
* @author Michal Frackowiak
* 
*/

class Text_Wiki_Parse_Freelink extends Text_Wiki_Parse {

    /**
    * 
    * Constructor.  We override the Text_Wiki_Parse constructor so we can
    * explicitly comment each part of the $regex property.
    * 
    * @access public
    * 
    * @param object &$obj The calling "parent" Text_Wiki object.
    * 
    */
    
    function __construct(&$obj)
    {
    
        parent::__construct($obj);

        $this->regex =
            '/'.                                        // START regex
            "\[\[\[".                            // triple open
            "([^\]\[]+?)".                          // target (no brackets, non-greedy)
            "(\|[^\]\[]*)?".                    // optional pipe label (pipes allowed)
            "\]\]\]".                            // triple close
            '/';                                        // END regex
    }


    /**
     * Live-shaped freelink processing. Delegates page-name normalization,
     * fragment/hash-route splitting, external URL/path classification, and
     * link-label resolution to Text_Wiki_Internal_WikidotPageName.
     */
    function process($matches)
    {
        // C-SUSPECT-XRULE-1: an earlier rule's placeholder inside the target
        // (or label) means the bracket form is not a link on live. Bail out
        // with the whole match literal so the inner token resolves normally.
        if (strpos($matches[0], $this->wiki->delim) !== false) {
            return $matches[0];
        }

        $raw = isset($matches[1]) ? $matches[1] : '';
        $labelRaw = isset($matches[2]) ? $matches[2] : '';

        // Live leaves empty, pipe-led, hash-led (REFCORR85), and multi-hash
        // (C1/C2/REFCORR11) targets literal.
        if (Text_Wiki_Internal_WikidotPageName::isInvalidRawTarget($raw)) {
            return $matches[0];
        }

        // C1 / REFCORR10-HASHROUTE: peel an anchor or /#/ hash-route suffix.
        $parts = Text_Wiki_Internal_WikidotPageName::splitTargetFragment($raw);
        $raw = $parts['raw'];
        $textRaw = $parts['textRaw'];
        $anchor = $parts['anchor'];
        $extra = $parts['extra'];

        $leadingSpace = (bool) preg_match('/^[ \t]/', $raw);
        $trimmed = trim($raw);

        // REFCORR3 C-SUSPECT-SERVING-2: a leading star is live's new-tab
        // marker on an external URL triple link, not part of the target.
        $starUrl = false;
        if (! $leadingSpace && isset($trimmed[0]) && $trimmed[0] === '*') {
            $starUrl = true;
            $trimmed = substr($trimmed, 1);
        }

        // C5 / REFCORR15 / REFCORR85 / REFCORR94: external URL or /path target.
        $external = Text_Wiki_Internal_WikidotPageName::resolveExternalUrl($trimmed, $leadingSpace);
        $url = $external['url'];
        $isAbsPath = $external['isAbsPath'];
        if ($url !== null) {
            $text = Text_Wiki_Internal_WikidotPageName::resolveExternalLabel(
                $url,
                $trimmed,
                $isAbsPath,
                $extra,
                $labelRaw
            );
            $emptyPipe = (trim($labelRaw) === '|');
            $options = array(
                'site' => null,
                'page' => $emptyPipe ? WDStringUtils::toUnixName($trimmed) : '',
                'text' => $text,
                'anchor' => $anchor,
                'extra' => ($extra !== '' ? '/' . $extra : ''),
                'url' => preg_replace('/ +/', '%20', $url),
                'textFromTitle' => $emptyPipe ? true : null,
            );
            if ($starUrl) {
                $options['target'] = '_blank';
            }
            return $this->wiki->addToken($this->rule, $options, false, $matches[0]);
        }

        $page = Text_Wiki_Internal_WikidotPageName::normalizePageName($raw);
        $text = Text_Wiki_Internal_WikidotPageName::resolveLocalLabel($textRaw, $labelRaw);

        $options = array(
            'site' => null,
            'page' => $page,
            'text' => $text,
            'anchor' => $anchor,
            'extra' => $extra,
            'url' => null,
            'textFromTitle' => (trim($labelRaw) === '|') ? true : null,
        );
        // REFCORR19 F7: carry the leading-star marker into the render rule
        // for a local target.
        if ($starUrl) {
            $options['star'] = true;
        }
        // REFCORR122 (H11-06 / H08-14): non-`://` opaque URL schemes spelled
        // with uppercase/mixed-case (e.g. MAILTO:, Tel:, NEWS:, SMS:) slugify
        // as local pages (REFCORR90 #2269), and live omits class="newpage" on
        // those scheme-prefixed local links (refcorr90 captures.json g5).
        if (! $leadingSpace && ! $starUrl
            && preg_match('/^(?:feed|blob|dns|mailto|mms|news|nntp|tel|sms|skype|xmpp):/i', $trimmed) === 1) {
            $options['skipNewpage'] = true;
        }
        return $this->wiki->addToken($this->rule, $options, false, $matches[0]);
    }
}

<?php
require_once __DIR__ . '/../../Internal/WikidotAttrNormalizer.php';
require_once __DIR__ . '/../../Internal/WikidotInlineEdgeHelper.php';

/**
 * Parses inline/block anchor link elements ([[a ...]]...[[/a]] and [[a_ ...]]...[[/a]]).
 *
 * Runs after Blockquote, Heading, Toc, Horiz, Clearfloat, and Break (adjacent to Span),
 * matching Wikidot's post-2009 addition of [[a]]/[[a_]] while keeping named anchors
 * ([[# name]]) in Anchor at slot 29.
 */
class Text_Wiki_Parse_Anchorlink extends Text_Wiki_Parse {

    function parse()
    {
        if (stripos($this->wiki->source, '[[a') === false) {
            return;
        }
        // Each pass pairs an opener with the next closer. Links that were nested in the source therefore cross, and Tidy separates them.
        do {
            $this->wiki->source = preg_replace_callback(
                '/(\n\s*)?\[\[a(_)?(?:\s(.[^\]]*))?\]\](.*?)\[\[\/a\]\](\n\s*|\s+\z)?/si',
                function ($m) {
                    $scored = $m[2] === '_';
                    $options = $scored ? array('scored' => true) : array();
                    $start = $this->wiki->addToken('Anchor', array('type' => 'start', 'attrs' => $this->buildAnchorAttrs($m[3])) + $options);
                    $end = $this->wiki->addToken('Anchor', array('type' => 'end') + $options);
                    if (!$scored) {
                        return $m[1] . $start . $m[4] . $end . ($m[5] ?? '');
                    }
                    return $start . trim($m[4]) . $end;
                },
                $this->wiki->source, -1, $count
            );
        } while ($count);
    }

    /**
    *
    * Parses and normalizes attributes for [[a ...]] / [[a_ ...]] according to
    * live Wikidot's allowlist, u- id isolation, data-* lowercasing, href
    * verbatim vs slug classification, and target="_blank" star handling.
    *
    * @param string $attrStr Raw attribute string from opener head.
    * @return array Normalized attribute map in canonical emission order.
    *
    */
    function buildAnchorAttrs($attrStr)
    {
        $rawAttrs = (trim($attrStr) !== '') ? $this->getAttrs($attrStr) : array();
        $delim = $this->wiki->delim;

        $ordered = Text_Wiki_Internal_WikidotAttrNormalizer::parseStandardAttrs(
            $rawAttrs,
            array(
                'keep_empty_data' => true,
                'delim' => $delim,
                'normalize_id_controls' => true,
            )
        );

        $rawHref = null;
        $target = null;
        foreach ($rawAttrs as $key => $rawVal) {
            if (!is_string($key)) {
                continue;
            }
            if ($key === 'href') {
                $rawHref = $rawVal;
            } elseif ($key === 'target') {
                // REFCORR129 (#216): live drops falsy "0" on target attribute.
                if ($rawVal === '' || $rawVal === '0') {
                    $target = null;
                } elseif (strpos($rawVal, $delim) !== false) {
                    $target = '';
                } else {
                    $target = $this->normalizeAttrValue($rawVal);
                }
            }
        }

        // Normalize href and starred target="_blank"
        $finalHref = '';
        if ($rawHref !== null && $rawHref !== '') {
            $starred = false;
            $hrefRest = $rawHref;
            if ($hrefRest[0] === '*') {
                $starred = true;
                $hrefRest = substr($hrefRest, 1);
            }

            if ($this->isVerbatimHref($hrefRest)) {
                if ($starred && $target === null) {
                    $target = '_blank';
                }
                if (strpos($hrefRest, $delim) !== false) {
                    $finalHref = '';
                } else {
                    $normHref = $this->normalizeAttrValue($hrefRest);
                    $normHref = str_replace(' ', '%20', $normHref);
                    // REFCORR13: after normalizeAttrValue keeps ESC, live
                    // percent-encodes it in a verbatim href (#a\x1b b becomes
                    // #a%1Bb, C-R5F-R3-2). Encode every non-printable byte —
                    // C0 controls, DEL and non-ASCII — one %XX per byte; the
                    // printable ASCII bytes and the '#' lead pass through.
                    $normHref = preg_replace_callback('/[^\x20-\x7E]/', function ($m) {
                        $bytes = unpack('C*', $m[0]);
                        $enc = '';
                        foreach ($bytes as $b) {
                            $enc .= '%' . strtoupper(str_pad(dechex($b), 2, '0', STR_PAD_LEFT));
                        }
                        return $enc;
                    }, $normHref);
                    $finalHref = $normHref;
                }
            } else {
                $finalHref = $this->normalizeUnsafeHref($hrefRest);
            }
        }

        // Assemble in canonical emission order:
        // 1. id, class, style, role, type
        // 2. data-* (in authored order)
        // 3. href (always emitted)
        // 4. target
        $ordered['href'] = $finalHref;
        if ($target !== null) {
            $ordered['target'] = $target;
        }

        return $ordered;
    }

    /**
    *
    * REFCORR13: strips the live-discarded C0 class D — every byte below 0x20
    * except TAB 9, LF 10, CR 13 and ESC 27 — then collapses runs of ASCII
    * whitespace to a single space and trims both ends. DEL 0x7F is kept. The
    * former [\x00-\x08\x0B\x0C\x0E-\x1F\x7F] also removed ESC, but live
    * keeps ESC in an id (C-R5F-R3-1) and percent-encodes it in a verbatim
    * href (C-R5F-R3-2); D is the same class REFCORR12 narrowed in the notes
    * rules and R13 narrows in Div/Span/Image.
    *
    */
    function normalizeAttrValue($val)
    {
        return Text_Wiki_Internal_WikidotAttrNormalizer::normalizeValue($val);
    }

    /**
    *
    * Checks whether an anchor href (after optional leading '*') is in live
    * Wikidot's verbatim href class.
    *
    */
    function isVerbatimHref($href)
    {
        if ($href === '') {
            return false;
        }
        if ($href[0] === '#' || $href[0] === '/') {
            return true;
        }
        $prefixes = array(
            'http://',
            'https://',
            'ftp://',
            'mailto:',
            'gopher://',
            'news://',
            'mms://',
            'git://',
            'sftp://',
            'ssh://',
            'svn://',
            'telnet://',
            'cvs://',
        );
        foreach ($prefixes as $p) {
            if (strpos($href, $p) === 0) {
                return true;
            }
        }
        return false;
    }

    /**
    *
    * Normalizes a non-verbatim anchor href into a lowercased page-slug form.
    *
    */
    function normalizeUnsafeHref($href)
    {
        $norm = $this->normalizeAttrValue($href);
        $norm = preg_replace('/^(?:\xC2\xA0)+|(?:\xC2\xA0)+$/', '', $norm);
        $norm = str_replace(array('\\', "\xC2\xA0"), '', $norm);

        $out = '';
        $pendingSep = false;
        $pendingColon = false;
        $len = strlen($norm);

        for ($i = 0; $i < $len; $i++) {
            $ch = $norm[$i];
            if (ctype_alnum($ch)) {
                if ($pendingSep) {
                    $out .= $pendingColon ? ':' : '-';
                    $pendingSep = false;
                    $pendingColon = false;
                }
                $out .= strtolower($ch);
            } elseif ($ch === ':') {
                if ($out !== '') {
                    $pendingSep = true;
                    $pendingColon = true;
                }
            } else {
                if ($out !== '') {
                    $pendingSep = true;
                }
            }
        }

        return $out;
    }
}
?>

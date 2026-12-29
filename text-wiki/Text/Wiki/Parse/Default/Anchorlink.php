<?php
require_once __DIR__ . '/../../Internal/WikidotPageName.php';
require_once __DIR__ . '/../../Internal/WikidotStringUtils.php';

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
        if (stripos($this->wiki->source, '[[a') === false || stripos($this->wiki->source, '[[/a]]') === false) {
            return;
        }
        // Each pass pairs an opener with the next closer. Links that were nested in the source therefore cross, and Tidy separates them.
        do {
            $this->wiki->source = preg_replace_callback(
                '/(\n\s*)?\[\[a(_)?(?:\s(.[^\]]*))?\]\](.*?)\[\[\/a\]\](\n\s*)?/si',
                function ($m) {
                    $scored = $m[2] === '_';
                    $options = $scored ? array('scored' => true) : array();
                    $start = $this->wiki->addToken('Anchor', array('type' => 'start', 'attrs' => $this->buildAnchorAttrs($m[3])) + $options);
                    $end = $this->wiki->addToken('Anchor', array('type' => 'end') + $options);
                    if (!$scored) {
                        return $m[1] . $start . $m[4] . $end . ($m[5] ?? '');
                    }
                    return $start . wikidotTrimAscii($m[4]) . $end;
                },
                $this->wiki->source, -1, $count
            );
        } while ($count);
    }

    function buildAnchorAttrs($text)
    {
        $text = wikidotAttributeTrim($text);
        $given = $this->getAttrs($text);
        $attrs = $this->tagAttrs($text);
        $href = $given['href'] ?? '';
        $star = $href !== '' && $href[0] === '*';
        $href = $star ? substr($href, 1) : $href;
        $verbatim = $href !== '' && ($href[0] === '#' || $href[0] === '/' || Text_Wiki_Internal_WikidotPageName::isUrl($href));
        $attrs['href'] = $verbatim ? $href : WDStringUtils::toUnixName($href);
        if (!empty($given['target'])) {
            $attrs['target'] = $given['target'];
        } elseif ($star && $verbatim) {
            $attrs['target'] = '_blank';
        }
        return $attrs;
    }
}

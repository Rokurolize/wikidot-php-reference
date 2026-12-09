<?php
/**
 * Stage 2 HTML recovery and libtidy.so.58 FFI purification subsystem
 * extracted from Text_Wiki.
 *
 * Owns Stage 2 trigger detection (needsStage2Purify and structural-crossing
 * predicates), anchor redistribution across opaque constructs, and live
 * Wikidot's libtidy-backed purifyRecoveredHtml() pipeline.
 */
class Text_Wiki_Internal_Stage2Purifier
{
    /**
     * Whether the Stage 1 output requires Stage 2 Tidy purification.
     *
     * @param string $output Stage 1 rendered output.
     * @param array $stage1Signals Stage 1 structural signals recorded during renderStage1().
     * @param bool $requiresPurify Explicit Stage 2 purification flag set by render rules.
     * @return bool
     */
    public static function needsStage2Purify($output, array $stage1Signals = array(), $requiresPurify = false)
    {
        $sawCollapsible = !empty($stage1Signals['sawCollapsible']);
        $sawTableadvFoster = !empty($stage1Signals['sawTableadvFoster']);
        $sawBareInlineBeforeDiv = !empty($stage1Signals['sawBareInlineBeforeDiv']);
        $sawFootnoteBlock = !empty($stage1Signals['sawFootnoteBlock']);

        // REFCORR30: live passes every rendered fragment through
        // WikiTransformation::purifyHtml. The reference models the common
        // whitespace consequences in Tighten, but some render-time surfaces
        // still need the real repair pass: whitespace inside a TOC title
        // (generated from an attribute after Tighten has run), any span
        // scope left open across a paragraph boundary, a collapsible
        // caught in a centered or list-item boundary, a blockquote caught in
        // a div/alignment crossing, an empty quote shell left after vanished
        // content, or bare inline text directly joining a Div-rule block.
        // Apply the existing tidy-backed purifier only when one of those
        // unrepaired shapes is present, so other well-formed documents keep
        // their established frame.
        return $sawTableadvFoster
            || $sawBareInlineBeforeDiv
            || $sawFootnoteBlock
            || $requiresPurify
            || ($sawCollapsible && self::outputHasCollapsibleStructuralCrossing($output))
            || self::outputHasUnknownModuleError($output)
            || self::outputHasEmptyInlineElement($output)
            || self::outputHasEmptyBlockquote($output)
            || self::outputHasAnchorModuleContinuation($output)
            || self::outputHasUnpurifiedTocTitleWhitespace($output)
            || (strpos($output, '<li style="list-style: none">') !== false
                && preg_match('/<li style="list-style: none">[^<]*<p>/', $output) === 1)
            || self::outputHasSpanParagraphCrossing($output)
            || self::outputHasCombinedStructuralCrossing($output)
            || self::outputHasListParagraphCrossing($output)
            || self::outputHasDeflistTermBlock($output)
            || self::outputHasListStructuralCrossing($output);
    }

    /**
     * Stage 2 Tidy purification boundary: applies anchor redistribution across
     * opaque constructs followed by live's libtidy-backed purifyRecoveredHtml().
     *
     * @param string $html Stage 1 raw XHTML fragment.
     * @return string The Stage 2 purified XHTML.
     */
    public static function purifyStage2($html)
    {
        $html = self::redistributeAnchorAcrossOpaqueConstructs($html);
        return self::purifyRecoveredHtml($html);
    }

    /**
     * Live's purifyHtml: wrap the fragment, run tidy as XHTML with no
     * indent and no wrap, and return the body. The capture extractor
     * strips the page-content text, so the body is trimmed.
     *
     * @param string $code The unrepaired fragment.
     * @return string
     */
    public static function purifyRecoveredHtml($code)
    {
        if (!class_exists('FFI')) {
            return $code;
        }
        static $ffi = null;
        static $ffiFailed = false;
        static $optIds = null;
        if ($ffiFailed) {
            return $code;
        }
        if ($ffi === null) {
            $def = '
typedef unsigned int uint;
typedef unsigned char byte;
typedef struct _TidyBuffer { void* allocator; byte* bp; uint size; uint allocated; uint next; } TidyBuffer;
typedef void* TidyDoc;
TidyDoc tidyCreate(void);
void tidyRelease(TidyDoc tdoc);
int tidySetCharEncoding(TidyDoc tdoc, const char* encnam);
int tidyOptSetInt(TidyDoc tdoc, int optid, unsigned long val);
int tidyOptSetBool(TidyDoc tdoc, int optid, int val);
int tidyOptGetIdForName(const char* optnam);
void tidyBufInit(TidyBuffer* buf);
void tidyBufFree(TidyBuffer* buf);
void tidyBufAppend(TidyBuffer* buf, void* vp, uint size);
int tidyParseBuffer(TidyDoc tdoc, TidyBuffer* buf);
int tidySaveBuffer(TidyDoc tdoc, TidyBuffer* buf);
';
            $lib = is_file('/usr/lib/x86_64-linux-gnu/libtidy.so.58')
                ? '/usr/lib/x86_64-linux-gnu/libtidy.so.58'
                : 'libtidy.so.58';
            try {
                $ffi = FFI::cdef($def, $lib);
            } catch (Throwable $e) {
                $ffiFailed = true;
                return $code;
            }
        }
        if ($optIds === null) {
            $optIds = array(
                'indent' => $ffi->tidyOptGetIdForName('indent'),
                'output-xhtml' => $ffi->tidyOptGetIdForName('output-xhtml'),
                'wrap' => $ffi->tidyOptGetIdForName('wrap'),
                'preserve-entities' => $ffi->tidyOptGetIdForName('preserve-entities'),
                'show-warnings' => $ffi->tidyOptGetIdForName('show-warnings'),
                'show-errors' => $ffi->tidyOptGetIdForName('show-errors'),
            );
        }

        $head = '<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Strict//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-strict.dtd"><html xmlns="http://www.w3.org/1999/xhtml" xml:lang="en" lang="en">  <head>    <title>Just A Wrapper</title><meta http-equiv="content-type" content="text/html;charset=UTF-8"/>  </head> <!--wrapdelimiter--><body>';
        $tail = ' </body><!--wrapdelimiter--></html>';
        $wrapped = $head . $code . $tail;
        $len = strlen($wrapped);

        $doc = null;
        $inbufInit = false;
        $save1Init = false;
        $save2Init = false;
        $inbuf = null;
        $save1 = null;
        $save2 = null;
        try {
            $doc = $ffi->tidyCreate();
            $ffi->tidySetCharEncoding($doc, 'UTF8');
            $ffi->tidyOptSetInt($doc, $optIds['indent'], 0);
            $ffi->tidyOptSetBool($doc, $optIds['output-xhtml'], 1);
            $ffi->tidyOptSetInt($doc, $optIds['wrap'], 0);
            $ffi->tidyOptSetBool($doc, $optIds['preserve-entities'], 1);
            $ffi->tidyOptSetBool($doc, $optIds['show-warnings'], 0);
            $ffi->tidyOptSetInt($doc, $optIds['show-errors'], 0);

            $inbuf = $ffi->new('TidyBuffer');
            $ffi->tidyBufInit(FFI::addr($inbuf));
            $inbufInit = true;
            $input = $ffi->new('char[' . $len . ']');
            FFI::memcpy($input, $wrapped, $len);
            $ffi->tidyBufAppend(FFI::addr($inbuf), $input, $len);
            $ffi->tidyParseBuffer($doc, FFI::addr($inbuf));

            $save1 = $ffi->new('TidyBuffer');
            $save2 = $ffi->new('TidyBuffer');
            $ffi->tidyBufInit(FFI::addr($save1));
            $save1Init = true;
            $ffi->tidyBufInit(FFI::addr($save2));
            $save2Init = true;
            // The two saves mirror ext/tidy's update-properties pass and the
            // later cast to string. In particular there is deliberately no
            // tidyCleanAndRepair call; the CLI performs one and is not the
            // live oracle.
            $ffi->tidySaveBuffer($doc, FFI::addr($save1));
            $ffi->tidySaveBuffer($doc, FFI::addr($save2));
            $cleaned = ($save2->size > 0 && !FFI::isNull($save2->bp))
                ? FFI::string($save2->bp, $save2->size)
                : '';
        } catch (Throwable $e) {
            return $code;
        } finally {
            if ($inbufInit) {
                $ffi->tidyBufFree(FFI::addr($inbuf));
            }
            if ($save1Init) {
                $ffi->tidyBufFree(FFI::addr($save1));
            }
            if ($save2Init) {
                $ffi->tidyBufFree(FFI::addr($save2));
            }
            if ($doc !== null) {
                $ffi->tidyRelease($doc);
            }
        }

        if (!is_string($cleaned) || strpos($cleaned, '<!--wrapdelimiter-->') === false) {
            return $code;
        }
        $parts = explode('<!--wrapdelimiter-->', $cleaned);
        $out = $parts[1];
        $out = str_replace(array('<body>', '</body>'), '', $out);
        return trim($out);
    }

    /**
     * Whether a rendered TOC title still carries whitespace that live's
     * purifyHtml pass would collapse. Toc titles are produced at render time
     * from an attribute, so Tighten's residual-text whitespace fold never
     * reaches them.
     */
    public static function outputHasUnpurifiedTocTitleWhitespace($html)
    {
        if (strpos($html, 'id="toc"') === false) {
            return false;
        }
        if (! preg_match_all('/<div id="toc"(?:\s[^>]*)?>\s*<div id="toc-action-bar">.*?<\/div>\s*<div class="title">(.*?)<\/div>/s', $html, $matches)) {
            return false;
        }
        foreach ($matches[1] as $title) {
            if (trim(preg_replace('/\s+/', ' ', $title)) !== $title) {
                return true;
            }
        }
        return false;
    }

    /**
     * Whether any span element is still open at a paragraph end. Span-like
     * inline constructs can pair across a blank line in Stage 1; live's
     * purifyHtml repair closes and reopens the span in the separate
     * paragraphs instead of emitting crossing tags.
     */
    public static function outputHasSpanParagraphCrossing($html)
    {
        if (stripos($html, '<span') === false || stripos($html, '</p') === false) {
            return false;
        }
        if (! preg_match_all('/<(\/?)(span|p)\b([^>]*)>/i', $html, $matches, PREG_SET_ORDER)) {
            return false;
        }
        $stack = array();
        foreach ($matches as $m) {
            $closing = $m[1] === '/';
            $tag = strtolower($m[2]);
            if (! $closing) {
                $stack[] = $tag;
                continue;
            }
            if ($tag === 'p') {
                if (in_array('span', $stack, true)) {
                    return true;
                }
                while ($stack) {
                    if (array_pop($stack) === 'p') {
                        break;
                    }
                }
                continue;
            }
            // closing span: pop it when well-formed, otherwise leave the
            // stack intact so a following block boundary still reports the
            // crossing that made it malformed.
            if ($stack && end($stack) === 'span') {
                array_pop($stack);
            }
        }
        return false;
    }

    /**
     * Whether a collapsible is caught in a centered paragraph or list-item
     * boundary that live's purifyHtml pass repairs.
     */
    public static function outputHasCollapsibleStructuralCrossing($html)
    {
        if (preg_match('/<p\b[^>]*style="text-align:\s*center;?"[^>]*>(?:(?!<\/p>).)*<div class="collapsible-block">/s', $html)) {
            return true;
        }
        return strpos($html, '<div class="collapsible-block-content"></li>') !== false;
    }

    /**
     * Whether a paired-token inline element crosses a block-element boundary or
     * another inline element emitted by the pair rules. Well-formed documents are
     * left in the reference frame.
     */
    public static function outputHasInlineCrossing($html)
    {
        if (stripos($html, '<a') === false
            && stripos($html, '<em') === false
            && stripos($html, '<span') === false
            && stripos($html, '<strong') === false
            && stripos($html, '<sub') === false
            && stripos($html, '<sup') === false
            && stripos($html, '<tt') === false) {
            return false;
        }
        $scan = (stripos($html, '<script') !== false || stripos($html, '<style') !== false)
            ? preg_replace('/<(script|style)\b[^>]*>.*?<\/\1\s*>/is', '', $html)
            : $html;
        if (! preg_match_all('/<(\/?)([a-z][a-z0-9]*)\b([^>]*)>/i', $scan, $matches, PREG_SET_ORDER)) {
            return false;
        }
        static $inline = null;
        static $block = null;
        static $void = null;
        if ($inline === null) {
            $inline = array_flip(array(
                'a', 'em', 'span', 'strong', 'sub', 'sup', 'tt'
            ));
            $block = array_flip(array(
                'address', 'article', 'aside', 'blockquote', 'dd', 'details', 'div',
                'dl', 'dt', 'fieldset', 'figcaption', 'figure', 'footer', 'form',
                'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'header', 'li', 'main', 'nav',
                'ol', 'p', 'pre', 'section', 'table', 'tbody', 'td', 'tfoot', 'th',
                'thead', 'tr', 'ul'
            ));
            $void = array_flip(array(
                'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link',
                'meta', 'param', 'source', 'track', 'wbr'
            ));
        }
        $stack = array();
        $openInlineCount = 0;
        $openACount = 0;
        foreach ($matches as $m) {
            $closing = $m[1] === '/';
            $tag = strtolower($m[2]);
            if (isset($void[$tag])) {
                continue;
            }
            $attrs = $m[3];
            if ($attrs !== '' && substr(rtrim($attrs), -1) === '/') {
                continue;
            }
            if (! $closing) {
                if ($tag === 'a' && $openACount > 0) {
                    return true;
                }
                if (isset($block[$tag]) && $openInlineCount > 0) {
                    return true;
                }
                $stack[] = $tag;
                if (isset($inline[$tag])) {
                    $openInlineCount++;
                    if ($tag === 'a') {
                        $openACount++;
                    }
                }
                continue;
            }
            $pos = -1;
            for ($i = count($stack) - 1; $i >= 0; $i--) {
                if ($stack[$i] === $tag) {
                    $pos = $i;
                    break;
                }
            }
            if ($pos < 0) {
                continue;
            }
            if (isset($block[$tag])) {
                for ($i = count($stack) - 1; $i > $pos; $i--) {
                    if (isset($inline[$stack[$i]])) {
                        return true;
                    }
                }
            }
            if (isset($inline[$tag])) {
                for ($i = count($stack) - 1; $i > $pos; $i--) {
                    if (isset($inline[$stack[$i]])) {
                        return true;
                    }
                }
            }
            for ($i = count($stack) - 1; $i >= $pos; $i--) {
                if (isset($inline[$stack[$i]])) {
                    $openInlineCount--;
                    if ($stack[$i] === 'a') {
                        $openACount--;
                    }
                }
            }
            array_splice($stack, $pos);
        }
        return false;
    }

    public static function outputHasAnchorModuleContinuation($html)
    {
        if (strpos($html, 'þmodule') === false) {
            return false;
        }
        return preg_match('/<a\b[^>]*>þmodule.*?þ<\/a><p><a\b/s', $html) === 1;
    }

    public static function outputHasUnknownModuleError($html)
    {
        return strpos($html, '<div class="error-block">[[module <em>') !== false;
    }

    public static function redistributedUnknownModuleErrorAnchor($atag, $content)
    {
        $pos = strpos($content, '<a');
        if ($pos === false) {
            $before = rtrim($content);
            $whitespace = substr($content, strlen($before));
            $rest = '';
        } else {
            $head = substr($content, 0, $pos);
            $before = rtrim($head);
            $whitespace = substr($head, strlen($before));
            $rest = substr($content, $pos);
        }
        return '<div class="error-block">' . $atag . $before . '</a>' . $atag . '</a>' . $whitespace . $rest . '</div>';
    }

    public static function redistributeAnchorAcrossOpaqueConstructs($html)
    {
        $html = preg_replace('/(<a\b[^>]*>)(\s+)(<div class="code">)/', '$3$1$2', $html);
        $html = preg_replace_callback('/(?<atag><a\b[^>]*>)<div class="error-block">(?<first>\[\[module <em>.*?)<\/div><\/a>(?<middle>(?:\s*(?P=atag)<div class="error-block">\[\[module <em>.*?<\/div><\/a>)+)\s*<p>(?P=atag)(?<trail>.*?)<\/a><\/p>/s',
            function ($m) {
                $atag = $m['atag'];
                $middle = preg_replace('/' . preg_quote($atag, '/') . '(<div class="error-block">)/', '$1', $m['middle']);
                $middle = preg_replace('/(<\/div>)<\/a>/', '$1', $middle);
                $out = self::redistributedUnknownModuleErrorAnchor($atag, $m['first']) . $middle;
                if ($m['trail'] !== '') {
                    $out .= '<p>' . $m['trail'] . '</p>';
                }
                return $out;
            }, $html);
        $html = preg_replace_callback('/(?<atag><a\b[^>]*>)<div class="error-block">(\[\[module <em>.*?)<\/div><\/a><p>(?P=atag)(.*?)<\/a><\/p>/s',
            function ($m) {
                $out = self::redistributedUnknownModuleErrorAnchor($m['atag'], $m[2]);
                if ($m[3] !== '') {
                    $out .= '<p>' . $m[3] . '</p>';
                }
                return $out;
            }, $html);
        return preg_replace_callback('/(?<atag><a\b[^>]*>)(þmodule.*?þ)<\/a><p>(?P=atag)(.*?)<\/a><\/p>/s',
            function ($m) {
                $out = $m['atag'] . $m[2] . '</a>';
                if ($m[3] !== '') {
                    $out .= '<p>' . $m[3] . '</p>';
                }
                return $out;
            }, $html);
    }

    public static function outputHasListParagraphCrossing($html)
    {
        if (stripos($html, '<p') === false
            || (stripos($html, '</li') === false && stripos($html, '</ul') === false && stripos($html, '</ol') === false)) {
            return false;
        }
        if (!preg_match_all('/<(\/?)(ul|ol|li|p)\b([^>]*)>/i', $html, $matches, PREG_SET_ORDER)) {
            return false;
        }
        $stack = array();
        foreach ($matches as $m) {
            $closing = $m[1] === '/';
            $tag = strtolower($m[2]);
            if (!$closing) {
                $stack[] = $tag;
                continue;
            }
            if (($tag === 'li' || $tag === 'ul' || $tag === 'ol') && in_array('p', $stack, true)) {
                return true;
            }
            $pos = -1;
            for ($i = count($stack) - 1; $i >= 0; $i--) {
                if ($stack[$i] === $tag) {
                    $pos = $i;
                    break;
                }
            }
            if ($pos >= 0) {
                array_splice($stack, $pos);
            }
        }
        return false;
    }

    /**
     * Whether a definition-list term (<dt>) contains a block-level element
     * (e.g. <ul>, <ol>, <table>, <div>, <blockquote>, <pre>, <h1..6>, <p>,
     * <dl>, <hr>). In XHTML 1.0 Strict, <dt> only permits inline content, so
     * live Wikidot's libtidy purifyHtml pass repairs block-in-<dt> by moving
     * the block element into a <dd> (dropping the empty <dt>).
     */
    /**
     * Whether a list container (<ul>, <ol>, <li>) is unclosed at EOF, leaves
     * an unclosed <li> before a sibling <li>, has a stray list closer, or
     * crosses another container boundary (e.g. [[=]]/[[div]] or [[table]]
     * crossing [[ul]]/[[ol]]/[[li]]). Live Wikidot's libtidy purifyHtml pass
     * repairs these malformed list boundaries.
     */
    public static function outputHasListStructuralCrossing($html)
    {
        if (stripos($html, '<ul') === false
            && stripos($html, '<ol') === false
            && stripos($html, '<li') === false
            && stripos($html, '</ul') === false
            && stripos($html, '</ol') === false
            && stripos($html, '</li') === false) {
            return false;
        }
        $scan = (stripos($html, '<script') !== false || stripos($html, '<style') !== false)
            ? preg_replace('/<(script|style)\b[^>]*>.*?<\/\1\s*>/is', '', $html)
            : $html;
        if (!preg_match_all('/<(\/?)([a-z][a-z0-9]*)\b([^>]*)>/i', $scan, $matches, PREG_SET_ORDER)) {
            return false;
        }
        static $void = null;
        if ($void === null) {
            $void = array_flip(array(
                'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link',
                'meta', 'param', 'source', 'track', 'wbr'
            ));
        }
        $stack = array();
        foreach ($matches as $m) {
            $closing = $m[1] === '/';
            $tag = strtolower($m[2]);
            if (isset($void[$tag])) {
                continue;
            }
            $attrs = $m[3];
            if ($attrs !== '' && substr(rtrim($attrs), -1) === '/') {
                continue;
            }
            if (!$closing) {
                if ($tag === 'li') {
                    for ($i = count($stack) - 1; $i >= 0; $i--) {
                        if ($stack[$i] === 'li') {
                            return true;
                        }
                        if ($stack[$i] === 'ul' || $stack[$i] === 'ol') {
                            break;
                        }
                    }
                }
                $stack[] = $tag;
                continue;
            }
            $pos = -1;
            for ($i = count($stack) - 1; $i >= 0; $i--) {
                if ($stack[$i] === $tag) {
                    $pos = $i;
                    break;
                }
            }
            if ($pos < 0) {
                if ($tag === 'ul' || $tag === 'ol' || $tag === 'li') {
                    return true;
                }
                continue;
            }
            if ($pos !== count($stack) - 1) {
                if ($tag === 'ul' || $tag === 'ol' || $tag === 'li') {
                    return true;
                }
                for ($i = count($stack) - 1; $i > $pos; $i--) {
                    if ($stack[$i] === 'ul' || $stack[$i] === 'ol' || $stack[$i] === 'li') {
                        return true;
                    }
                }
            }
            array_splice($stack, $pos);
        }
        foreach ($stack as $openTag) {
            if ($openTag === 'ul' || $openTag === 'ol' || $openTag === 'li') {
                return true;
            }
        }
        return false;
    }

    public static function outputHasDeflistTermBlock($html)
    {
        if (stripos($html, '<dt') === false) {
            return false;
        }
        $scan = (stripos($html, '<script') !== false || stripos($html, '<style') !== false)
            ? preg_replace('/<(script|style)\b[^>]*>.*?<\/\1\s*>/is', '', $html)
            : $html;
        if (!preg_match_all('/<(\/?)(dt|ul|ol|dl|div|table|blockquote|pre|h[1-6]|hr|p)\b([^>]*)>/i', $scan, $matches, PREG_SET_ORDER)) {
            return false;
        }
        $dtDepth = 0;
        foreach ($matches as $m) {
            $closing = $m[1] === '/';
            $tag = strtolower($m[2]);
            if ($tag === 'dt') {
                if (!$closing) {
                    $dtDepth++;
                } elseif ($dtDepth > 0) {
                    $dtDepth--;
                }
                continue;
            }
            if (!$closing && $dtDepth > 0) {
                return true;
            }
        }
        return false;
    }

    /**
     * Whether the Stage 1 fragment contains an empty inline formatting element
     * without id/name that live Wikidot's libtidy purifyHtml pass trims:
     *   - Empty <strong>, <em>, <tt>, <sup>, <sub> without id/name
     *   - Empty <span style="text-decoration: line-through|underline;"></span>
     *   - Empty <span style="color: ..."></span> (from ##color| ##)
     *   - Empty <span> without id/name as sole content of <dt>, <li>, <td>,
     *     or <blockquote><p>...</p></blockquote>
     *
     * Note: Bare <p></p> and general <span class/style/font-size/pre-wrap>
     * in <p>/<div> remain scoped out because frozen Stage 1 historical
     * verifiers (refcorr28/36/37/49/84/88/93/96/97/99) pin those Stage 1
     * shapes directly.
     */
    public static function outputHasEmptyInlineElement($html)
    {
        if (strpos($html, '></') === false) {
            return false;
        }
        $hasSpanClose = stripos($html, '</span') !== false;
        $hasOtherClose = stripos($html, '</strong') !== false
            || stripos($html, '</em') !== false
            || stripos($html, '</tt') !== false
            || stripos($html, '</sup') !== false
            || stripos($html, '</sub') !== false;
        if (!$hasSpanClose && !$hasOtherClose) {
            return false;
        }
        $scan = (stripos($html, '<script') !== false || stripos($html, '<style') !== false)
            ? preg_replace('/<(script|style)\b[^>]*>.*?<\/\1\s*>/is', '', $html)
            : $html;
        if ($hasOtherClose
            && preg_match_all('/<(strong|em|tt|sup|sub)\b([^>]*)><\/\1>/i', $scan, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                if ($m[2] === '' || !preg_match('/\b(?:id|name)\s*=/i', $m[2])) {
                    return true;
                }
            }
        }
        if (!$hasSpanClose || stripos($scan, '></span') === false) {
            return false;
        }
        if (strpos($scan, '<span style="text-decoration: line-through;"></span>') !== false
            || strpos($scan, '<span style="text-decoration: underline;"></span>') !== false) {
            return true;
        }
        if (strpos($scan, '<span style="color: ') !== false
            && preg_match('/<span style="color: [^"]+"><\/span>/', $scan) === 1) {
            return true;
        }
        if (preg_match_all('/<(dt|li|td)\b[^>]*><span\b([^>]*)><\/span><\/\1>/i', $scan, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                if ($m[2] === '' || !preg_match('/\b(?:id|name)\s*=/i', $m[2])) {
                    return true;
                }
            }
        }
        if (stripos($scan, '<blockquote') !== false
            && preg_match_all('/<blockquote\b[^>]*>\s*<p\b[^>]*><span\b([^>]*)><\/span><\/p>\s*<\/blockquote>/i', $scan, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                if ($m[1] === '' || !preg_match('/\b(?:id|name)\s*=/i', $m[1])) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Whether a blockquote participates in a container crossing rather than
     * nesting cleanly. Inline-scope crossings have their own narrower test
     * above; this scan is for the blockquote/div/alignment class of malformed
     * token assembly, where the first mismatched close is exactly the input
     * live's purifyHtml repair receives.
     */
    public static function outputHasQuoteStructuralCrossing($html)
    {
        if (stripos($html, '<blockquote') === false) {
            return false;
        }
        $scan = (stripos($html, '<script') !== false || stripos($html, '<style') !== false)
            ? preg_replace('/<(script|style)\b[^>]*>.*?<\/\1\s*>/is', '', $html)
            : $html;
        if (! preg_match_all('/<(\/?)([a-z][a-z0-9]*)\b([^>]*)>/i', $scan, $matches, PREG_SET_ORDER)) {
            return false;
        }
        $void = array_flip(array(
            'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link',
            'meta', 'param', 'source', 'track', 'wbr'
        ));
        $stack = array();
        foreach ($matches as $m) {
            $closing = $m[1] === '/';
            $tag = strtolower($m[2]);
            if (isset($void[$tag]) || preg_match('/\/\s*$/', $m[3])) {
                continue;
            }
            if (! $closing) {
                $stack[] = $tag;
                continue;
            }
            $pos = -1;
            for ($i = count($stack) - 1; $i >= 0; $i--) {
                if ($stack[$i] === $tag) {
                    $pos = $i;
                    break;
                }
            }
            if ($pos < 0) {
                continue;
            }
            if ($pos !== count($stack) - 1) {
                $crossed = array_slice($stack, $pos + 1);
                if ($tag === 'blockquote' || in_array('blockquote', $crossed, true)) {
                    return true;
                }
            }
            array_splice($stack, $pos);
        }
        return false;
    }

    /**
     * Whether a blockquote shell has no rendered content. Quote parsing emits
     * the shell before later block rules can vanish their empty contents;
     * live's purifyHtml pass removes the resulting empty shell.
     */
    public static function outputHasEmptyBlockquote($html)
    {
        if (stripos($html, '<blockquote') === false) {
            return false;
        }
        return preg_match('/<blockquote(?:\s[^>]*)?>\s*<\/blockquote>/i', $html) === 1;
    }

    public static function outputHasParagraphBlockCrossing($html)
    {
        if (strpos($html, 'text-align: center') === false || stripos($html, '<p') === false) {
            return false;
        }
        $scan = (stripos($html, '<script') !== false || stripos($html, '<style') !== false)
            ? preg_replace('/<(script|style)\b[^>]*>.*?<\/\1\s*>/is', '', $html)
            : $html;
        if (! preg_match_all('/<(\/?)([a-z][a-z0-9]*)\b([^>]*)>/i', $scan, $matches, PREG_SET_ORDER)) {
            return false;
        }
        $void = array_flip(array(
            'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link',
            'meta', 'param', 'source', 'track', 'wbr'
        ));
        $stack = array();
        foreach ($matches as $m) {
            $closing = $m[1] === '/';
            $tag = strtolower($m[2]);
            if (isset($void[$tag]) || preg_match('/\/\s*$/', $m[3])) {
                continue;
            }
            if (! $closing) {
                if ($tag === 'div' && in_array('p', $stack, true)
                    && strpos($m[3], 'text-align: center') !== false) {
                    return true;
                }
                $stack[] = $tag;
                continue;
            }
            $pos = -1;
            for ($i = count($stack) - 1; $i >= 0; $i--) {
                if ($stack[$i] === $tag) {
                    $pos = $i;
                    break;
                }
            }
            if ($pos >= 0) {
                array_splice($stack, $pos);
            }
        }
        return false;
    }

    /**
     * Single-pass combined check for outputHasInlineCrossing(),
     * outputHasParagraphBlockCrossing(), and outputHasQuoteStructuralCrossing()
     * so needsStage2Purify() runs the HTML tag regex and stack walk at most once.
     */
    private static function outputHasCombinedStructuralCrossing($html)
    {
        if (strpos($html, '<') === false) {
            return false;
        }
        $checkInline = stripos($html, '<span') !== false
            || stripos($html, '<a') !== false
            || stripos($html, '<strong') !== false
            || stripos($html, '<em') !== false
            || stripos($html, '<tt') !== false
            || stripos($html, '<sup') !== false
            || stripos($html, '<sub') !== false;
        $checkPara = strpos($html, 'text-align: center') !== false
            && stripos($html, '<p') !== false;
        $checkQuote = stripos($html, '<blockquote') !== false;
        if (!$checkInline && !$checkPara && !$checkQuote) {
            return false;
        }

        $scan = (stripos($html, '<script') !== false || stripos($html, '<style') !== false)
            ? preg_replace('/<(script|style)\b[^>]*>.*?<\/\1\s*>/is', '', $html)
            : $html;
        if (! preg_match_all('/<(\/?)([a-z][a-z0-9]*)\b([^>]*)>/i', $scan, $matches, PREG_PATTERN_ORDER)) {
            return false;
        }
        static $inline = null;
        static $block = null;
        static $void = null;
        if ($inline === null) {
            $inline = array_flip(array(
                'a', 'em', 'span', 'strong', 'sub', 'sup', 'tt'
            ));
            $block = array_flip(array(
                'address', 'article', 'aside', 'blockquote', 'dd', 'details', 'div',
                'dl', 'dt', 'fieldset', 'figcaption', 'figure', 'footer', 'form',
                'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'header', 'li', 'main', 'nav',
                'ol', 'p', 'pre', 'section', 'table', 'tbody', 'td', 'tfoot', 'th',
                'thead', 'tr', 'ul'
            ));
            $void = array_flip(array(
                'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link',
                'meta', 'param', 'source', 'track', 'wbr'
            ));
        }
        $slashes = $matches[1];
        $tags = $matches[2];
        $attrsList = $matches[3];
        $n = count($tags);
        $stack = array();
        $stackLen = 0;
        $openInlineCount = 0;
        $openACount = 0;
        $openPCount = 0;
        for ($idx = 0; $idx < $n; $idx++) {
            $tag = strtolower($tags[$idx]);
            if (isset($void[$tag])) {
                continue;
            }
            $attrs = $attrsList[$idx];
            if ($attrs !== '' && substr(rtrim($attrs), -1) === '/') {
                continue;
            }
            if ($slashes[$idx] === '') {
                if ($checkInline) {
                    if ($tag === 'a' && $openACount > 0) {
                        return true;
                    }
                    if (isset($block[$tag]) && $openInlineCount > 0) {
                        return true;
                    }
                }
                if ($checkPara && $tag === 'div' && $openPCount > 0
                    && strpos($attrs, 'text-align: center') !== false) {
                    return true;
                }
                $stack[$stackLen++] = $tag;
                if ($checkInline && isset($inline[$tag])) {
                    $openInlineCount++;
                    if ($tag === 'a') {
                        $openACount++;
                    }
                }
                if ($checkPara && $tag === 'p') {
                    $openPCount++;
                }
                continue;
            }
            $pos = -1;
            for ($i = $stackLen - 1; $i >= 0; $i--) {
                if ($stack[$i] === $tag) {
                    $pos = $i;
                    break;
                }
            }
            if ($pos < 0) {
                continue;
            }
            if ($pos !== $stackLen - 1) {
                if ($checkInline && (isset($block[$tag]) || isset($inline[$tag]))) {
                    for ($i = $stackLen - 1; $i > $pos; $i--) {
                        if (isset($inline[$stack[$i]])) {
                            return true;
                        }
                    }
                }
                if ($checkQuote) {
                    if ($tag === 'blockquote') {
                        return true;
                    }
                    for ($i = $stackLen - 1; $i > $pos; $i--) {
                        if ($stack[$i] === 'blockquote') {
                            return true;
                        }
                    }
                }
            }
            for ($i = $stackLen - 1; $i >= $pos; $i--) {
                $popped = $stack[$i];
                if ($checkInline && isset($inline[$popped])) {
                    $openInlineCount--;
                    if ($popped === 'a') {
                        $openACount--;
                    }
                }
                if ($checkPara && $popped === 'p') {
                    $openPCount--;
                }
                unset($stack[$i]);
            }
            $stackLen = $pos;
        }
        return false;
    }
}

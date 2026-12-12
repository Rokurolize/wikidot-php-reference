<?php
/**
 * Stage 2 HTML recovery and libtidy.so.58 FFI purification subsystem
 * extracted from Text_Wiki.
 *
 * Owns anchor redistribution across opaque constructs and live
 * Wikidot's libtidy-backed purifyRecoveredHtml() pipeline. Stage 2 runs
 * unconditionally in Text_Wiki::render(), so no trigger predicates remain.
 */
class Text_Wiki_Internal_Stage2Purifier
{

    /**
     * Stage 2 Tidy purification boundary: applies anchor redistribution across
     * opaque constructs followed by live's libtidy-backed purifyRecoveredHtml().
     *
     * @param string $html Stage 1 raw XHTML fragment.
     * @return string The Stage 2 purified XHTML.
     */
    public static function purifyStage2($html, $emptyPSentinel = null)
    {
        $html = self::redistributeAnchorAcrossOpaqueConstructs($html);
        return self::purifyRecoveredHtml($html, $emptyPSentinel);
    }

    /**
     * Live's purifyHtml: wrap the fragment, run tidy as XHTML with no
     * indent and no wrap, and return the body. The capture extractor
     * strips the page-content text, so the body is trimmed.
     *
     * @param string $code The unrepaired fragment.
     * @return string
     */
    public static function purifyRecoveredHtml($code, $emptyPSentinel = null)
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
        $out = trim($out);
        // REFCORR109 (ak-026) / REFCORR123 (#183): libtidy.so.58 expands HTML5
        // valueless boolean attributes (`playsinline`, `open`) on <iframe> to
        // `attr="attr"`, whereas live Wikidot's older libtidy emits `attr=""`.
        if (stripos($code, '<iframe') !== false) {
            foreach (array('playsinline', 'open') as $boolAttr) {
                if (stripos($code, $boolAttr) !== false
                    && strpos($out, $boolAttr . '="' . $boolAttr . '"') !== false
                    && preg_match('/<iframe\b[^>]*\b' . $boolAttr . '(?:\s*=\s*(?:""|\'\'))?(?=[\s>])/i', $code) === 1
                    && preg_match('/<iframe\b[^>]*\b' . $boolAttr . '\s*=\s*(?:"' . $boolAttr . '"|\'' . $boolAttr . '\')/i', $code) !== 1) {
                    $out = preg_replace_callback('/<iframe\b[^>]*>/i', function ($m) use ($boolAttr) {
                        return str_replace($boolAttr . '="' . $boolAttr . '"', $boolAttr . '=""', $m[0]);
                    }, $out);
                }
            }
        }
        // REFCORR106b (gallery): libtidy.so.58 inserts a space after the
        // lightbox loader </script>; live's purifier emits none (6 bank
        // gallery captures: php always spaced, live never spaced).
        if (strpos($code, 'lightbox-jquery.js"></script>' . "\n" . '<script') !== false) {
            $out = str_replace('lightbox-jquery.js"></script> ' . "\n" . '<script', 'lightbox-jquery.js"></script>' . "\n" . '<script', $out);
        }
        // REFCORR106b (headings): consecutive EMPTY headings concatenate on
        // live (refcorr85 1900-empty-toc-headings); an empty heading before a
        // non-empty one keeps its newline (refcorr38 probe-task31, exact today).
        $out = preg_replace_callback('/<h([1-6])\b[^>]*><\/h\1>\n(?=<h[1-6]\b[^>]*><\/h[1-6]>)/', function ($m) { return substr($m[0], 0, -1); }, $out);
        if ($emptyPSentinel !== null) {
            $out = str_replace($emptyPSentinel, '', $out);
        }
        return $out;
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
        // REFCORR61 / REFCORR191 (#426): Only move a reopened anchor inside
        // <div class="code"> when Stage 1 already split an unscored [[a]]
        // across a preceding </p>; a fresh anchor (e.g. scored [[a_]]) stays
        // before <div class="code"> as libtidy closes it natively on live.
        if (strpos($html, '<div class="code">') !== false && strpos($html, '</a></p>') !== false) {
            if (preg_match_all('/(<\/a><\/p>\s*(?:<p>)?)(<a\b[^>]*>)(\s+)(<div class="code">)/', $html, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
                for ($i = count($matches) - 1; $i >= 0; $i--) {
                    $m = $matches[$i];
                    $closePos = $m[0][1];
                    $atag = $m[2][0];
                    $prefix = substr($html, 0, $closePos);
                    $pOpen = strrpos($prefix, '<p>');
                    $lastAOpen = strrpos($prefix, '<a');
                    if ($pOpen !== false && $lastAOpen !== false && $lastAOpen > $pOpen
                        && substr($prefix, $lastAOpen, strlen($atag)) === $atag) {
                        $replacement = $m[1][0] . $m[4][0] . $atag . $m[3][0];
                        $html = substr_replace($html, $replacement, $closePos, strlen($m[0][0]));
                    }
                }
            }
        }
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


}

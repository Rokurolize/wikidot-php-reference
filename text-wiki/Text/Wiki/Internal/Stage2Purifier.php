<?php
/**
 * Stage 2: live wraps the page text in a document, runs it through Tidy and
 * takes the body back out. Every page goes through it.
 */
class Text_Wiki_Internal_Stage2Purifier
{
    private const LIBRARY = 'libtidy.so.58';

    private const DEFINITIONS = '
typedef unsigned int uint;
typedef unsigned char byte;
typedef struct _TidyBuffer { void* allocator; byte* bp; uint size; uint allocated; uint next; } TidyBuffer;
typedef void* TidyDoc;
TidyDoc tidyCreate(void);
void tidyRelease(TidyDoc tdoc);
int tidySetCharEncoding(TidyDoc tdoc, const char* encnam);
int tidyOptParseValue(TidyDoc tdoc, const char* optnam, const char* val);
void tidyBufInit(TidyBuffer* buf);
void tidyBufFree(TidyBuffer* buf);
void tidyBufAppend(TidyBuffer* buf, const char* vp, uint size);
int tidyParseBuffer(TidyDoc tdoc, TidyBuffer* buf);
int tidySaveBuffer(TidyDoc tdoc, TidyBuffer* buf);
';

    private const OPTIONS = array(
        'indent' => 'no',
        'output-xhtml' => 'yes',
        'wrap' => '0',
        'preserve-entities' => 'yes',
        'show-warnings' => 'no',
        'show-errors' => '0',
    );

    private const HEAD = '<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Strict//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-strict.dtd"><html xmlns="http://www.w3.org/1999/xhtml" xml:lang="en" lang="en">  <head>    <title>Just A Wrapper</title><meta http-equiv="content-type" content="text/html;charset=UTF-8"/>  </head> <!--wrapdelimiter--><body>';
    private const TAIL = ' </body><!--wrapdelimiter--></html>';

    // Boolean attributes that libtidy 5.8 knows and live's older one does not.
    private const NEW_BOOLEANS = '(muted|open|playsinline)';

    /** The library, or false if it cannot be loaded. */
    private static $tidy = null;

    /**
     * @param string $html Stage 1 raw XHTML fragment.
     * @return string The XHTML as saved pages have it, or the fragment itself without Tidy.
     */
    public static function purifyStage2($html)
    {
        if (self::$tidy === null) {
            try {
                self::$tidy = FFI::cdef(self::DEFINITIONS, self::LIBRARY);
            } catch (Throwable $e) {
                self::$tidy = false;
            }
        }
        if (self::$tidy === false) {
            return $html;
        }

        // Under another name they are unknown to 5.8 as well.
        $known = self::renameInIframes('', 'new-', $html);
        $parts = explode('<!--wrapdelimiter-->', self::tidy(self::HEAD . $known . self::TAIL));
        if (!isset($parts[1])) {
            return $html;
        }
        $out = trim(str_replace(array('<body>', '</body>'), '', $parts[1]));
        return self::renameInIframes('new-', '', $out);
    }

    /** Changes the prefix of the NEW_BOOLEANS names, but never text within an attribute value. */
    private static function renameInIframes($from, $to, $html)
    {
        $value = '=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)';
        $name = '/' . $value . '(*SKIP)(*FAIL)|\s\K' . $from . self::NEW_BOOLEANS . '(?=[\s=\/>])/i';
        return preg_replace_callback(
            '/<iframe\b(?:' . $value . '|[^>])*+>/i',
            fn($tag) => preg_replace($name, $to . '$1', $tag[0]),
            $html
        );
    }

    /**
     * Parses and prints a document. There is no tidyCleanAndRepair here, as
     * live does not call it. The tidy command does, so its output differs.
     */
    private static function tidy($document)
    {
        $tidy = self::$tidy;
        $doc = $tidy->tidyCreate();
        $input = $tidy->new('TidyBuffer');
        $output = $tidy->new('TidyBuffer');
        $tidy->tidyBufInit(FFI::addr($input));
        $tidy->tidyBufInit(FFI::addr($output));
        try {
            $tidy->tidySetCharEncoding($doc, 'UTF8');
            foreach (self::OPTIONS as $name => $value) {
                $tidy->tidyOptParseValue($doc, $name, $value);
            }
            $tidy->tidyBufAppend(FFI::addr($input), $document, strlen($document));
            $tidy->tidyParseBuffer($doc, FFI::addr($input));
            $tidy->tidySaveBuffer($doc, FFI::addr($output));
            return $output->size > 0 ? FFI::string($output->bp, $output->size) : '';
        } finally {
            $tidy->tidyBufFree(FFI::addr($input));
            $tidy->tidyBufFree(FFI::addr($output));
            $tidy->tidyRelease($doc);
        }
    }
}

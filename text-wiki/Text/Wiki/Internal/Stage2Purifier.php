<?php
require_once __DIR__ . '/WikidotIframeAttributeHelper.php';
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
int tidySetCharEncoding(TidyDoc tdoc, const char* encnam);
int tidyOptParseValue(TidyDoc tdoc, const char* optnam, const char* val);
int tidyOptSnapshot(TidyDoc tdoc);
int tidyOptResetToSnapshot(TidyDoc tdoc);
void tidyBufInit(TidyBuffer* buf);
void tidyBufAppend(TidyBuffer* buf, const char* vp, uint size);
int tidyParseBuffer(TidyDoc tdoc, TidyBuffer* buf);
int tidyParseString(TidyDoc tdoc, const char* content);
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

    private const HEAD = '<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Strict//EN"><html xmlns="http://www.w3.org/1999/xhtml" xml:lang="en" lang="en">  <head>    <title>Just A Wrapper</title><meta http-equiv="content-type" content="text/html;charset=UTF-8"/>  </head> <!--wrapdelimiter--><body>';
    private const TAIL = ' </body><!--wrapdelimiter--></html>';

    /** The library, or false if it cannot be loaded. */
    private static $tidy = null;

    /** Persistent document and buffers; libtidy resets the parse tree in DocParseStream. */
    private static $document = null;
    private static $input = null;
    private static $output = null;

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
        $known = Text_Wiki_Internal_WikidotIframeAttributeHelper::rename($html, '', 'new-');
        $parts = explode('<!--wrapdelimiter-->', self::tidy(self::HEAD . $known . self::TAIL));
        if (!isset($parts[1])) {
            return $html;
        }
        $out = trim(str_replace(array('<body>', '</body>'), '', $parts[1]));
        return Text_Wiki_Internal_WikidotIframeAttributeHelper::rename($out, 'new-', '');
    }

    /**
     * Parses and prints a document. There is no tidyCleanAndRepair here, as
     * live does not call it. The tidy command does, so its output differs.
     */
    private static function tidy($document)
    {
        $tidy = self::$tidy;
        if (self::$document === null) {
            self::$document = $tidy->tidyCreate();
            self::$input = $tidy->new('TidyBuffer');
            self::$output = $tidy->new('TidyBuffer');
            $tidy->tidyBufInit(FFI::addr(self::$input));
            $tidy->tidyBufInit(FFI::addr(self::$output));
            $tidy->tidySetCharEncoding(self::$document, 'UTF8');
            foreach (self::OPTIONS as $name => $value) {
                $tidy->tidyOptParseValue(self::$document, $name, $value);
            }
            $tidy->tidyOptSnapshot(self::$document);
        }

        $tidy->tidyOptResetToSnapshot(self::$document);
        // Rewind the public buffer cursors without zeroing or reallocating their storage.
        $input = self::$input;
        $output = self::$output;
        $input->size = 0;
        $input->next = 0;
        $output->size = 0;
        $output->next = 0;
        if (strpos($document, "\0") === false) {
            $tidy->tidyParseString(self::$document, $document);
        } else {
            $tidy->tidyBufAppend(FFI::addr($input), $document, strlen($document));
            $tidy->tidyParseBuffer(self::$document, FFI::addr($input));
        }
        $tidy->tidySaveBuffer(self::$document, FFI::addr($output));
        return $output->size > 0 ? FFI::string($output->bp, $output->size) : '';
    }
}

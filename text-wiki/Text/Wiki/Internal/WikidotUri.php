<?php
/**
 * Shared URI percent-encoding and C0 control-byte helpers for Wikidot
 * Text_Wiki parse and XHTML render rules.
 */
class Text_Wiki_Internal_WikidotUri
{
    /**
     * Percent-encode every non-ASCII byte (0x80-0xFF) as uppercase %XX,
     * leaving ASCII bytes, punctuation, and existing percent escapes intact.
     *
     * @param string $value
     * @return string
     */
    public static function encodeNonAscii($value)
    {
        return preg_replace_callback('/[\x80-\xFF]/', function ($m) {
            return sprintf('%%%02X', ord($m[0]));
        }, (string) $value);
    }

    /**
     * Strip live-Wikidot's discarded C0 control-byte class
     * (0x00-0x1F excluding TAB 0x09, LF 0x0A, CR 0x0D, and ESC 0x1B; DEL 0x7F kept).
     *
     * @param string $value
     * @return string
     */
    public static function stripDiscardedC0($value)
    {
        return preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1A\x1C-\x1F]/', '', (string) $value);
    }
}

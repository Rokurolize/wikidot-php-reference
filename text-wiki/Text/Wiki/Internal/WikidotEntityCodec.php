<?php
/**
 * Centralized HTML entity decoding and raw-span escaping for Wikidot raw
 * constructs (@<...>@, @@...@@, and literal form lines).
 *
 * All methods are pure and stateless so there is no cross-document mutable
 * state.
 */
class Text_Wiki_Internal_WikidotEntityCodec {

    /**
     * REFCORR-NEXT (m2 FIX 1). Mirror of ftml's
     * parsing/rule/impls/entity.rs::decode_semicolon_entities(), which live
     * Wikidot applies to @<...>@ bodies: one left-to-right pass; for each
     * '&' the next ';' ends the candidate entity body, and only a body that
     * names a real HTML entity (named or numeric, with the semicolon) is
     * replaced. The decoded text is never re-scanned, so '&amp;gt;' becomes
     * the literal text '&gt;' rather than '>'. Unknown and unterminated
     * entities stay byte-identical. The @@...@@ form does not call this.
     *
     * @param string $s Raw angle-raw body bytes.
     * @return string Decoded body bytes.
     */
    public static function decodeRawEntities($s)
    {
        $offset = 0;
        $start = 0;
        $out = null;
        while (($amp = strpos($s, '&', $offset)) !== false) {
            $semi = strpos($s, ';', $amp + 1);
            if ($semi === false) {
                break;
            }
            // REFCORR99 (#2629): when an unclosed '&' precedes a later '&'
            // before the next ';', advance to the inner '&' instead of
            // skipping past ';' so trailing entities like '&gt&gt;' decode.
            $nextAmp = strpos($s, '&', $amp + 1);
            if ($nextAmp !== false && $nextAmp < $semi) {
                $offset = $nextAmp;
                continue;
            }
            $body = substr($s, $amp + 1, $semi - ($amp + 1));
            $decoded = self::decodeRawEntityBody($body);
            if ($decoded !== null) {
                if ($out === null) {
                    $out = '';
                }
                $out .= substr($s, $start, $amp - $start) . $decoded;
                $start = $semi + 1;
            }
            $offset = $semi + 1;
        }
        if ($out === null) {
            return $s;
        }
        return $out . substr($s, $start);
    }

    /**
     * Decode one semicolon-delimited entity body, or return null when the
     * body is not a real entity. Numeric spellings are restricted to the
     * ftml/live forms: '#' followed by decimal digits, or '#x' followed by
     * hex digits. Named entities use HTML 4.01 (ENT_HTML401, REFCORR88 #2215).
     *
     * @param string $body Candidate entity body between '&' and ';'.
     * @return string|null Decoded UTF-8 bytes or null if not a valid entity.
     */
    public static function decodeRawEntityBody($body)
    {
        if ($body === '') {
            return null;
        }
        // A candidate body cannot itself contain an ampersand: ftml's scan
        // takes the next ';' as the candidate end and rejects such a body,
        // and PHP would otherwise decode a semicolon-less trailing entity
        // (e.g. '&gt&gt;'). Stay on the conservative, witnessed side.
        if (strpos($body, '&') !== false) {
            return null;
        }
        if ($body[0] === '#') {
            $rest = substr($body, 1);
            $hex = (strlen($rest) > 1 && ($rest[0] === 'x' || $rest[0] === 'X'));
            $digits = $hex ? substr($rest, 1) : $rest;
            if ($digits === '') {
                return null;
            }
            if ($hex) {
                if (!ctype_xdigit($digits)) {
                    return null;
                }
                $trimmed = ltrim($digits, '0');
                if (strlen($trimmed) > 6) {
                    return null;
                }
                $cp = ($trimmed === '') ? 0 : intval($trimmed, 16);
            } else {
                if (!ctype_digit($digits)) {
                    return null;
                }
                $trimmed = ltrim($digits, '0');
                if (strlen($trimmed) > 7) {
                    return null;
                }
                $cp = ($trimmed === '') ? 0 : intval($trimmed, 10);
            }
            // REFCORR96 (#2595): live Wikidot leaves zero, C0 controls other than
            // HT/LF/CR (9/10/13), DEL (0x7F), C1 controls (0x80-0x9F), surrogates,
            // out-of-range codepoints, and overflowing spellings literal, while
            // mapping U+FFFE and U+FFFF to U+FFFD.
            if ($cp === 0
                || ($cp < 0x20 && $cp !== 9 && $cp !== 10 && $cp !== 13)
                || ($cp >= 0x7F && $cp <= 0x9F)
                || ($cp >= 0xD800 && $cp <= 0xDFFF)
                || $cp > 0x10FFFF) {
                return null;
            }
            if ($cp === 0xFFFE || $cp === 0xFFFF) {
                return "\xEF\xBF\xBD";
            }
            if ($cp < 0x80) {
                return chr($cp);
            }
            if ($cp < 0x800) {
                return chr(0xC0 | ($cp >> 6)) . chr(0x80 | ($cp & 0x3F));
            }
            if ($cp < 0x10000) {
                return chr(0xE0 | ($cp >> 12)) . chr(0x80 | (($cp >> 6) & 0x3F)) . chr(0x80 | ($cp & 0x3F));
            }
            return chr(0xF0 | ($cp >> 18)) . chr(0x80 | (($cp >> 12) & 0x3F)) . chr(0x80 | (($cp >> 6) & 0x3F)) . chr(0x80 | ($cp & 0x3F));
        }
        $candidate = '&' . $body . ';';
        // REFCORR88 (#2215): live Wikidot decodes HTML 4.01 named entities
        // (ENT_HTML401) rather than HTML5/XML-only entities such as &apos;
        // or &CounterClockwiseContourIntegral;.
        $decoded = html_entity_decode($candidate, ENT_QUOTES | ENT_HTML401, 'UTF-8');
        return ($decoded === $candidate) ? null : $decoded;
    }

    /**
     * Apply Wikidot's raw-span HTML escape table.
     *
     * Spaces become &#32;, NUL becomes a regular space, HTML-significant ASCII
     * characters are escaped, and apostrophes stay literal. When $angle is true
     * (REFCORR-NEXT m2 FIX 1), U+00A0 is additionally serialized as &nbsp;.
     *
     * @param string $s Raw text to escape.
     * @param bool $angle Whether the text originated from an @<...>@ raw span.
     * @return string Escaped HTML text.
     */
    public static function escapeRaw($s, $angle = false)
    {
        $table = array(
            ' ' => '&#32;',
            "\0" => ' ',
            '>' => '&gt;',
            '<' => '&lt;',
            '&' => '&amp;',
            "'" => "'",
            '"' => '&quot;',
        );
        if ($angle) {
            $table["\u{00A0}"] = '&nbsp;';
        }
        $escaped = strtr($s, $table);
        // REFCORR109 (ak-078, ak-079, ak-084): live's purifyHtml strips
        // discarded C0 control bytes (0x01-0x08, 0x0B VT, 0x0C FF, 0x0E-0x1A,
        // 0x1C-0x1F US) inside raw spans while keeping NUL->space above,
        // HT/LF/CR, ESC (0x1B), and DEL (0x7F).
        $escaped = preg_replace('/[\x01-\x08\x0B\x0C\x0E-\x1A\x1C-\x1F]/', '', $escaped);
        if ($angle) {
            // REFCORR99 (#2630): live Wikidot's post-Tidy collapses embedded
            // decoded HT/LF/CR runs inside @<...>@ to a literal ASCII space
            // (distinct from authored spaces, which become &#32; above).
            $escaped = preg_replace('/[\t\n\r]+/', ' ', $escaped);
        }
        return $escaped;
    }
}

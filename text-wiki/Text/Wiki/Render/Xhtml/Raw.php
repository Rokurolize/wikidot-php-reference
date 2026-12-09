<?php
require_once __DIR__ . '/../../Internal/WikidotEntityCodec.php';

// vim: set expandtab tabstop=4 shiftwidth=4 softtabstop=4:
/**
 * Raw rule end renderer for Xhtml
 *
 * R2 Form/Raw/Rawold correction: the live Wikidot @@...@@ renderer wraps the
 * literal body in <span style="white-space: pre-wrap;"> and applies Wikidot's
 * raw-escape table: spaces become &#32;, NUL becomes a regular space, the five
 * HTML-significant ASCII characters are entity-escaped, and apostrophes stay
 * literal (ftml's escape_wikidot_raw in render/html/escape.rs; live probe
 * muse-probe-r2formraw-raw-entities). Original Wikidot's bare htmlspecialchars()
 * emitted neither the wrapper nor the space escaping and escaped apostrophes
 * under PHP 8's ENT_QUOTES default.
 *
 * REFCORR-NEXT (m2 FIX 1): angle-raw (@<...>@) tokens carry 'angle' => true.
 * Their bodies were entity-decoded at parse time; a decoded U+00A0 is
 * serialized as &nbsp; (live canon-hub/art:vasilisa-blud), while the plain
 * @@...@@ form keeps the unchanged escape table.
 */
class Text_Wiki_Render_Xhtml_Raw extends Text_Wiki_Render {

    function token($options)
    {
        // REFCORR5 Batch 6: the composite empty Raw token renders as nothing.
        if ($options['text'] === '') return '';
        // REFCORR96 (#2595): decoded HT/LF/CR-only angle-raw bodies (e.g.
        // @<&#9;>@, @<&#10;>@, @<&#13;>@) render as an empty pre-wrap span
        // on saved live Wikidot rather than emitting raw control bytes.
        if (!empty($options['angle']) && preg_match('/\A[\t\n\r]+\z/', $options['text']) === 1) {
            return '<span style="white-space: pre-wrap;"></span>';
        }
        return '<span style="white-space: pre-wrap;">'
            . Text_Wiki_Internal_WikidotEntityCodec::escapeRaw($options['text'], !empty($options['angle']))
            . '</span>';
    }
}

if (!function_exists('wikidotEscapeRaw')) {
    /**
     * Compatibility wrapper around Text_Wiki_Internal_WikidotEntityCodec::escapeRaw().
     */
    function wikidotEscapeRaw($s, $angle = false) {
        return Text_Wiki_Internal_WikidotEntityCodec::escapeRaw($s, $angle);
    }
}

<?php
require_once __DIR__ . '/../../Internal/WikidotEntityCodec.php';

/**
 * Form rule end renderer for Xhtml (R2 Form/Raw/Rawold corrected).
 *
 * Live Wikidot (probe muse-probe-r2formraw-form-basic et al.) renders a
 * matched [[form]] block as literal source text, one raw-style span per line,
 * not as an interactive form. The interactive submission behavior belongs to
 * the serving layer and is out of scope here. The parse rule stores one token
 * per line, so this renderer emits the same pre-wrap span as the Raw rule.
 */

class Text_Wiki_Render_Xhtml_Form extends Text_Wiki_Render {

    function token($options)
    {
        if (isset($options['blank'])) {
            return '';
        }
        if (isset($options['text'])) {
            $line = Text_Wiki_Internal_WikidotEntityCodec::escapeRaw($options['text']);
            // REFCORR183 (#409): live Form converts every consecutive pair of
            // spaces anywhere on the line (leading, mid-line, or trailing)
            // left-to-right into &nbsp;&#32;, leaving an odd space as &#32;
            // (probes muse-probe-r2formraw-form-basic, -formindent1, w67-s3-min-04/10).
            $line = str_replace('&#32;&#32;', '&nbsp;&#32;', $line);
            return '<span style="white-space: pre-wrap;">'
                . $line
                . '</span>';
        }
        // Kept for compatibility with original Wikidot's begin/field/end token
        // shape; live evidence gives those no observable role on a saved
        // anonymous page view.
        return '';
    }
}

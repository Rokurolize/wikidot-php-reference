<?php
/**
 * Shared horizontal edge-space ([ \t]+) hoisting and empty-atom token helper
 * for inline Wikidot paired tags (Anchor, Span, Size).
 *
 * @category Text
 * @package  Text_Wiki
 */
class Text_Wiki_Internal_WikidotInlineEdgeHelper
{
    protected static $tightenSupportsInvisibleTrim = null;

    /**
     * Checks whether $text ends with a block-marker prefix followed by
     * horizontal whitespace whose trailing space must stay inside the element.
     *
     * @param string $text
     * @param bool   $includeHeadingAndQuote Include Heading (+) and Blockquote (>).
     * @return bool
     */
    public static function hasBlockMarkerEdge($text, $includeHeadingAndQuote = false)
    {
        if (preg_match('/(?:^|\n)[ \t]*[*#]+[ \t]+$/', $text) === 1
            || preg_match('/(?:^|\n):[^\n]* :[ \t]+$/', $text) === 1
            || preg_match('/(?:^|\n)=[ \t]+$/', $text) === 1) {
            return true;
        }
        if ($includeHeadingAndQuote
            && (preg_match('/(?:^|\n)[ \t]*\+{1,6}\*?[ \t]+$/', $text) === 1
                || preg_match('/(?:^|\n)[ \t]*>+[ \t]+$/', $text) === 1)) {
            return true;
        }
        return false;
    }

    /**
     * Splits leading and trailing horizontal whitespace ([ \t]+) from an inline
     * tag body while honoring per-tag block-marker edge preservation and PCRE
     * end-anchor semantics.
     *
     * Options:
     * - 'preserve_block_markers' (string): 'none' (Size), 'span' (Span), or
     *   'anchor' (Anchor). Default 'none'.
     * - 'trail_anchor' (string): 'end_only' (/\z/, Span & Size) or
     *   'pcre_dollar' (/$/, Anchor). Default 'end_only'.
     * - 'allow_strong_edge_strip' (bool): Anchor-specific override that clears
     *   block-marker preservation on bare `** ` without a following `**`.
     *
     * @param string $body
     * @param array  $options
     * @return array Keys: 'lead', 'body', 'trail', 'preserves_block_marker_edge'
     */
    public static function hoistHorizontalEdges($body, $options = array())
    {
        $preserveMode = isset($options['preserve_block_markers'])
            ? $options['preserve_block_markers'] : 'none';
        $trailAnchor = isset($options['trail_anchor'])
            ? $options['trail_anchor'] : 'end_only';

        $leadSpace = '';
        if (preg_match('/\A[ \t]+/', $body, $lm)) {
            $leadSpace = $lm[0];
        }
        $afterLead = ($leadSpace !== '') ? substr($body, strlen($leadSpace)) : $body;

        $preservesBlockMarkerEdge = false;
        if ($preserveMode === 'span') {
            $preservesBlockMarkerEdge = self::hasBlockMarkerEdge($body, false);
        } elseif ($preserveMode === 'anchor') {
            $preservesBlockMarkerEdge = self::hasBlockMarkerEdge($afterLead, true);
            if (!empty($options['allow_strong_edge_strip'])) {
                $preservesBlockMarkerEdge = false;
            }
        }

        $trailSpace = '';
        $inner = $afterLead;
        if (!$preservesBlockMarkerEdge && $afterLead !== '') {
            if ($trailAnchor === 'pcre_dollar') {
                if (preg_match('/[ \t]+$/', $afterLead, $tm)) {
                    $trailSpace = $tm[0];
                    $inner = preg_replace('/[ \t]+$/', '', $afterLead);
                }
            } elseif (preg_match('/[ \t]+\z/', $afterLead, $tm)) {
                $trailSpace = $tm[0];
                $inner = substr($afterLead, 0, -strlen($trailSpace));
            }
        }

        return array(
            'lead' => $leadSpace,
            'body' => $inner,
            'trail' => $trailSpace,
            'preserves_block_marker_edge' => $preservesBlockMarkerEdge,
        );
    }

    /**
     * Emits an invisible empty-atom token preserving line framing while keeping
     * any hoisted horizontal whitespace outside the atom (REFCORR29/30/94).
     * REFCORR138 (#248): when hoisted horizontal whitespace is present, frame
     * it between two empty-atom tokens so enclosing inline delimiters
     * (`**`, `//`, `__`, `--`, `^^`, `,,`) see non-whitespace token edges at
     * both boundaries just as live Wikidot sees `<span> </span>`.
     *
     * @param Text_Wiki $wiki
     * @param string    $rule
     * @param string    $leadSpace
     * @param string    $trailSpace
     * @return string
     */
    public static function emptyAtom($wiki, $rule, $leadSpace = '', $trailSpace = '')
    {
        $space = $leadSpace . $trailSpace;
        if (self::$tightenSupportsInvisibleTrim === null) {
            $tightenPath = __DIR__ . '/../Parse/Default/Tighten.php';
            self::$tightenSupportsInvisibleTrim = is_file($tightenPath)
                && strpos((string)@file_get_contents($tightenPath), 'trimEdgeSpacesThroughInvisible') !== false;
        }
        if ($space !== '' && self::$tightenSupportsInvisibleTrim
            && strpos($wiki->source, "\xEF\xBF\xBD") === false) {
            return $wiki->addToken($rule, array('type' => 'empty', 'ws_pair' => 'start'))
                . $space
                . $wiki->addToken($rule, array('type' => 'empty', 'ws_pair' => 'end'));
        }
        return $wiki->addToken($rule, array('type' => 'empty')) . $space;
    }

    /**
     * REFCORR138 (#248): inside a paired inline formatting element whose body
     * has visible prefix content followed by a trailing whitespace-only
     * Span/Size empty-atom pair (`<empty1>[ \t]+<empty2>`), convert the
     * trailing pair into a zero-content Size span (`<span style="font-size:100%;"> </span>`)
     * so Stage 2 libtidy prunes the empty span while preserving the preceding
     * space inside the inline element (e.g. `**a [[span]] [[/span]]**` ->
     * `<p><strong>a </strong></p>`), matching live Wikidot.
     *
     * @param Text_Wiki $wiki
     * @param string    $body
     * @return string
     */
    public static function preserveTrailingEmptyAtomSpace($wiki, $body)
    {
        $delim = $wiki->delim;
        if ($body === '' || strpos($body, $delim) === false) {
            return $body;
        }
        $dq = preg_quote($delim, '/');
        if (!preg_match('/(' . $dq . '(\d+)' . $dq . ')([ \t]+)(' . $dq . '(\d+)' . $dq . ')\z/', $body, $m)) {
            return $body;
        }
        $t1 = isset($wiki->tokens[(int)$m[2]]) ? $wiki->tokens[(int)$m[2]] : null;
        $t2 = isset($wiki->tokens[(int)$m[5]]) ? $wiki->tokens[(int)$m[5]] : null;
        if ($t1 === null || $t2 === null
            || ($t1[0] !== 'Span' && $t1[0] !== 'Size')
            || ($t2[0] !== 'Span' && $t2[0] !== 'Size')
            || !isset($t1[1]['type']) || $t1[1]['type'] !== 'empty'
            || !isset($t2[1]['type']) || $t2[1]['type'] !== 'empty') {
            return $body;
        }
        $prefix = substr($body, 0, -strlen($m[0]));
        $visiblePrefix = preg_replace('/' . $dq . '\d+' . $dq . '/', '', $prefix);
        if (trim($visiblePrefix) === '') {
            return $body;
        }
        return $prefix
            . $wiki->addToken('Size', array('type' => 'start', 'size' => '100%'))
            . $m[3]
            . $wiki->addToken('Size', array('type' => 'end'));
    }
}

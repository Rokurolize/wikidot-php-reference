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
     *
     * @param Text_Wiki $wiki
     * @param string    $rule
     * @param string    $leadSpace
     * @param string    $trailSpace
     * @return string
     */
    public static function emptyAtom($wiki, $rule, $leadSpace = '', $trailSpace = '')
    {
        return $wiki->addToken($rule, array('type' => 'empty')) . $leadSpace . $trailSpace;
    }
}

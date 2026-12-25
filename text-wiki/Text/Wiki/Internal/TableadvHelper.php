<?php
require_once __DIR__ . '/WikidotAttrNormalizer.php';

/**
 * Additive internal helper for Text_Wiki_Parse_Tableadv.
 *
 * Centralizes advanced-table attribute normalization, allowlisting, and rank
 * ordering plus outer-boundary newline preservation.
 *
 * @category Text
 * @package  Text_Wiki
 */
class Text_Wiki_Internal_TableadvHelper
{
    /**
     * Wikitext safe-attribute allowlist for advanced tables (lower-case names
     * only at this block level; data-* names are allowed separately).
     * aria-* names and align are dropped on live (REFCORR3 C-R45-2, C-R45-3).
     * REFCORR89 (#2297): live strips `headers` and `scope` on [[hcell]]/cells.
     * REFCORR127 (#202): live strips legacy/global HTML attributes (`border`,
     * `bgcolor`, `width`, `height`, `dir`, `lang`, `tabindex`, `name`, `span`,
     * `alt`, `href`, `src`, `value`, etc.), retaining only standard Wikidot
     * attributes (`id`, `class`, `style`, `role`, `type`), `data-*`, and
     * (on cells only) `colspan`/`rowspan`.
     *
     * @var array
     */
    public static $safeAttrs = array(
        'class', 'colspan', 'id', 'role', 'rowspan', 'style', 'type',
    );

    /**
     * Returns true when $key is a safe attribute for Tableadv elements.
     *
     * @param string $key
     * @return bool
     */
    public static function isSafeAttr($key)
    {
        if (strpos($key, 'data-') === 0) {
            return true;
        }
        // REFCORR3 C-R45-2 / C-SUSPECT-LISTTABLE-8: live drops aria-*
        // attributes on advanced tables; no aria- branch here.
        return in_array($key, self::$safeAttrs, true);
    }

    /**
     * Filters, normalizes, and sorts parsed attributes in live Wikidot rank
     * order (WikidotAttrNormalizer::$standardOrder, then data-* in authored
     * order, then remaining safe attributes in authored order).
     *
     * @param array  $parsed Associative array from Text_Wiki_Parse::getAttrs().
     * @param string $owner  'table', 'row', or 'cell'.
     * @return array
     */
    public static function buildAttrs(array $parsed, $owner)
    {
        $attrs = array();
        $normOpts = array('strip_esc_and_del' => true);
        $idOpts = array(
            'delim'                  => '',
            'normalize_controls'     => true,
            'strip_esc_and_del'      => true,
            'leading_ws_after_strip' => true,
        );
        foreach ($parsed as $key => $value) {
            // REFCORR8 C-R5-P3-2 / REFCORR9 C-R5B-P3-2 / REFCORR10 C-R5C-P3-1 / REFCORR384:
            // exact lower-case `data-` prefix folds to lower case and validates
            // against [a-z0-9._:-]; all other keys use ^[a-z][a-z0-9-]*$.
            $isData = (strpos($key, 'data-') === 0);
            if ($isData) {
                $key = strtolower($key);
                if (preg_match('/^data-[a-z0-9._:-]*$/', $key) !== 1) {
                    continue;
                }
            } elseif (preg_match('/^[a-z][a-z0-9-]*$/', $key) !== 1) {
                continue;
            }
            if (!self::isSafeAttr($key) || $key === 'title' || $key === 'hidden') {
                continue;
            }
            if ($owner !== 'cell' && ($key === 'colspan' || $key === 'rowspan')) {
                continue;
            }
            // REFCORR102 (#121) + REFCORR129 (#216): live preserves explicitly
            // authored empty/zero data-* attributes while dropping falsy ('', '0')
            // standard attributes (including id, class, style, role, type,
            // colspan, rowspan).
            if (($value === '' || $value === '0') && !$isData) {
                continue;
            }
            $normalized = $key === 'id'
                ? Text_Wiki_Internal_WikidotAttrNormalizer::isolateId($value, $idOpts)
                : Text_Wiki_Internal_WikidotAttrNormalizer::normalizeValue($value, $normOpts);
            $attrs[$key] = $normalized;
        }
        // REFCORR3 C-R45-1: stable uksort in Wikidot rank order.
        $named = array_flip(Text_Wiki_Internal_WikidotAttrNormalizer::$standardOrder);
        uksort($attrs, function ($a, $b) use ($named) {
            $ra = isset($named[$a]) ? $named[$a] : (strpos($a, 'data-') === 0 ? 5 : 6);
            $rb = isset($named[$b]) ? $named[$b] : (strpos($b, 'data-') === 0 ? 5 : 6);
            return $ra === $rb ? 0 : ($ra < $rb ? -1 : 1);
        });
        return $attrs;
    }

    /**
     * Preserves surrounding newline boundaries on the direct PCRE path to
     * match the linear scanner's boundary-newline treatment.
     *
     * @param string $replacement
     * @param string $full
     * @param string $src
     * @param int    $offset
     * @return string
     */
    public static function applyOuterBoundary($replacement, $full, $src, $offset)
    {
        if ($replacement === $full) {
            return $replacement;
        }
        $n = strlen($src);
        if ($offset > 0 && $src[$offset - 1] === "\n"
            && strncasecmp($replacement, '[[table', 7) !== 0) {
            $replacement = "\n" . $replacement;
        }
        $end = $offset + strlen($full);
        if ($end < $n && $src[$end] === "\n"
            && strcasecmp(substr($replacement, -10), '[[/table]]') !== 0) {
            $replacement .= "\n";
        }
        return $replacement;
    }
}

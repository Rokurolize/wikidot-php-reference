<?php
require_once __DIR__ . '/WikidotUri.php';

/**
 * Shared attribute normalization, u- ID isolation, canonical attribute ordering,
 * and XHTML attribute rendering for Wikidot tags (Anchor, Span, Div, Tableadv,
 * ExplicitListParser).
 *
 * @category Text
 * @package  Text_Wiki
 */
class Text_Wiki_Internal_WikidotAttrNormalizer
{
    /**
     * Canonical standard attribute order emitted by live Wikidot before data-*.
     *
     * @var array
     */
    public static $standardOrder = array('id', 'class', 'style', 'role', 'type');

    /**
     * Normalizes an HTML attribute value according to live Wikidot rules
     * (REFCORR12 / REFCORR13): strips discarded C0 control class D (bytes below
     * 0x20 except TAB 9, LF 10, CR 13, ESC 27; DEL 0x7F is kept by default),
     * collapses runs of ASCII whitespace to a single space, and trims both ends.
     *
     * Options:
     * - 'strip_esc_and_del' (bool): when true (Tableadv, ExplicitListParser),
     *   also strips ESC (0x1B) and DEL (0x7F) in addition to C0 class D.
     *
     * @param string $value
     * @param array  $options
     * @return string
     */
    public static function normalizeValue($value, $options = array())
    {
        $value = Text_Wiki_Internal_WikidotUri::stripDiscardedC0($value);
        if (!empty($options['strip_esc_and_del'])) {
            $value = str_replace(array("\x1B", "\x7F"), '', $value);
        }
        $value = preg_replace('/[ \t\r\n]+/', ' ', $value);
        $value = ltrim($value, ' ');
        return rtrim($value, " \t\n\r\v\f");
    }

    /**
     * Applies live Wikidot user-id isolation (prefixing "u-" unless already
     * prefixed, collapsing ASCII whitespace, preserving Unicode separators).
     *
     * Options:
     * - 'delim' (string|null): token delimiter (default "\xFF").
     * - 'drop_on_delim' (bool): when true (Anchor), returns '' if value contains
     *   the delimiter; when false (Div/Span), returns $value verbatim so render
     *   clears it to id="" with key kept (REFCORR10).
     * - 'normalize_controls' (bool): when true (Anchor, Tableadv,
     *   ExplicitListParser), strips discarded controls via normalizeValue().
     * - 'strip_esc_and_del' (bool): forwarded to normalizeValue() (and to the
     *   leading-whitespace probe when 'leading_ws_after_strip' is true).
     * - 'check_u_prefix_after_normalize' (bool): when true (ExplicitListParser),
     *   checks for an existing "u-" prefix on the normalized value instead of
     *   the raw value.
     * - 'leading_ws_after_strip' (bool): when true (Tableadv), probes for
     *   leading ASCII whitespace after stripping discarded C0 (and ESC/DEL).
     *
     * @param string $value
     * @param array  $options
     * @return string
     */
    public static function isolateId($value, $options = array())
    {
        // REFCORR129 (#216): live uses PHP empty() / falsy check, dropping "0".
        if ($value === '' || $value === '0') {
            return '';
        }
        $delim = isset($options['delim']) ? $options['delim'] : "\xFF";
        $dropOnDelim = !empty($options['drop_on_delim']);
        if ($delim !== '' && strpos($value, $delim) !== false) {
            return $dropOnDelim ? '' : $value;
        }
        if (!empty($options['normalize_controls'])) {
            $norm = self::normalizeValue($value, $options);
            if ($norm === '') {
                return 'u-';
            }
            $prefixTarget = !empty($options['check_u_prefix_after_normalize']) ? $norm : $value;
            if (strpos($prefixTarget, 'u-') === 0) {
                return $norm;
            }
            $wsProbe = $value;
            if (!empty($options['leading_ws_after_strip'])) {
                $wsProbe = Text_Wiki_Internal_WikidotUri::stripDiscardedC0($wsProbe);
                if (!empty($options['strip_esc_and_del'])) {
                    $wsProbe = str_replace(array("\x1B", "\x7F"), '', $wsProbe);
                }
            }
            if (preg_match('/^[ \t\n\r]/', $wsProbe)) {
                return 'u- ' . $norm;
            }
            return 'u-' . $norm;
        }
        $clean = preg_replace('/[\x0B\x0C]/', '', $value);
        $leading = (preg_match('/^[ \t\n\r]/', $clean) === 1);
        $collapsed = preg_replace('/[ \t\n\r]+/', ' ', trim($clean));
        if ($collapsed === '') {
            return 'u-';
        }
        if (strpos($value, 'u-') === 0) {
            return $collapsed;
        }
        return 'u-' . ($leading ? ' ' : '') . $collapsed;
    }

    /**
     * Filters, normalizes, and orders standard Wikidot HTML attributes in
     * canonical emission order: id, class, style, role, type, then data-*
     * (lowercased, in authored first-seen order with last-wins values).
     *
     * Options:
     * - 'keep_empty_data' (bool): retain explicitly empty data-*="" (Span, Anchor)
     *   vs drop when no case-variant was authored non-empty (Div). Default false.
     * - 'delim' (string|null): when non-null (Anchor), drops id on delim and
     *   clears other allowed values containing delim to '' at parse time.
     * - 'normalize_id_controls' (bool): forwarded to isolateId() (Anchor).
     * - 'strip_esc_and_del' (bool): forwarded to normalizeValue() and isolateId().
     * - 'check_u_prefix_after_normalize' (bool): forwarded to isolateId().
     * - 'leading_ws_after_strip' (bool): forwarded to isolateId().
     *
     * @param array $rawAttrs Associative array from Text_Wiki_Parse::getAttrs().
     * @param array $options
     * @return array Normalized attribute map in canonical emission order.
     */
    public static function parseStandardAttrs($rawAttrs, $options = array())
    {
        $keepEmptyData = !empty($options['keep_empty_data']);
        $delim = array_key_exists('delim', $options) ? $options['delim'] : null;
        $normOpts = array();
        if (!empty($options['strip_esc_and_del'])) {
            $normOpts['strip_esc_and_del'] = true;
        }
        $idOpts = array();
        if ($delim !== null) {
            $idOpts['delim'] = $delim;
            $idOpts['drop_on_delim'] = true;
        }
        if (!empty($options['normalize_id_controls'])) {
            $idOpts['normalize_controls'] = true;
        }
        if (!empty($options['strip_esc_and_del'])) {
            $idOpts['strip_esc_and_del'] = true;
        }
        if (!empty($options['check_u_prefix_after_normalize'])) {
            $idOpts['check_u_prefix_after_normalize'] = true;
        }
        if (!empty($options['leading_ws_after_strip'])) {
            $idOpts['leading_ws_after_strip'] = true;
        }

        $fixed = array();
        $dataAttrs = array();
        $authoredValue = array();

        foreach ($rawAttrs as $key => $value) {
            if (!is_string($key)) {
                continue;
            }
            if ($key === 'id') {
                $id = self::isolateId($value, $idOpts);
                if ($id !== '') {
                    $fixed['id'] = $id;
                } else {
                    unset($fixed['id']);
                }
                continue;
            }
            if ($key === 'class' || $key === 'style' || $key === 'role' || $key === 'type') {
                // REFCORR129 (#216): live drops falsy "0" on standard attributes.
                if ($value === '' || $value === '0') {
                    unset($fixed[$key]);
                } elseif ($delim !== null && strpos($value, $delim) !== false) {
                    $fixed[$key] = '';
                } else {
                    $fixed[$key] = self::normalizeValue($value, $normOpts);
                }
                continue;
            }
            if (strpos($key, 'data-') === 0) {
                $lkey = strtolower($key);
                if ($delim !== null && strpos($value, $delim) !== false) {
                    $dataAttrs[$lkey] = '';
                } else {
                    $dataAttrs[$lkey] = self::normalizeValue($value, $normOpts);
                }
                $authoredValue[$lkey] = !empty($authoredValue[$lkey]) || ($value !== '');
                continue;
            }
        }

        $ordered = array();
        foreach (self::$standardOrder as $stdKey) {
            if (array_key_exists($stdKey, $fixed)) {
                $ordered[$stdKey] = $fixed[$stdKey];
            }
        }
        foreach ($dataAttrs as $dkey => $dval) {
            if (!$keepEmptyData && trim($dval) === '' && empty($authoredValue[$dkey])) {
                continue;
            }
            $ordered[$dkey] = $dval;
        }

        return $ordered;
    }

    /**
     * Renders an attribute map as leading-space-prefixed XHTML attributes
     * escaped with ENT_COMPAT UTF-8. When $clearPlaceholder is true (Div/Span),
     * any value carrying a 0xFF token placeholder renders as "" with key kept.
     *
     * @param array $attrs
     * @param bool  $clearPlaceholder
     * @return string
     */
    public static function renderAttrs($attrs, $clearPlaceholder = true)
    {
        $out = '';
        foreach ($attrs as $key => $value) {
            if ($clearPlaceholder && strpos($value, "\xFF") !== false) {
                $value = '';
            }
            $out .= ' ' . $key . '="' . htmlspecialchars($value, ENT_COMPAT, 'UTF-8') . '"';
        }
        return $out;
    }
}

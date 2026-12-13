<?php
/**
 * Pure Wikidot page-name normalization, fragment/hash-route splitting,
 * external-target classification, and link-label resolution helpers for
 * Freelink parsing.
 *
 * Strictly additive internal helper preserving all live-Wikidot REFCORR
 * quirks without altering historical .before-refcorrNN replay files.
 *
 * @category Text
 * @package  Text_Wiki
 */
class Text_Wiki_Internal_WikidotPageName
{
    /**
     * Returns true when a raw triple-bracket target is syntactically invalid
     * on live Wikidot and must be left literal (empty, pipe-led, hash-led per
     * REFCORR85, or multi-hash per C1/C2/REFCORR11).
     *
     * @param string $raw
     * @return bool
     */
    public static function isInvalidRawTarget($raw)
    {
        if ($raw === '' || $raw[0] === '|' || $raw[0] === '#') {
            return true;
        }
        if (strpos($raw, '##') !== false) {
            return true;
        }
        if (substr_count($raw, '#') > 1) {
            return true;
        }
        return false;
    }

    /**
     * Splits a `/#/` hash-route or `#` anchor suffix off a raw freelink target,
     * preserving the pre-route trailing slash in `textRaw` (REFCORR10-HASHROUTE).
     *
     * @param string $raw
     * @return array Keys: 'raw', 'textRaw', 'anchor', 'extra'
     */
    public static function splitTargetFragment($raw)
    {
        $anchor = '';
        $extra = '';
        $textRaw = $raw;
        if (($routePos = strpos($raw, '/#/')) !== false) {
            $textRaw = substr($raw, 0, $routePos + 1);
            list($base, $rest) = explode('/#/', $raw, 2);
            $raw = $base;
            $extra = '#/' . $rest;
        } elseif (($hashPos = strpos($raw, '#')) !== false) {
            $textRaw = substr($raw, 0, $hashPos);
            $anchor = rtrim(substr($raw, $hashPos));
            $raw = substr($raw, 0, $hashPos);
        }
        return array(
            'raw' => $raw,
            'textRaw' => $textRaw,
            'anchor' => $anchor,
            'extra' => $extra,
        );
    }

    /**
     * Returns true when $s starts with a live-recognized external URL scheme.
     *
     * REFCORR126 (#199): live Wikidot matches all 13 external URL schemes
     * (matching Text_Wiki_Parse_Url::$conf['schemes']) case-sensitively
     * (lowercase only).
     *
     * @param string $s
     * @return bool
     */
    public static function isUrl($s)
    {
        $schemes = array(
            'http://', 'https://', 'ftp://', 'gopher://', 'news://',
            'mailto:', 'mms://', 'ssh://', 'git://', 'sftp://',
            'svn://', 'telnet://', 'cvs://',
        );
        foreach ($schemes as $scheme) {
            if (strpos($s, $scheme) === 0) {
                return true;
            }
        }
        return false;
    }

    /**
     * Returns true when $s is a leading-slash absolute path (`/path`).
     *
     * @param string $s
     * @return bool
     */
    public static function isAbsPath($s)
    {
        return isset($s[0]) && $s[0] === '/';
    }

    /**
     * Resolves whether a trimmed freelink target is an external URL or
     * leading-slash absolute path (C5 / REFCORR15 / REFCORR85 / REFCORR94 #2450).
     *
     * @param string $trimmed
     * @param bool   $leadingSpace
     * @return array Keys: 'url' (string|null), 'isAbsPath' (bool)
     */
    public static function resolveExternalUrl($trimmed, $leadingSpace)
    {
        $url = null;
        $isAbsPath = self::isAbsPath($trimmed);
        if (! $leadingSpace && self::isUrl($trimmed)) {
            $url = $trimmed;
        } elseif (! $leadingSpace && $isAbsPath) {
            // REFCORR85: preserve case on leading-slash absolute targets even
            // when colon-bearing; REFCORR94 (#2450): collapse runs of spaces to %20.
            $url = (strpos($trimmed, ' ') !== false)
                ? preg_replace('/ +/', '%20', $trimmed)
                : $trimmed;
        }
        return array(
            'url' => $url,
            'isAbsPath' => $isAbsPath,
        );
    }

    /**
     * Resolves display label text for an external URL or absolute-path freelink
     * (REFCORR94 #2449 preserves trailing `/` before `/#/` when unlabeled).
     *
     * @param string $url
     * @param string $trimmed
     * @param bool   $isAbsPath
     * @param string $extra
     * @param string $labelRaw
     * @return string
     */
    public static function resolveExternalLabel($url, $trimmed, $isAbsPath, $extra, $labelRaw)
    {
        if ($labelRaw === '') {
            return ($isAbsPath ? $trimmed : $url) . ($extra !== '' ? '/' : '');
        }
        return substr($labelRaw, 1);
    }

    /**
     * Strips a leading `_default:` category prefix (with live-tolerated Unicode
     * Cf, White_Space, BOM, `*`, U+001B, and U+2065 leads) BEFORE transliteration.
     *
     * Byte-oriented UTF-8 regex without `/u` preserves the REFCORR8 malformed-UTF-8
     * tail invariant, REFCORR12 Cf+White_Space lead class, and REFCORR13 two-code-point
     * extension (U+001B ESC and U+2065).
     *
     * @param string $slugSource
     * @return string
     */
    public static function stripLeadingDefaultCategory($slugSource)
    {
        if (preg_match('/^(?:[\x09-\x0D]|\x1B|\x20|\x2A|\xC2\x85|\xC2\xA0|\xC2\xAD|\xD8[\x80-\x85]|\xD8\x9C|\xDB\x9D|\xDC\x8F|\xE0\xA2[\x90-\x91]|\xE0\xA3\xA2|\xE1\x9A\x80|\xE1\xA0\x8E|\xE2\x80[\x80-\x8F]|\xE2\x80[\xA8-\xAF]|\xE2\x81[\x9F-\xA4]|\xE2\x81\xA5|\xE2\x81[\xA6-\xAF]|\xE3\x80\x80|\xEF\xBB\xBF|\xEF\xBF[\xB9-\xBB]|\xF0\x91\x82\xBD|\xF0\x91\x83\x8D|\xF0\x93\x90[\xB0-\xBF]|\xF0\x9B\xB2[\xA0-\xA3]|\xF0\x9D\x85[\xB3-\xBA]|\xF3\xA0\x80\x81|\xF3\xA0\x80[\xA0-\xBF]|\xF3\xA0\x81[\x80-\xBF])*_default:/i', $slugSource, $defPrefix)) {
            $slugSource = substr($slugSource, strlen($defPrefix[0]));
        }
        return $slugSource;
    }

    /**
     * Normalizes a raw local freelink target into its Wikidot Unix page name:
     * strips leading `_default:`, transliterates non-ASCII characters via live's
     * table, applies `WDStringUtils::toUnixName()`, and truncates to 60 bytes
     * stripping trailing `-` and `:` (REFCORR94 #2451).
     *
     * @param string $raw
     * @return string
     */
    public static function normalizePageName($raw)
    {
        $slugSource = self::stripLeadingDefaultCategory($raw);
        $strippedDefault = ($slugSource !== $raw);
        if (preg_match('/[^\x00-\x7F]/u', $slugSource)) {
            $slugSource = self::transliterate($slugSource);
        }
        $page = WDStringUtils::toUnixName($slugSource);
        // REFCORR277 (#774): live Wikidot only drops a leading `_default:` prefix
        // when a non-empty normalized slug remains after the colon; otherwise it
        // resolves to `_default` (e.g. `[[[_default:日本語_ページ]]]` -> `/_default`).
        if ($strippedDefault && $page === '') {
            $page = '_default';
        } elseif (!$strippedDefault && strncmp($page, '_default:', 9) === 0) {
            // REFCORR279 (#783): when leading colons/punctuation/non-ASCII before
            // `_default:` are stripped by `toUnixName()`, live Wikidot strips the
            // exposed `_default:` once before 60-byte truncation (collapsing
            // `:_default:_` to `_default`).
            $tail = substr($page, 9);
            $page = ($tail === '' || $tail === '_') ? '_default' : $tail;
        }
        // REFCORR94 (#2451): 60-char unixName truncation also strips a trailing colon.
        if (strlen($page) > 60) {
            $page = rtrim(substr($page, 0, 60), '-:');
        }
        return $page;
    }

    /**
     * Resolves display label text for a local freelink target:
     * - no pipe: strips a non-leading `category:` prefix and trims;
     * - empty pipe (`|`): returns `|` so the renderer falls back to title/slug;
     * - explicit pipe label: strips the leading `|` verbatim.
     *
     * @param string $textRaw
     * @param string $labelRaw
     * @return string
     */
    public static function resolveLocalLabel($textRaw, $labelRaw)
    {
        if ($labelRaw === '') {
            $text = $textRaw;
            // A leading : or / is part of the authored display text on live
            // (e.g. [[[:scp-wiki : system : Recent Changes]]]), so only a
            // category prefix after a real page name is stripped here.
            if ($text !== '' && $text[0] !== ':' && $text[0] !== '/' && strpos($text, ':') !== false) {
                $text = substr($text, strpos($text, ':') + 1);
            }
            return trim($text);
        }
        if (trim($labelRaw) === '|') {
            return '|';
        }
        return substr($labelRaw, 1);
    }

    /**
     * Transliterates non-ASCII characters in a page name using live Wikidot's
     * explicit table; ASCII alphanumerics and structural separators pass through
     * untouched, U+2019 is deleted, and unmapped characters become spaces.
     *
     * @param string $s
     * @return string
     */
    public static function transliterate($s)
    {
        static $map = array(
            // REFCORR-NEXT (m2 FIX 2): live deletes U+2019 during slugification
            // (O5’s -> o5s; independent witnesses isn’t->isnt, David’s->davids),
            // rather than routing it through the unmapped-character -> ' '
            // separator fallback, which produced o5-s. The straight apostrophe
            // U+0027 is ASCII and stays on the pass-through arm, so live's
            // "War is Child's Play" -> war-is-child-s-play is preserved.
            '’' => '',
            'À' => 'a',
            'Á' => 'a',
            'Â' => 'a',
            'Ã' => 'a',
            'Ä' => 'ae',
            'Å' => 'a',
            'Æ' => 'ae',
            'Ç' => 'c',
            'È' => 'e',
            'É' => 'e',
            'Ê' => 'e',
            'Ë' => 'e',
            'Ì' => 'i',
            'Í' => 'i',
            'Î' => 'i',
            'Ï' => 'i',
            'Ð' => 'd',
            'Ñ' => 'n',
            'Ò' => 'o',
            'Ó' => 'o',
            'Ô' => 'o',
            'Õ' => 'o',
            'Ö' => 'oe',
            'Ø' => 'o',
            'Ù' => 'u',
            'Ú' => 'u',
            'Û' => 'u',
            'Ü' => 'ue',
            'Ý' => 'y',
            'Þ' => 't',
            'ß' => 'ss',
            'à' => 'a',
            'á' => 'a',
            'â' => 'a',
            'ã' => 'a',
            'ä' => 'ae',
            'å' => 'a',
            'æ' => 'ae',
            'ç' => 'c',
            'è' => 'e',
            'é' => 'e',
            'ê' => 'e',
            'ë' => 'e',
            'ì' => 'i',
            'í' => 'i',
            'î' => 'i',
            'ï' => 'i',
            'ð' => 'd',
            'ñ' => 'n',
            'ò' => 'o',
            'ó' => 'o',
            'ô' => 'o',
            'õ' => 'o',
            'ö' => 'oe',
            'ø' => 'o',
            'ù' => 'u',
            'ú' => 'u',
            'û' => 'u',
            'ü' => 'ue',
            'ý' => 'y',
            'þ' => 't',
            'ÿ' => 'y',
            'Ā' => 'a',
            'ā' => 'a',
            'Ă' => 'a',
            'ă' => 'a',
            'Ą' => 'a',
            'ą' => 'a',
            'Ć' => 'c',
            'ć' => 'c',
            'Ĉ' => 'c',
            'ĉ' => 'c',
            'Ċ' => 'c',
            'ċ' => 'c',
            'Č' => 'c',
            'č' => 'c',
            'Ď' => 'd',
            'ď' => 'd',
            'Đ' => 'd',
            'đ' => 'd',
            'Ē' => 'e',
            'ē' => 'e',
            'Ĕ' => 'e',
            'ĕ' => 'e',
            'Ė' => 'e',
            'ė' => 'e',
            'Ę' => 'e',
            'ę' => 'e',
            'Ě' => 'e',
            'ě' => 'e',
            'Ĝ' => 'g',
            'ĝ' => 'g',
            'Ğ' => 'g',
            'ğ' => 'g',
            'Ġ' => 'g',
            'ġ' => 'g',
            'Ģ' => 'g',
            'ģ' => 'g',
            'Ĥ' => 'h',
            'ĥ' => 'h',
            'Ħ' => 'h',
            'ħ' => 'h',
            'Ĩ' => 'i',
            'ĩ' => 'i',
            'Ī' => 'i',
            'ī' => 'i',
            'Ĭ' => 'i',
            'ĭ' => 'i',
            'Į' => 'i',
            'į' => 'i',
            'İ' => 'i',
            'ı' => 'i',
            'Ĳ' => 'ij',
            'ĳ' => 'ij',
            'Ĵ' => 'j',
            'ĵ' => 'j',
            'Ķ' => 'k',
            'ķ' => 'k',
            'ĸ' => 'k',
            'Ĺ' => 'l',
            'ĺ' => 'l',
            'Ļ' => 'l',
            'ļ' => 'l',
            'Ľ' => 'l',
            'ľ' => 'l',
            'Ŀ' => 'l',
            'ŀ' => 'l',
            'Ł' => 'l',
            'ł' => 'l',
            'Ń' => 'n',
            'ń' => 'n',
            'Ņ' => 'n',
            'ņ' => 'n',
            'Ň' => 'n',
            'ň' => 'n',
            'ŉ' => 'n',
            'Ŋ' => 'n',
            'ŋ' => 'n',
            'Ō' => 'o',
            'ō' => 'o',
            'Ŏ' => 'o',
            'ŏ' => 'o',
            'Ő' => 'o',
            'ő' => 'o',
            'Œ' => 'oe',
            'œ' => 'oe',
            'Ŕ' => 'r',
            'ŕ' => 'r',
            'Ŗ' => 'r',
            'ŗ' => 'r',
            'Ř' => 'r',
            'ř' => 'r',
            'Ś' => 's',
            'ś' => 's',
            'Ŝ' => 's',
            'ŝ' => 's',
            'Ş' => 's',
            'ş' => 's',
            'Š' => 's',
            'š' => 's',
            'Ţ' => 't',
            'ţ' => 't',
            'Ť' => 't',
            'ť' => 't',
            'Ŧ' => 't',
            'ŧ' => 't',
            'Ũ' => 'u',
            'ũ' => 'u',
            'Ū' => 'u',
            'ū' => 'u',
            'Ŭ' => 'u',
            'ŭ' => 'u',
            'Ů' => 'u',
            'ů' => 'u',
            'Ű' => 'u',
            'ű' => 'u',
            'Ų' => 'u',
            'ų' => 'u',
            'Ŵ' => 'w',
            'ŵ' => 'w',
            'Ŷ' => 'y',
            'ŷ' => 'y',
            'Ÿ' => 'y',
            'Ź' => 'z',
            'ź' => 'z',
            'Ż' => 'z',
            'ż' => 'z',
            'Ž' => 'z',
            'ž' => 'z',
            'ſ' => 'ss',
            'Ƒ' => 'f',
            'ƒ' => 'f',
            'Ș' => 's',
            'ș' => 's',
            'Ț' => 't',
            'ț' => 't',
            'Ά' => 'a',
            'Έ' => 'e',
            'Ή' => 'i',
            'Ί' => 'i',
            'Ό' => 'o',
            'Ύ' => 'y',
            'Ώ' => 'o',
            'ΐ' => 'i',
            'Α' => 'a',
            'Β' => 'v',
            'Γ' => 'g',
            'Δ' => 'd',
            'Ε' => 'e',
            'Ζ' => 'z',
            'Η' => 'i',
            'Θ' => 'th',
            'Ι' => 'i',
            'Κ' => 'k',
            'Λ' => 'l',
            'Μ' => 'm',
            'Ν' => 'n',
            'Ξ' => 'x',
            'Ο' => 'o',
            'Π' => 'p',
            'Ρ' => 'r',
            'Σ' => 's',
            'Τ' => 't',
            'Υ' => 'y',
            'Φ' => 'f',
            'Χ' => 'ch',
            'Ψ' => 'ps',
            'Ω' => 'o',
            'Ϊ' => 'i',
            'Ϋ' => 'y',
            'ά' => 'a',
            'έ' => 'e',
            'ή' => 'i',
            'ί' => 'i',
            'ΰ' => 'y',
            'α' => 'a',
            'β' => 'v',
            'γ' => 'g',
            'δ' => 'd',
            'ε' => 'e',
            'ζ' => 'z',
            'η' => 'i',
            'θ' => 'th',
            'ι' => 'i',
            'κ' => 'k',
            'λ' => 'l',
            'μ' => 'm',
            'ν' => 'n',
            'ξ' => 'x',
            'ο' => 'o',
            'π' => 'p',
            'ρ' => 'r',
            'ς' => 's',
            'σ' => 's',
            'τ' => 't',
            'υ' => 'y',
            'φ' => 'f',
            'χ' => 'ch',
            'ψ' => 'ps',
            'ω' => 'o',
            'ϊ' => 'i',
            'ϋ' => 'y',
            'ό' => 'o',
            'ύ' => 'y',
            'ώ' => 'o',
            'ϴ' => 'th',
            'Ё' => 'e',
            'Ђ' => 'd',
            'Ѓ' => 'g',
            'Є' => 'e',
            'Ѕ' => 'z',
            'І' => 'i',
            'Ї' => 'i',
            'Ј' => 'j',
            'Љ' => 'l',
            'Њ' => 'n',
            'Ћ' => 'c',
            'Ќ' => 'k',
            'Ў' => 'u',
            'Џ' => 'd',
            'А' => 'a',
            'Б' => 'b',
            'В' => 'v',
            'Г' => 'g',
            'Д' => 'd',
            'Е' => 'e',
            'Ж' => 'z',
            'З' => 'z',
            'И' => 'i',
            'Й' => 'j',
            'К' => 'k',
            'Л' => 'l',
            'М' => 'm',
            'Н' => 'n',
            'О' => 'o',
            'П' => 'p',
            'Р' => 'r',
            'С' => 's',
            'Т' => 't',
            'У' => 'u',
            'Ф' => 'f',
            'Х' => 'h',
            'Ц' => 'c',
            'Ч' => 'c',
            'Ш' => 's',
            'Щ' => 's',
            'Ы' => 'y',
            'Э' => 'e',
            'Ю' => 'u',
            'Я' => 'a',
            'а' => 'a',
            'б' => 'b',
            'в' => 'v',
            'г' => 'g',
            'д' => 'd',
            'е' => 'e',
            'ж' => 'z',
            'з' => 'z',
            'и' => 'i',
            'й' => 'j',
            'к' => 'k',
            'л' => 'l',
            'м' => 'm',
            'н' => 'n',
            'о' => 'o',
            'п' => 'p',
            'р' => 'r',
            'с' => 's',
            'т' => 't',
            'у' => 'u',
            'ф' => 'f',
            'х' => 'h',
            'ц' => 'c',
            'ч' => 'c',
            'ш' => 's',
            'щ' => 's',
            'ы' => 'y',
            'э' => 'e',
            'ю' => 'u',
            'я' => 'a',
            'ё' => 'e',
            'ђ' => 'd',
            'ѓ' => 'g',
            'є' => 'e',
            'ѕ' => 'z',
            'і' => 'i',
            'ї' => 'i',
            'ј' => 'j',
            'љ' => 'l',
            'њ' => 'n',
            'ћ' => 'c',
            'ќ' => 'k',
            'ў' => 'u',
            'џ' => 'd',
            'Ѣ' => 'e',
            'ѣ' => 'e',
            'Ѫ' => 'a',
            'ѫ' => 'a',
            'Ѳ' => 'f',
            'ѳ' => 'f',
            'Ѵ' => 'y',
            'ѵ' => 'y',
            'Ґ' => 'g',
            'ґ' => 'g',
            'Ғ' => 'g',
            'ғ' => 'g',
            'Ҕ' => 'g',
            'ҕ' => 'g',
            'Җ' => 'z',
            'җ' => 'z',
            'Қ' => 'k',
            'қ' => 'k',
            'Ҝ' => 'k',
            'ҝ' => 'k',
            'Ҟ' => 'k',
            'ҟ' => 'k',
            'Ҡ' => 'k',
            'ҡ' => 'k',
            'Ң' => 'n',
            'ң' => 'n',
            'Ҥ' => 'n',
            'ҥ' => 'n',
            'Ҧ' => 'p',
            'ҧ' => 'p',
            'Ҩ' => 'o',
            'ҩ' => 'o',
            'Ҫ' => 's',
            'ҫ' => 's',
            'Ҭ' => 't',
            'ҭ' => 't',
            'Ү' => 'u',
            'ү' => 'u',
            'Ұ' => 'u',
            'ұ' => 'u',
            'Ҳ' => 'h',
            'ҳ' => 'h',
            'Ҵ' => 'c',
            'ҵ' => 'c',
            'Ҷ' => 'c',
            'ҷ' => 'c',
            'Ҹ' => 'c',
            'ҹ' => 'c',
            'Һ' => 'h',
            'һ' => 'h',
            'Ҽ' => 'c',
            'ҽ' => 'c',
            'Ҿ' => 'c',
            'ҿ' => 'c',
            'Ӂ' => 'z',
            'ӂ' => 'z',
            'Ӄ' => 'k',
            'ӄ' => 'k',
            'Ӆ' => 'l',
            'ӆ' => 'l',
            'Ӈ' => 'n',
            'ӈ' => 'n',
            'Ӊ' => 'n',
            'ӊ' => 'n',
            'Ӌ' => 'c',
            'ӌ' => 'c',
            'Ӑ' => 'a',
            'ӑ' => 'a',
            'Ӓ' => 'a',
            'ӓ' => 'a',
            'Ӕ' => 'ae',
            'ӕ' => 'ae',
            'Ӗ' => 'e',
            'ӗ' => 'e',
            'Ә' => 'a',
            'ә' => 'a',
            'Ӛ' => 'a',
            'ӛ' => 'a',
            'Ӝ' => 'z',
            'ӝ' => 'z',
            'Ӟ' => 'z',
            'ӟ' => 'z',
            'Ӡ' => 'z',
            'ӡ' => 'z',
            'Ӣ' => 'i',
            'ӣ' => 'i',
            'Ӥ' => 'i',
            'ӥ' => 'i',
            'Ӧ' => 'o',
            'ӧ' => 'o',
            'Ө' => 'o',
            'ө' => 'o',
            'Ӫ' => 'o',
            'ӫ' => 'o',
            'Ӯ' => 'u',
            'ӯ' => 'u',
            'Ӱ' => 'u',
            'ӱ' => 'u',
            'Ӳ' => 'u',
            'ӳ' => 'u',
            'Ӵ' => 'c',
            'ӵ' => 'c',
            'Ӹ' => 'y',
            'ӹ' => 'y',
            'Ԋ' => 'n',
            'ԋ' => 'n',
            'Ԏ' => 't',
            'ԏ' => 't',
            'Ԛ' => 'q',
            'ԛ' => 'q',
            'Ԝ' => 'w',
            'ԝ' => 'w',
            'ẞ' => 'ss',
            'Å' => 'a',
            'K' => 'k',
            // REFCORR277 (#773): Cyrillic hard/soft signs delete to empty string on live Wikidot.
            'ъ' => '',
            'ь' => '',
            'Ъ' => '',
            'Ь' => '',
        );
        $out = '';
        $chars = preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY);
        if ($chars === false) {
            return $s;
        }
        foreach ($chars as $ch) {
            // REFCORR5 Batch 5: ASCII alphanumerics pass through untouched; the
            // table and the separator fallback are for non-ASCII only.
            if (preg_match('/^[A-Za-z0-9]$/D', $ch) ||
                $ch === '#' || $ch === ':' || $ch === '/' || $ch === ' ' || $ch === '_' || $ch === '-') {
                $out .= $ch;
                continue;
            }
            if (isset($map[$ch])) {
                $out .= $map[$ch];
            } else {
                $out .= ' ';
            }
        }
        return $out;
    }
}

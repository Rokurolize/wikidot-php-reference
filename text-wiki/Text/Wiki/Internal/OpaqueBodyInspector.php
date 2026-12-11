<?php
/**
 * Declarative placeholder inspection, restoration, and suppression policies
 * for opaque-body rules (Html, Math, Mathinline).
 *
 * All methods are pure and stateless (constants only, no mutable static state).
 */
class Text_Wiki_Internal_OpaqueBodyInspector {

    /**
     * Rules whose placeholders inside [[html]] are restored back to their
     * original authored source before hashing the stored iframe body
     * (REFCORR95 #2518, REFCORR96 #2567). Earlier Code token delimiters stay
     * intact.
     */
    const HTML_RESTORE_RULES = array('Raw', 'Rawold');

    /**
     * Rules whose placeholders inside [[math]] suppress the equation body to
     * an empty <div class="math-equation"></div> while still advancing the
     * equation counter (REFCORR95 #2516, REFCORR134 #235).
     */
    const MATH_SUPPRESS_RULES = array('Raw', 'Rawold', 'Code', 'Html', 'Iframe', 'Date');

    /**
     * Rules whose placeholders at any depth inside [[$ ... $]] suppress the
     * whole inline formula to "$$" (REFCORR6, REFCORR8, REFCORR85, REFCORR87,
     * REFCORR95 #2520).
     */
    const MATHINLINE_SUPPRESS_RULES = array(
        'Freelink', 'Raw', 'Rawold', 'Newline', 'Image', 'Date', 'Break',
        'Anchor', 'Equationreference', 'Bibcite', 'User', 'Button', 'Footnote',
        'Span', 'Size', 'Iframe', 'File', 'Embed', 'Table',
    );

    /**
     * Recursively restore placeholders whose owning rule is in $allowedRules
     * back to their recorded original source spans, leaving all other
     * placeholders untouched.
     *
     * @param Text_Wiki $wiki Active parser instance.
     * @param string $bytes Body bytes to inspect.
     * @param array $allowedRules Rule names permitted to restore.
     * @param int $maxDepth Maximum recursion depth.
     * @param int $depth Current recursion depth.
     * @return string Body bytes with allowed placeholders restored.
     */
    public static function restoreAllowedSources($wiki, $bytes, array $allowedRules, $maxDepth = 32, $depth = 0)
    {
        if ($depth > $maxDepth || strpos($bytes, $wiki->delim) === false) {
            return $bytes;
        }
        $d = preg_quote($wiki->delim, '/');
        return preg_replace_callback('/' . $d . '(\d+)' . $d . '/', function ($m) use ($wiki, $allowedRules, $maxDepth, $depth) {
            $tid = (int)$m[1];
            if (isset($wiki->tokenSource[$tid])
                && isset($wiki->tokens[$tid][0])
                && in_array($wiki->tokens[$tid][0], $allowedRules, true)) {
                return self::restoreAllowedSources($wiki, $wiki->tokenSource[$tid], $allowedRules, $maxDepth, $depth + 1);
            }
            return $m[0];
        }, $bytes);
    }

    /**
     * Return true if $bytes contains any direct placeholder whose token rule
     * is in $rules.
     *
     * @param Text_Wiki $wiki Active parser instance.
     * @param string $bytes Body bytes to inspect.
     * @param array $rules Rule names that trigger a match.
     * @return bool
     */
    public static function containsAnyRule($wiki, $bytes, array $rules)
    {
        if (strpos($bytes, $wiki->delim) === false) {
            return false;
        }
        $d = preg_quote($wiki->delim, '/');
        if (!preg_match_all('/' . $d . '(\d+)' . $d . '/', $bytes, $ph)) {
            return false;
        }
        foreach ($ph[1] as $tid) {
            $tok = isset($wiki->tokens[(int)$tid]) ? $wiki->tokens[(int)$tid] : null;
            if ($tok !== null && isset($tok[0]) && in_array($tok[0], $rules, true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * One-level option-value fallback for a token whose addToken call did not
     * record a source span (REFCORR6).
     *
     * @param array $token Token tuple [ruleName, options].
     * @return string
     */
    public static function optionReplacement($token)
    {
        $options = isset($token[1]) && is_array($token[1]) ? $token[1] : array();
        if (isset($options['text']) && is_string($options['text'])) {
            return $options['text'];
        }
        if (isset($options['href']) && is_string($options['href'])) {
            return $options['href'];
        }
        return '';
    }

    /**
     * Recursively expand every placeholder in $bytes back to its token's
     * original authored source text, suppressing the whole body if any token
     * at any depth belongs to $suppressRules (REFCORR6).
     *
     * @param Text_Wiki $wiki Active parser instance.
     * @param string $bytes Body bytes to expand.
     * @param array $suppressRules Rule names that suppress the whole body.
     * @param array $seen Visited token IDs for cycle protection.
     * @param int $depth Current recursion depth.
     * @param int $maxDepth Maximum recursion depth.
     * @return array Tuple array(bool $suppressed, string $expandedBytes).
     */
    public static function expandOrSuppress($wiki, $bytes, array $suppressRules, array $seen = array(), $depth = 0, $maxDepth = 64)
    {
        if ($depth > $maxDepth || strpos($bytes, $wiki->delim) === false) {
            return array(false, $bytes);
        }
        $d = preg_quote($wiki->delim, '/');
        if (!preg_match_all('/' . $d . '(\d+)' . $d . '/', $bytes, $ph, PREG_OFFSET_CAPTURE)) {
            return array(false, $bytes);
        }
        $out = '';
        $pos = 0;
        foreach ($ph[0] as $i => $hit) {
            $whole = $hit[0];
            $start = $hit[1];
            if ($start > $pos) {
                $out .= substr($bytes, $pos, $start - $pos);
            }
            $tid = $ph[1][$i][0];
            $token = isset($wiki->tokens[$tid]) ? $wiki->tokens[$tid] : null;
            $name = ($token !== null && isset($token[0])) ? $token[0] : '';
            if (in_array($name, $suppressRules, true)) {
                return array(true, '');
            }
            if ($token === null || isset($seen[$tid])) {
                $out .= $whole;
            } elseif (isset($wiki->tokenSource[$tid])) {
                $next = $seen;
                $next[$tid] = true;
                list($suppressed, $replacement) = self::expandOrSuppress(
                    $wiki,
                    $wiki->tokenSource[$tid],
                    $suppressRules,
                    $next,
                    $depth + 1,
                    $maxDepth
                );
                if ($suppressed) {
                    return array(true, '');
                }
                $out .= $replacement;
            } else {
                $out .= self::optionReplacement($token);
            }
            $pos = $start + strlen($whole);
        }
        $out .= substr($bytes, $pos);
        return array(false, $out);
    }

    /**
     * Collect all token tuples referenced by direct placeholders in $bytes
     * whose rule name equals $ruleName.
     *
     * @param Text_Wiki $wiki Active parser instance.
     * @param string $bytes Body bytes to inspect.
     * @param string $ruleName Target rule name.
     * @return array List of matching token tuples.
     */
    public static function collectTokensByRule($wiki, $bytes, $ruleName)
    {
        $matched = array();
        if (strpos($bytes, $wiki->delim) === false) {
            return $matched;
        }
        $d = preg_quote($wiki->delim, '/');
        if (!preg_match_all('/' . $d . '(\d+)' . $d . '/', $bytes, $ph)) {
            return $matched;
        }
        foreach ($ph[1] as $tid) {
            $tok = isset($wiki->tokens[$tid]) ? $wiki->tokens[$tid] : null;
            if ($tok !== null && isset($tok[0]) && $tok[0] === $ruleName) {
                $matched[] = $tok;
            }
        }
        return $matched;
    }
}

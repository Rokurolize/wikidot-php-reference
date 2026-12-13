<?php

/**
 * Declarative token-classification primitives shared across parse rules.
 *
 * Additive internal helper introduced for Tier 2b Core: preserves 100% of live
 * Wikidot rule-class sets and token predicates without altering external APIs
 * or baseline_tree() replay compatibility.
 *
 * @category Text
 * @package  Text_Wiki
 */
class Text_Wiki_Internal_TokenTraits
{
    /**
     * Divalign rule family (lowercased). Excepted from Paragraph's block-lead
     * skip list because a lead before an alignment block wraps on live Wikidot.
     */
    const DIVALIGN_RULES = array(
        'divalign',
        'divalignleft',
        'divalignright',
        'divaligncenter',
        'divalignjustify',
    );

    /**
     * Skip-listed rules (lowercased) that do NOT qualify as a block opener for
     * Paragraph's empty-lead block-lead check (REFCORR17/REFCORR18).
     */
    const EMPTY_LEAD_EXCLUDED_SKIP_RULES = array(
        'image',
        'separator',
    );

    /**
     * Container rules (lowercased) that pair with a direct named anchor lead
     * in Paragraph::runHasDirectNamedAnchorContainerLead().
     */
    const NAMED_ANCHOR_CONTAINER_RULES = array(
        'collapsible',
        'div',
    );

    /**
     * Block rules (canonical case) tracked for nesting depth and segment starts
     * inside explicit [[ul]]/[[ol]]/[[li]] bodies.
     */
    const EXPLICIT_LIST_BLOCK_RULES = array(
        'Bibliography',
        'Blockquote',
        'Center',
        'Clearfloat',
        'Code',
        'Collapsible',
        'Deflist',
        'Div',
        'Divalign',
        'Footnoteblock',
        'Gallery',
        'Heading',
        'Horiz',
        'Html',
        'Iframe',
        'Math',
        'Module',
        'Module654',
        'Note',
        'Table',
        'Tableadv',
        'Tabview',
        'Toc',
    );

    /**
     * Standalone (non-paired) block rules in EXPLICIT_LIST_BLOCK_RULES whose
     * `type` option is absent or holds a non-structural value (e.g. Math
     * environment name or Code syntax language).
     */
    const EXPLICIT_LIST_STANDALONE_BLOCK_RULES = array(
        'Clearfloat',
        'Code',
        'Gallery',
        'Horiz',
        'Html',
        'Iframe',
        'Math',
        'Module',
        'Module654',
    );

    /**
     * Explicit closer allowlist (canonical case) for List::explicitBodyEndsWithBlock().
     * REFCORR94 (#2456): [[note]], [[=]] (Divalign), and [[collapsible]] as final
     * children of [[li]] still emit a trailing <br /> inside <li> before </li>.
     */
    const EXPLICIT_LIST_CLOSER_ALLOWLIST = array(
        'Blockquote',
        'Center',
        'Deflist',
        'Gallery',
        'Heading',
        'Table',
        'Tableadv',
        'Toc',
    );

    /**
     * List token `type` values that open any list (explicit or native).
     */
    const LIST_START_TYPES = array(
        'explicit_list_start',
        'bullet_list_start',
        'number_list_start',
    );

    /**
     * Inline rules whose leading/trailing spaces are hoisted/ejected in Tighten
     * (REFCORR34).
     */
    const EDGE_SPACE_HOIST_RULES = array(
        'Colortext'     => true,
        'Span'          => true,
        'Size'          => true,
        'Anchor'        => true,
        'Strong'        => true,
        'Emphasis'      => true,
        'Underline'     => true,
        'Strikethrough' => true,
        'Tt'            => true,
        'Superscript'   => true,
        'Subscript'     => true,
    );

    /**
     * Return Paragraph's block-lead skip list with the divalign family removed.
     *
     * @param array $skip Configured skip list (lowercased rule names).
     * @return array
     */
    public static function blockLeadSkipRules(array $skip)
    {
        return array_diff($skip, self::DIVALIGN_RULES);
    }

    /**
     * Extract the options array of a token, or an empty array if absent.
     *
     * @param mixed $tok
     * @return array
     */
    public static function tokenOpts($tok)
    {
        return (is_array($tok) && isset($tok[1]) && is_array($tok[1]))
            ? $tok[1]
            : array();
    }

    /**
     * Extract the string `type` option of a token, or '' if absent.
     *
     * @param mixed $tok
     * @return string
     */
    public static function tokenType($tok)
    {
        return (is_array($tok) && isset($tok[1]['type']))
            ? $tok[1]['type']
            : '';
    }

    /**
     * Whether a token type represents a span opener (`start`, `start-*`, or `*_start`).
     *
     * @param string $type
     * @return bool
     */
    public static function isStartType($type)
    {
        return $type === 'start'
            || substr($type, 0, 6) === 'start-'
            || substr($type, -6) === '_start';
    }

    /**
     * Whether a token type represents a span opener (`start`, `start-*`, `*_start`)
     * or a type-absent standalone block token (`''`).
     *
     * @param string $type
     * @return bool
     */
    public static function isStandaloneOrStartType($type)
    {
        return $type === 'start'
            || substr($type, 0, 6) === 'start-'
            || substr($type, -6) === '_start'
            || $type === '';
    }

    /**
     * Whether a token type represents a span closer (`end` or `*_end`).
     *
     * @param string $type
     * @return bool
     */
    public static function isEndType($type)
    {
        return $type === 'end' || substr($type, -4) === '_end';
    }

    /**
     * Whether a token is a Comment token.
     *
     * @param mixed $tok
     * @return bool
     */
    public static function isCommentToken($tok)
    {
        return is_array($tok) && isset($tok[0]) && $tok[0] === 'Comment';
    }

    /**
     * Whether a token is a strictly empty Raw token (`text === ''`).
     *
     * @param mixed $tok
     * @return bool
     */
    public static function isEmptyRawToken($tok)
    {
        return is_array($tok)
            && isset($tok[0])
            && $tok[0] === 'Raw'
            && isset($tok[1]['text'])
            && $tok[1]['text'] === '';
    }

    /**
     * Whether a token is a Rawold token that renders empty (e.g. ``@@x@@``
     * where an embedded token placeholder's 0xFF delimiter makes UTF-8
     * htmlspecialchars return '').
     *
     * @param mixed $tok
     * @return bool
     */
    public static function isEmptyRawoldToken($tok)
    {
        return is_array($tok)
            && isset($tok[0])
            && $tok[0] === 'Rawold'
            && (!isset($tok[1]['text']) || htmlspecialchars($tok[1]['text'], ENT_COMPAT, 'UTF-8') === '');
    }

    /**
     * Whether a token is a Raw token with missing or whitespace-only text.
     *
     * @param mixed $tok
     * @return bool
     */
    public static function isWhitespaceRawToken($tok)
    {
        return is_array($tok)
            && isset($tok[0])
            && strtolower($tok[0]) === 'raw'
            && (!isset($tok[1]['text']) || trim($tok[1]['text']) === '');
    }

    /**
     * Whether a token is a trivia token (Comment or strictly empty Raw).
     *
     * @param mixed $tok
     * @return bool
     */
    public static function isTriviaToken($tok)
    {
        return self::isCommentToken($tok) || self::isEmptyRawToken($tok);
    }

    /**
     * Whether a token is an empty inline atom suppressed in REFCORR88
     * (empty Size/Span atom or empty angle-raw `@<>@`).
     *
     * @param mixed $tok
     * @return bool
     */
    public static function isEmptyInlineAtomToken($tok)
    {
        if (!is_array($tok) || !isset($tok[0])) {
            return false;
        }
        $opts = self::tokenOpts($tok);
        if (($tok[0] === 'Size' || $tok[0] === 'Span')
            && isset($opts['type']) && $opts['type'] === 'empty') {
            return true;
        }
        if ($tok[0] === 'Raw' && !empty($opts['angle'])
            && isset($opts['text']) && $opts['text'] === '') {
            return true;
        }
        return false;
    }

    /**
     * Whether a token is known to render zero bytes directly (Tighten REFCORR84).
     *
     * @param mixed $tok
     * @return bool
     */
    public static function isDirectInvisibleToken($tok)
    {
        if (!is_array($tok) || !isset($tok[0])) {
            return false;
        }
        if (self::isTriviaToken($tok)) {
            return true;
        }
        $opts = self::tokenOpts($tok);
        if ($tok[0] === 'Div' && !empty($opts['vanished'])) {
            return true;
        }
        if (($tok[0] === 'Span' || $tok[0] === 'Size')
            && isset($opts['type']) && $opts['type'] === 'empty') {
            return true;
        }
        if ($tok[0] === 'Paragraph' && !empty($opts['divalign_shell'])) {
            return true;
        }
        return false;
    }

    /**
     * Whether a rule participates in Tighten's edge-space hoisting/ejection.
     *
     * @param string $rule
     * @return bool
     */
    public static function isEdgeSpaceHoistRule($rule)
    {
        return isset(self::EDGE_SPACE_HOIST_RULES[$rule]);
    }

    /**
     * Whether a token should hoist a trailing space immediately after its opener.
     *
     * @param mixed $tok
     * @return bool
     */
    public static function shouldHoistLeadingEdgeSpace($tok)
    {
        if (!is_array($tok) || !isset($tok[0]) || !self::isEdgeSpaceHoistRule($tok[0])) {
            return false;
        }
        return self::tokenType($tok) === 'start'
            && ($tok[0] !== 'Anchor' || !empty($tok[1]['edge_lead']));
    }

    /**
     * Whether a token should eject a leading space immediately before its closer.
     *
     * @param mixed $tok
     * @return bool
     */
    public static function shouldEjectTrailingEdgeSpace($tok)
    {
        if (!is_array($tok) || !isset($tok[0]) || !self::isEdgeSpaceHoistRule($tok[0])) {
            return false;
        }
        return self::tokenType($tok) === 'end'
            && ($tok[0] !== 'Anchor' || !empty($tok[1]['edge_trail']))
            && empty($tok[1]['preserve_trailing_edge']);
    }

    /**
     * Whether a token is an explicit-list tracked block rule.
     *
     * @param mixed $tok
     * @return bool
     */
    public static function isExplicitListBlockRule($tok)
    {
        return is_array($tok) && isset($tok[0])
            && in_array($tok[0], self::EXPLICIT_LIST_BLOCK_RULES, true);
    }

    /**
     * Whether a token is a standalone (non-paired) explicit-list block rule.
     *
     * @param mixed $tok
     * @return bool
     */
    public static function isExplicitListStandaloneBlockRule($tok)
    {
        return is_array($tok) && isset($tok[0])
            && in_array($tok[0], self::EXPLICIT_LIST_STANDALONE_BLOCK_RULES, true);
    }

    /**
     * Whether a token is an explicit-list block closer in the REFCORR94 allowlist.
     *
     * @param mixed $tok
     * @return bool
     */
    public static function isExplicitListCloserToken($tok)
    {
        return is_array($tok) && isset($tok[0])
            && self::tokenType($tok) === 'end'
            && in_array($tok[0], self::EXPLICIT_LIST_CLOSER_ALLOWLIST, true);
    }

    /**
     * Whether a token is an attributeless Div container (plain or scored)
     * eligible for invisible-only suppression in Tighten (REFCORR84 /
     * REFCORR101 #95: live Wikidot's libtidy drop-empty-elements removes any
     * attributeless <div></div> regardless of whether it came from [[div]] or [[div_]]).
     *
     * @param mixed $tok
     * @return bool
     */
    public static function isInvisibleDivContainer($tok)
    {
        return is_array($tok) && isset($tok[1])
            && isset($tok[1]['args']) && $tok[1]['args'] === array();
    }

    /**
     * Whether a token is an attributeless Span container eligible for
     * invisible-only suppression in Tighten.
     *
     * @param mixed $tok
     * @return bool
     */
    public static function isInvisibleSpanContainer($tok)
    {
        return is_array($tok) && isset($tok[1])
            && isset($tok[1]['args']) && $tok[1]['args'] === array();
    }
}

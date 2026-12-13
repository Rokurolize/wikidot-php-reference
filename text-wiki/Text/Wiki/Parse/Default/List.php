<?php

require_once __DIR__ . '/../../Internal/TokenTraits.php';
require_once __DIR__ . '/../../Internal/TokenStream.php';
require_once __DIR__ . '/../../Internal/ExplicitListParser.php';

/**
*
* Parses for bulleted and numbered lists.
*
* @category Text
*
* @package Text_Wiki
*
* @author Paul M. Jones <pmjones@php.net>
*
* @license LGPL
*
* @version $Id$
*
*/

/**
*
* Parses for bulleted and numbered lists.
*
* A line whose first character is '*' or '#' followed by exactly one space
* begins a bullet or numbered item, and each additional leading space before
* that marker opens one more level of nesting. A new marker type at the same
* depth ends the current run and starts a new list, as does a blank line. The
* outermost list must begin at column zero; an indented first line is literal
* text. The outer regex finds a maximal run; process() then turns its lines
* into the token stream consumed by the Xhtml render rule.
*
* R2 List corrections against live Wikidot (legacy Wikidot artifacts): an item
* whose body is empty or whitespace-only is dropped unless a deeper item
* immediately follows it, in which case it survives as an empty list item
* holding the child list; a list whose every item is empty emits no list at
* all. Extra spaces after the marker are not part of the item body. A depth
* skip of more than one level is represented by one inline-style list-item
* wrapper per missing level, matching the live nested-list shape. See
* conformance-refphp/list/list/SECTION.md for the probes and pins.
*
* @category Text
*
* @package Text_Wiki
*
* @author Paul M. Jones <pmjones@php.net>
*
*/

class Text_Wiki_Parse_List extends Text_Wiki_Parse {

    /**
    *
    * The regular expression used to parse the source text and find
    * matches conforming to this rule.  Used by the parse() method.
    *
    * @access public
    *
    * @var string
    *
    * @see parse()
    *
    */

    public $regex = '/^((\*|#) .*\n)(?!\2 |(?: {1,}((?:\*|#) |\n)))/Usm';

    /**
    *
    * Generates a replacement for the matched text.  Token options are:
    *
    * 'type' =>
    *     'bullet_list_start' : the start of a bullet list
    *     'bullet_list_end'   : the end of a bullet list
    *     'number_start'      : the start of a number list
    *     'number_end'        : the end of a number list
    *     'sublist_start'     : an inline wrapper for a skipped depth level
    *     'sublist_end'       : the end of that wrapper
    *     'item_start'        : the start of item text
    *     'item_end'          : the end of item text
    *
    * 'level' => the zero-based nesting depth.
    *
    * 'count' => the item number at this depth.
    *
    * 'in_sublist' => whether a list or its close sits inside a wrapper.
    *
    * 'tail' => whether a list's last child was an item or a sublist wrapper.
    *
    * @access public
    *
    * @param array &$matches The array of matches from parse().
    *
    * @return A series of text and delimited tokens marking the different
    * list text and list elements.
    *
    */

    function process($matches)
    {
        // the replacement text we will return
        $return = '';

        // collect this run's item lines before deciding which survive
        $raw = array();
        preg_match_all(
            '=^( {0,})(\*|#) (.*)$=Ums',
            $matches[1],
            $list,
            PREG_SET_ORDER
        );
        foreach ($list as $val) {
            $raw[] = array(
                'depth' => strlen($val[1]),
                'type' => ($val[2] == '*') ? 'bullet' : 'number',
                'body' => ltrim($val[3], " \t"),
            );
        }

        $items = $raw;
        if (count($items) === 0) {
            return "\n\n";
        }

        // the stack holds one entry per open list, with the type of that
        // list and whether its most recent child was a sublist wrapper
        $stack = array();
        $itemcount = array();

        // close one level; a sublist tail closes its wrapper before the list
        $closeLevel = function ($level) use (&$return, &$stack) {
            $entry = $stack[$level];
            if ($entry['tail'] === 'sublist') {
                $return .= $this->wiki->addToken(
                    $this->rule,
                    array('type' => 'sublist_end', 'level' => $level)
                );
            }
            $return .= $this->wiki->addToken(
                $this->rule,
                array(
                    'type' => $entry['type'] . '_list_end',
                    'level' => $level,
                    'in_sublist' => $entry['in_sublist'],
                    'tail' => $entry['tail'],
                )
            );
            unset($stack[$level]);
        };

        foreach ($items as $item) {
            $depth = $item['depth'];
            $type = $item['type'];

            // open every missing level. The first new list is the child of
            // the current item; each further one is wrapped in an inline
            // list item, which is live's shape for a skipped depth.
            $firstNewLevel = count($stack);
            while ($depth >= count($stack)) {
                $level = count($stack);
                $inSublist = ($level > $firstNewLevel);
                if ($inSublist) {
                    $stack[$level - 1]['tail'] = 'sublist';
                    $return .= $this->wiki->addToken(
                        $this->rule,
                        array('type' => 'sublist_start', 'level' => $level)
                    );
                }
                $stack[$level] = array(
                    'type' => $type,
                    'in_sublist' => $inSublist,
                    'tail' => 'item',
                );
                $return .= $this->wiki->addToken(
                    $this->rule,
                    array(
                        'type' => $type . '_list_start',
                        'level' => $level,
                        'in_sublist' => $inSublist,
                    )
                );
            }

            // unwind to the item's depth
            while (count($stack) > $depth + 1) {
                $level = count($stack) - 1;
                $closeLevel($level);
                unset($itemcount[$level]);
            }

            if (! isset($itemcount[$depth])) {
                $itemcount[$depth] = 0;
            } else {
                $itemcount[$depth]++;
            }

            $return .= $this->wiki->addToken(
                $this->rule,
                array(
                    'type' => $type . '_item_start',
                    'level' => $depth,
                    'count' => $itemcount[$depth],
                    'first' => ($itemcount[$depth] === 0),
                )
            );
            $return .= $item['body'];
            $return .= $this->wiki->addToken(
                $this->rule,
                array(
                    'type' => $type . '_item_end',
                    'level' => $depth,
                    'count' => $itemcount[$depth],
                )
            );
        }

        // close every list still open at the end of the run
        while (count($stack) > 0) {
            $closeLevel(count($stack) - 1);
        }

        return "\n\n" . $return . "\n\n";
    }

    /**
     * Runs line-led list parsing first, then explicit [[ul]]/[[ol]]/[[li]] block parsing.
     */
    function parse()
    {
        $src = $this->wiki->source;
        if (strpos($src, '* ') !== false || strpos($src, '# ') !== false) {
            // REFCORR97 (U1 p08): an indented comment-only line between native
            // list items (replaced by a Comment token in Comment.php) acts as an
            // indented blank line on live, keeping the surrounding items in one
            // list instead of splitting them with an empty <p></p>.
            $delim = $this->wiki->delim;
            if (strpos($src, $delim) !== false) {
                $d = preg_quote($delim, '/');
                $self = $this;
                $this->wiki->source = preg_replace_callback(
                    '/(\n[ ]*[*#] [^\n]*\n)((?:' . $d . '\d+' . $d . '\n)+)(?=[ ]*[*#] )/s',
                    function ($m) use ($self, $delim) {
                        $tids = Text_Wiki_Internal_TokenStream::findAllIds($m[2], $delim);
                        if (!empty($tids)) {
                            foreach ($tids as $tid) {
                                $tok = isset($self->wiki->tokens[$tid]) ? $self->wiki->tokens[$tid] : null;
                                if (!Text_Wiki_Internal_TokenTraits::isCommentToken($tok)) {
                                    return $m[0];
                                }
                            }
                            return $m[1] . "  \n";
                        }
                        return $m[0];
                    },
                    $src
                );
                // REFCORR310 (#906) + REFCORR315 (#922) + REFCORR316 (#926) + REFCORR318 (#931)
                // + REFCORR319 (#933) + REFCORR320 (#936): iteratively collapse both
                // void-block/container and Heading token pairs wrapped inside consecutive
                // or interleaved scored [[a_]] blocks after `* ` / `# `.
                for ($iter = 0; $iter < 32; $iter++) {
                    $prevSrc = $this->wiki->source;
                    $this->wiki->source = preg_replace_callback(
                        '/^([ ]*[*#] [^\n]*' . $d . '(\d+)' . $d . ')\n+(' . $d . '(\d+)' . $d . ')(?:\n+(' . $d . '(\d+)' . $d . ')(\n*\z)?)?/m',
                        function ($m) use ($self) {
                            $aId = (int)$m[2];
                            $bId = (int)$m[4];
                            $aTok = isset($self->wiki->tokens[$aId]) ? $self->wiki->tokens[$aId] : null;
                            $bTok = isset($self->wiki->tokens[$bId]) ? $self->wiki->tokens[$bId] : null;
                            if ($aTok === null || $bTok === null
                                || ($aTok[0] !== 'Anchor' && $aTok[0] !== 'Span')
                                || !isset($aTok[1]['type']) || ($aTok[1]['type'] !== 'end' && $aTok[1]['type'] !== 'scored_tail_end')
                                || empty($aTok[1]['scored'])
                                || !empty($aTok[1]['scored_bq_wrap'])) {
                                return $m[0];
                            }
                            $isVoidBlock = in_array($bTok[0], array('Clearfloat', 'Horiz'), true);
                            $isContainer = in_array($bTok[0], array('Collapsible', 'Div', 'Note'), true)
                                && isset($bTok[1]['type']) && $bTok[1]['type'] === 'start';
                            if (!$isVoidBlock && !$isContainer) {
                                return $m[0];
                            }
                            if ($isVoidBlock && isset($m[5]) && $m[5] !== '') {
                                $cId = (int)$m[6];
                                $cTok = isset($self->wiki->tokens[$cId]) ? $self->wiki->tokens[$cId] : null;
                                if ($cTok !== null
                                    && $cTok[0] === 'Anchor'
                                    && isset($cTok[1]['type']) && $cTok[1]['type'] === 'literal'
                                    && !empty($cTok[1]['scored'])
                                    && !empty($cTok[1]['scored_bq_wrap'])) {
                                    return $m[1] . $m[3] . $m[5];
                                }
                            }
                            $tail = substr($m[0], strlen($m[1]) + strspn(substr($m[0], strlen($m[1])), "\n") + strlen($m[3]));
                            return $m[1] . $m[3] . $tail;
                        },
                        $this->wiki->source
                    );
                    if ($this->wiki->source !== $prevSrc) {
                        continue;
                    }
                    $this->wiki->source = preg_replace_callback(
                        '/^([ ]*[*#] [^\n]*' . $d . '(\d+)' . $d . ')\n+(' . $d . '(\d+)' . $d . '[^\n]*' . $d . '(\d+)' . $d . ')(?:\n+(' . $d . '(\d+)' . $d . ')(\n*\z)?)?/m',
                        function ($m) use ($self, $iter, $delim) {
                            $sTok = isset($self->wiki->tokens[(int)$m[2]]) ? $self->wiki->tokens[(int)$m[2]] : null;
                            $hStart = isset($self->wiki->tokens[(int)$m[4]]) ? $self->wiki->tokens[(int)$m[4]] : null;
                            $hEnd = isset($self->wiki->tokens[(int)$m[5]]) ? $self->wiki->tokens[(int)$m[5]] : null;
                            if ($sTok === null || $hStart === null || $hEnd === null) {
                                return $m[0];
                            }
                            $isScoredWrapStart = ($sTok[0] === 'Anchor' && !empty($sTok[1]['scored'])
                                && !empty($sTok[1]['scored_bq_wrap'])
                                && isset($sTok[1]['type']) && $sTok[1]['type'] === 'start');
                            $isScoredPlainEnd = ((($sTok[0] === 'Anchor' && !empty($sTok[1]['scored'])
                                && empty($sTok[1]['scored_bq_wrap'])
                                && isset($sTok[1]['type']) && $sTok[1]['type'] === 'end'
                                && isset($self->wiki->vars['scored_anchors'][$delim . $m[2] . $delim]))
                                || ($sTok[0] === 'Span' && !empty($sTok[1]['scored'])
                                    && isset($sTok[1]['type']) && $sTok[1]['type'] === 'end')));
                            if (!$isScoredWrapStart && !$isScoredPlainEnd) {
                                return $m[0];
                            }
                            if ($hStart[0] !== 'Heading' || !isset($hStart[1]['type'])
                                || ($hStart[1]['type'] !== 'start' && $hStart[1]['type'] !== 'start-notoc')) {
                                return $m[0];
                            }
                            if ($hEnd[0] !== 'Heading' || !isset($hEnd[1]['type']) || $hEnd[1]['type'] !== 'end') {
                                return $m[0];
                            }
                            $sep = ($isScoredWrapStart && $iter === 0) ? ' ' : '';
                            if (isset($m[6]) && $m[6] !== '') {
                                $eTok = isset($self->wiki->tokens[(int)$m[7]]) ? $self->wiki->tokens[(int)$m[7]] : null;
                                if ($eTok !== null && $eTok[0] === 'Anchor' && !empty($eTok[1]['scored'])
                                    && !empty($eTok[1]['scored_bq_wrap'])
                                    && isset($eTok[1]['type']) && $eTok[1]['type'] === 'end') {
                                    return $m[1] . $sep . $m[3] . $m[6];
                                }
                                $tail = substr($m[0], strlen($m[1]) + strspn(substr($m[0], strlen($m[1])), "\n") + strlen($m[3]));
                                return $m[1] . $sep . $m[3] . $tail;
                            }
                            return $m[1] . $sep . $m[3];
                        },
                        $this->wiki->source
                    );
                    if ($this->wiki->source === $prevSrc) {
                        break;
                    }
                }
                // REFCORR333 (#974): when a scored [[div_]] ends with a native list item
                // and is immediately followed on the next line by another native list
                // (no blank line), attach <Div:end,scored> to the preceding list item so
                // the native list run spans the div closer and Stage 2 libtidy splits the
                // post-div items cleanly (matching live Wikidot).
                $this->wiki->source = preg_replace_callback(
                    '/^([ ]*[*#] [^\n]*)\n(' . $d . '(\d+)' . $d . ')(?=\n[*#] )/m',
                    function ($m) use ($self) {
                        $tok = isset($self->wiki->tokens[(int)$m[3]]) ? $self->wiki->tokens[(int)$m[3]] : null;
                        if ($tok !== null && $tok[0] === 'Div'
                            && isset($tok[1]['type']) && $tok[1]['type'] === 'end'
                            && !empty($tok[1]['scored'])) {
                            return $m[1] . $m[2];
                        }
                        return $m[0];
                    },
                    $this->wiki->source
                );
            }
            parent::parse();
        }
        // REFCORR5 Batch 1: recognition is case-insensitive. An uppercase
        // [[UL]] opener must still enter list mode (it never closes on live).
        if (stripos($this->wiki->source, '[[ul') !== false || stripos($this->wiki->source, '[[ol') !== false) {
            $this->parseExplicitLists();
        }
    }

    /**
     * Parses explicit [[ul]] / [[ol]] / [[li]] list blocks (Gap 2 / M46).
     *
     * Delegates to Text_Wiki_Internal_ExplicitListParser.
     */
    protected function parseExplicitLists()
    {
        $parser = new Text_Wiki_Internal_ExplicitListParser($this->wiki, $this, $this->rule);
        $parser->parse();
    }
}

<?php

require_once __DIR__ . '/../../Internal/WikidotAttrNormalizer.php';
require_once __DIR__ . '/../../Internal/WikidotRecursiveScanner.php';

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
* Extra spaces after the marker are not part of the item body. A depth skip of
* more than one level is represented by one inline-style list-item wrapper per
* missing level. Items and lists that end up empty are removed by Tidy.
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

        $items = array();
        preg_match_all(
            '=^( {0,})(\*|#) (.*)$=Ums',
            $matches[1],
            $list,
            PREG_SET_ORDER
        );
        foreach ($list as $val) {
            $items[] = array(
                'depth' => strlen($val[1]),
                'type' => ($val[2] == '*') ? 'bullet' : 'number',
                'body' => ltrim($val[3], " \t"),
            );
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

    // PHP 8.6 lets trim() take form feeds as well; Wikidot's PHP does not.
    private const SPACE = " \n\r\t\v\0";

    private const EXPLICIT_LIST = array(
        'open_prefix' => '[[',
        'open_regex' => '/\G\[\[(ul|ol)(_)?(?:\s([^\]]+)|\t)?\]\]/i',
        'close_needle' => '[[/',
        'close_regex' => '/\G\[\[\/(?:ul|ol)\]\]/i',
        'lead_regex' => '/\n\s*\z/',
        'tail_regex' => '/\G\n+/',
    );

    private const EXPLICIT_ITEM = array(
        'open_prefix' => '[[li',
        'open_regex' => '/\G\[\[li(?:\s([^\]]+)|\t)?\]\]/i',
        'close_needle' => '[[/li]]',
        'close_regex' => '/\G\[\[\/li\]\]/i',
        'lead_regex' => '/\n\s*\z/',
        'tail_regex' => '/\G\n\s*/',
    );

    /**
     * Parses the lists written with * and #, then those written with [[ul]], [[ol]] and [[li]].
     */
    function parse()
    {
        parent::parse();
        do {
            $source = $this->wiki->source;
            $this->wiki->source = Text_Wiki_Internal_WikidotRecursiveScanner::scanPaired(
                $source, self::EXPLICIT_LIST, array($this, 'explicitList')
            );
        } while ($source !== $this->wiki->source);
    }

    // The items in the body are paired before any inner list is, so an item can start in one list and end in another.
    function explicitList($matches)
    {
        list(, , $body, $open, , $lead, $tail) = $matches;
        $body = Text_Wiki_Internal_WikidotRecursiveScanner::scanPaired($body, self::EXPLICIT_ITEM, array($this, 'explicitItem'));
        $tag = $open[1];
        $start = $this->wiki->addToken($this->rule, array(
            'type' => 'explicit_list_start', 'tag' => $tag, 'attrs' => $this->explicitAttrs($open[3] ?? ''),
        ));
        $end = $this->wiki->addToken($this->rule, array('type' => 'explicit_list_end', 'tag' => $tag));
        if (($open[2] ?? '') === '_') {
            return $start . trim($body, self::SPACE) . $end;
        }
        return $lead . $start . preg_replace('/\A\n\s*|\n\s*\z/', '', $body) . $end . preg_replace('/\A\n/', '', $tail);
    }

    function explicitItem($matches)
    {
        list(, , $body, $open) = $matches;
        return $this->wiki->addToken($this->rule, array('type' => 'explicit_item_start', 'attrs' => $this->explicitAttrs($open[1] ?? '')))
            . ltrim($body, "\n")
            . $this->wiki->addToken($this->rule, array('type' => 'explicit_item_end'));
    }

    private function explicitAttrs($text)
    {
        return trim($text) === '' ? array() : Text_Wiki_Internal_WikidotAttrNormalizer::parseStandardAttrs(
            $this->getAttrs($text),
            array('keep_empty_data' => true, 'delim' => $this->wiki->delim, 'normalize_id_controls' => true,
                'strip_esc_and_del' => true, 'check_u_prefix_after_normalize' => true)
        );
    }
}

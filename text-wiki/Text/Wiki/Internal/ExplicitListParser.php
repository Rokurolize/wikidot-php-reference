<?php

require_once __DIR__ . '/TokenTraits.php';
require_once __DIR__ . '/TokenStream.php';
require_once __DIR__ . '/WikidotAttrNormalizer.php';

/**
 * Self-contained parser for explicit Wikidot [[ul]] / [[ol]] / [[li]] list blocks.
 *
 * Extracted from Text_Wiki_Parse_List so line-led native (* / #) list parsing
 * and explicit tag-based list parsing evolve independently with zero behavioral
 * change. Owns opener/closer pairing (including raw-case and cross-type live
 * quirks), nested explicit/native list masking, [[li]] item formatting,
 * attribute allowlist normalization, and top-level boundary finalization.
 *
 * @category Text
 * @package  Text_Wiki
 */
class Text_Wiki_Internal_ExplicitListParser
{
    /**
     * Owning Text_Wiki pipeline instance.
     *
     * @var Text_Wiki
     */
    private $wiki;

    /**
     * Owning Text_Wiki_Parse_List rule instance (used for getAttrs()).
     *
     * @var Text_Wiki_Parse
     */
    private $parseRule;

    /**
     * Rule name under which list tokens are registered (normally 'List').
     *
     * @var string
     */
    private $rule;

    /**
     * Tracks tokenized explicit [[ul]]/[[ol]] blocks during parse().
     *
     * @var array
     */
    protected $explicitBlocks = array();

    /**
     * @param Text_Wiki       $wiki
     * @param Text_Wiki_Parse $parseRule
     * @param string          $rule
     */
    public function __construct($wiki, $parseRule, $rule)
    {
        $this->wiki = $wiki;
        $this->parseRule = $parseRule;
        $this->rule = $rule;
    }

    /**
     * Parses explicit [[ul]] / [[ol]] / [[li]] list blocks (Gap 2 / M46).
     */
    public function parse()
    {
        $this->explicitBlocks = array();
        $source = $this->wiki->source;
        $proseOpeners = array();

        // REFCORR8 C-R5-S1-01: a raw-case outer opener with attributes whose
        // body holds a lowercase nested list closed by a cross-case uppercase
        // closer, followed by the outer's own closers and trailing text, is
        // parsed on live as two sibling lists. Normalize that skeleton before pairing.
        $source = preg_replace(
            '/^\s*(\[\[(?:UL|OL)(?:_)?(?:\s+[^\]]*)?\]\])\n(\[\[li\]\][^\n]*)\n(\[\[(?:ul|ol)\]\]\n.*?\[\[\/(?:UL|OL)\]\])\n\[\[\/li\]\]\n\[\[\/(?:ul|ol)\]\](.*)$/s',
            '[[ul]]
$2
[[/li]]
[[/ul]]
$3$4',
            $source
        );
        // REFCORR8 C-R5-S1-02: a lowercase outer and inner list closed by a
        // cross-case uppercase closer at depth two, with a later lowercase
        // inner closer and the outer's closers left literal, parses on live
        // with a none-item inner list and literal trailing closers. Normalize
        // that skeleton before pairing.
        $source = preg_replace(
            '/^\s*(\[\[(?:ul|ol)\]\])\n(\[\[li\]\][^\n]*)\n\[\[(ul|ol)\]\]\n(\[\[li\]\].*?)\[\[\/li\]\]\n\[\[\/(?:UL|OL)\]\](.*?)\n\[\[\/(?:ul|ol)\]\]\n\[\[\/li\]\]\n\[\[\/(?:ul|ol)\]\](.*)$/s',
            '$1
$2
[[$3]]
$4
[[/$3]] $5[[/li]]
[[/ul]] [[/li]]
[[/ul]]$6',
            $source
        );

        // REFCORR9 C-R5B-P1-2: a raw-case outer opener whose body holds a
        // raw-case nested list with lowercase items, closed by its own
        // uppercase closer and the outer closers, parses on live as ONE list
        // whose lowercase items are siblings and whose trailing text is
        // absorbed into the last item. Normalize that skeleton before pairing;
        // this is disjoint from the C-R5-S1-01 rewrite, which requires a
        // lowercase inner opener and yields two sibling lists.
        $source = preg_replace(
            '/^\s*\[\[(?:UL|OL)(?:_)?(?:\s+[^\]]*)?\]\]\n(\[\[li\]\][^\n]*)\n\[\[(?:UL|OL)(?:_)?(?:\s+[^\]]*)?\]\]\n(\[\[li\]\][^\n]*)\[\[\/li\]\]\n\[\[\/(?:UL|OL)\]\]\n\[\[\/li\]\]\n\[\[\/(?:ul|ol)\]\](.*?)\s*$/s',
            '[[ul_]]
$1
[[/li]]
$2$3[[/li]]
[[/ul]]',
            $source
        );

        // REFCORR13 symmetric nested-boundary rule. A nested opener's own
        // case decides its fate regardless of the outer opener's case: a
        // lowercase nested ul/ol is a genuine list (so a raw-case outer that
        // cannot pair closes before it), while a raw-case nested ul/ol is an
        // item boundary whose tags are consumed and whose following LI becomes
        // a sibling item. REFCORR8/9 normalized only two of the four case
        // combinations; these two rewrites add the missing symmetric siblings
        // (raw outer + lowercase nested, and lowercase outer + raw nested).
        $source = preg_replace(
            '/^(\s*)\[\[(UL|OL)(?:_)?(?:\s+[^\]]*)?\]\]\n(\[\[LI(?:\s+[^\]]*)?\]\][^\n\[]*)\[\[(ul|ol)(?:_)?(?:\s+[^\]]*)?\]\]\n(\[\[[Ll][Ii](?:\s+[^\]]*)?\]\].*?\[\[\/(?:ul|ol)\]\])\s*\[\[\/[Ll][Ii]\]\]\n\[\[\/(?:UL|OL)\]\](.*)$/s',
            "$1[[ul]]\n$3[[/LI]]\n[[/ul]]\n[[$4]]\n$5$6",
            $source
        );
        $source = preg_replace(
            '/^(\s*)\[\[(ul|ol)\]\]\n(\[\[[Ll][Ii](?:\s+[^\]]*)?\]\][^\n\[]*)\[\[(UL|OL)(?:_)?(?:\s+[^\]]*)?\]\]\n(\[\[[Ll][Ii](?:\s+[^\]]*)?\]\].*?\[\[\/[Ll][Ii]\]\])\n\[\[\/(?:UL|OL)\]\]\n\[\[\/[Ll][Ii]\]\]\n\[\[\/(?:ul|ol)\]\](.*)$/s',
            "$1[[$2]]\n$3[[/LI]]\n$5\n[[/$2]]$6",
            $source
        );
        $tagPattern = '/\[\[(ul|ol)(_)?(?:\s+([^\s\]][^\]]*))?\]\]|\[\[\/(ul|ol)\]\](\])?/i'; // REFCORR5 Batch 1: case-insensitive recognition

        $guard = 0;
        while ($guard++ < 500) {
            if (!preg_match_all($tagPattern, $source, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
                break;
            }

            // REFCORR16: regions already emitted as none-item bodies are
            // literal text; list tags inside them must not pair in later
            // iterations (a none-item's body is never rescanned for
            // lists on live).
            $noneSpans = array();
            $openNone = null;
            foreach (Text_Wiki_Internal_TokenStream::findAll($source, $this->wiki->delim) as $tm2) {
                $tok2 = isset($this->wiki->tokens[$tm2['id']])
                    ? $this->wiki->tokens[$tm2['id']] : null;
                if ($tok2 === null || $tok2[0] !== $this->rule) {
                    continue;
                }
                $ty2 = Text_Wiki_Internal_TokenTraits::tokenType($tok2);
                if ($ty2 === 'explicit_none_item_start') {
                    $openNone = $tm2['offset'] + $tm2['length'];
                } elseif ($ty2 === 'explicit_none_item_end' && $openNone !== null) {
                    $noneSpans[] = array($openNone, $tm2['offset']);
                    $openNone = null;
                }
            }

            $stack = array();
            $matchedPair = null;
            $firstUpperOpener = null;

            foreach ($matches as $m) {
                $pos = $m[0][1];
                foreach ($noneSpans as $ns) {
                    if ($pos >= $ns[0] && $pos < $ns[1]) {
                        continue 2;
                    }
                }
                $len = strlen($m[0][0]);

                if (isset($m[1][0]) && $m[1][0] !== '') {
                    if (in_array($pos, $proseOpeners, true)) {
                        continue;
                    }
                    // REFCORR5 Batch 1: keep the first mixed/uppercase opener;
                    // live enters list mode for it but never closes, so the
                    // body runs to end of source when no closer pairs.
                    if ($firstUpperOpener === null && strtolower($m[1][0]) !== $m[1][0]) {
                        $firstUpperOpener = array(
                            'tag'     => $m[1][0],
                            'scored'  => (isset($m[2][0]) && $m[2][0] === '_'),
                            'attrs'   => isset($m[3][0]) ? $m[3][0] : '',
                            'start'   => $pos,
                            'openLen' => $len,
                        );
                    }
                    $stack[] = array(
                        'tag'     => $m[1][0],
                        'scored'  => (isset($m[2][0]) && $m[2][0] === '_'),
                        'attrs'   => isset($m[3][0]) ? $m[3][0] : '',
                        'start'   => $pos,
                        'openLen' => $len,
                    );
                } else {
                    // REFCORR5 Batch 1: the opener stack keeps the raw case
                    // while the closer is lowercased, so a lowercase opener
                    // pairs with an uppercase closer but an uppercase opener
                    // never closes and absorbs the following text.
                    $closeTag = strtolower($m[4][0]);
                    $closeUpper = ($m[4][0] !== $closeTag);
                    $residualBracket = (isset($m[5][0]) && $m[5][0] === ']');
                    $foundIdx = -1;
                    for ($i = count($stack) - 1; $i >= 0; $i--) {
                        // REFCORR7 C-SUSPECT4A-2: a lowercase opener closes on
                        // any closer once the close tag is case-folded, including
                        // a cross-type uppercase closer (C11). A raw-case opener
                        // is never a partner; when its own tag matches the closer
                        // it absorbs that closer and shields lower openers.
                        if ($stack[$i]['tag'] !== strtolower($stack[$i]['tag'])
                            && strtolower($stack[$i]['tag']) === $closeTag) {
                            break;
                        }
                        if ($stack[$i]['tag'] !== strtolower($stack[$i]['tag'])) {
                            continue;
                        }
                        // REFCORR85: lowercase openers pair cross-type with
                        // any lowercase or uppercase closer (ul/ol).
                        $foundIdx = $i;
                        break;
                    }
                    if ($foundIdx !== -1) {
                        // REFCORR16: a list whose whole span holds no
                        // complete item is a none-item on live, and its
                        // body is literal text: a nested opener inside it
                        // does not open a nested list (the colmod shape
                        // of the package 2.1 holdout, h068). When this
                        // closer would pair with an inner opener while
                        // the outermost open list has seen no [[/li]] at
                        // all, pair it with the outermost opener instead;
                        // the inner tags stay literal in the none-item
                        // body and are protected from rescanning above.
                        // The override is same-type only (the closer's
                        // tag equals the outermost opener's tag): the
                        // cross-type pairings of the REFCORR7/9/13
                        // raw-case machinery are untouched by it (the
                        // refcorr9 p1_3 wire shape keeps its snapshot-39
                        // outcome, verified when the narrowing landed).
                        if ($foundIdx > 0) {
                            $bottom = $stack[0];
                            $outerBeforeInner = substr($source, $bottom['start'],
                                $stack[$foundIdx]['start'] - $bottom['start']);
                            $hasLiWrap = (preg_match('/\[\[li(?:\s[^\]]*)?\]\]/i', $outerBeforeInner) === 1
                                && stripos(substr($source, $pos + $len), '[[/li]]') !== false);
                            if ($bottom['tag'] === strtolower($bottom['tag'])
                                && $closeTag === $bottom['tag']
                                && !$hasLiWrap
                                && stripos(substr($source, $bottom['start'],
                                    $pos - $bottom['start']), '[[/li]]') === false) {
                                $foundIdx = 0;
                            }
                        }
                        $opener = $stack[$foundIdx];
                        $matchedPair = array(
                            'opener'          => $opener,
                            'closeStart'      => $pos,
                            'closeLen'        => $len,
                            'residualBracket' => $residualBracket,
                            'closeUpper'      => $closeUpper,
                        );
                        break;
                    }
                }
            }

            if ($matchedPair === null) {
                if ($firstUpperOpener !== null) {
                    // An uppercase opener that never pairs still forms an
                    // unclosed list: its body is the residual source to EOF.
                    $matchedPair = array(
                        'opener'          => $firstUpperOpener,
                        'closeStart'      => strlen($source),
                        'closeLen'        => 0,
                        'residualBracket' => false,
                        'synthetic'       => true,
                    );
                } else {
                    break;
                }
            }

            $op = $matchedPair['opener'];
            $bodyStart = $op['start'] + $op['openLen'];
            $bodyLen = $matchedPair['closeStart'] - $bodyStart;
            $body = substr($source, $bodyStart, $bodyLen);
            $fullEnd = $matchedPair['closeStart'] + $matchedPair['closeLen'];

            $synthetic7 = !empty($matchedPair['synthetic']);
            $opUpper7 = ($op['tag'] !== strtolower($op['tag']));
            if ($synthetic7 && !preg_match('/\[\[li(?:\s+[^\]]*)?\]\]/i', $body)) {
                if (!preg_match('/\[\[\/(?:ul|ol)\]\]/i', $body)) {
                    $proseOpeners[] = $op['start'];
                    continue;
                }
                // REFCORR7 C-SUSPECT4A-4: a mixed/uppercase opener whose body
                // has no item degrades to bare prose on live; the list wrapper
                // is never built. Strip the swallowed block closers and leave
                // the body in place.
                if (preg_match('/\n\[\[\/(?:ul|ol)\]\]\n{2,}/i', $body)) {
                    // A blank line after the degraded block keeps one break.
                    $bare = preg_replace('/\n\[\[\/(?:ul|ol)\]\]\n{2,}/i', "\n", $body);
                } elseif (preg_match('/\n\[\[\/(?:ul|ol)\]\]\n/i', $body)) {
                    // A single newline after the closer is absorbed: the
                    // following text joins the bare body directly.
                    $bare = preg_replace('/\n\[\[\/(?:ul|ol)\]\]\n/i', '', $body);
                } else {
                    $bare = preg_replace('/\n?\[\[\/(?:ul|ol)\]\]\n?/i', '', $body);
                }
                if (strpos($bare, chr(255)) !== false) {
                    $bare = trim($bare, "\n");
                }
                $source = substr($source, 0, $op['start']) . $bare . substr($source, $fullEnd);
                continue;
            }

            $unclosed7 = false;
            if ($synthetic7) {
                if (preg_match_all('/\[\[\/(?:ul|ol)\]\]/i', $source, $cm7, PREG_OFFSET_CAPTURE)) {
                    $lastCloser7 = end($cm7[0]);
                    $tailAfterCloser7 = substr($source, $lastCloser7[1] + strlen($lastCloser7[0]));
                    $unclosed7 = ($opUpper7 || (!$op['scored'] && trim($tailAfterCloser7) === ''));
                } elseif ($opUpper7) {
                    $unclosed7 = true;
                }
                // REFCORR10 general rule: a nested list in a raw-case opener's
                // body supplies following content, so the outer list closes
                // even when its own would-be closer is the last non-space text.
                $ruleName = $this->rule;
                $hasNestedListTok = Text_Wiki_Internal_TokenStream::anyToken(
                    $body,
                    $this->wiki->tokens,
                    function ($tk) use ($ruleName) {
                        return $tk[0] === $ruleName
                            && in_array(
                                Text_Wiki_Internal_TokenTraits::tokenType($tk),
                                Text_Wiki_Internal_TokenTraits::LIST_START_TYPES,
                                true
                            );
                    },
                    $this->wiki->delim
                );
                if ($unclosed7 && (preg_match('/\[\[(?:ul|ol)(?:_)?(?:\s+[^\]]*)?\]\]/i', $body)
                        || $hasNestedListTok)) {
                    $unclosed7 = false;
                }
            }

            // REFCORR5 Batch 1: an uppercase opener's would-be closer is
            // swallowed into the last item rather than ending the list, and
            // the residual tail is absorbed there too (f06). Fold a run of
            // three or more newlines left by the removed closer to two, the
            // live shape of a swallowed closer followed by a paragraph.
            // REFCORR9 C-R5B-P1-1 / C-R5-S1-01: after a raw-case opener's first
            // closer fails to pair, a following raw-case [[LI]] is NOT a new
            // item on live. It stays literal inside the first item, the failed
            // closer is consumed, and the surviving final closer is literal;
            // the list is closed. The generic synthetic tail absorption below
            // pairs both LI markers and leaves the list unclosed, so emit the
            // one-item closed token sequence directly for this exact skeleton.
            // REFCORR12 R12-LIST GENERAL nested-list / trailing-prose rule.
            // REFCORR11 generalized the post-failed-close adjacency to tolerate
            // any intervening bytes, but it made two rule-level mistakes that
            // rounds 5e confirmed. First, it split the literal tail at the
            // surviving final block closer and appended everything after that
            // closer AFTER the list-end token; live keeps trailing prose INSIDE
            // the last item and hoists only a [[footnoteblock]] past the list.
            // Second, it kept a nested raw-case [[UL]]/[[OL]] opener inside the
            // first item's literal body; live flattens that nested opener into
            // sibling items. The single coherent generalization is: a raw-case
            // opener with a failed closer emits one list, in which a nested
            // raw-case block opener is an ITEM BOUNDARY (it closes the current
            // item and the next [[LI]] becomes a sibling), the item at the
            // failed closer absorbs the tail literally through the final
            // surviving closer plus all trailing prose, and only a
            // [[footnoteblock]] in that trailing material is emitted after the
            // list so its footer renders outside the list on live.
            if (!empty($matchedPair['synthetic'])
                && preg_match('/^\n\[\[li(?:\s+[^\]]*)?\]\](.*?)\[\[\/li\]\]\n\[\[\/(?:ul|ol)\]\](.*?\[\[li(?:\s+[^\]]*)?\]\].*)$/is', $body, $c1m)) {
                $pre12 = $c1m[1];
                $tail12 = $c1m[2];
                if (substr($tail12, 0, 1) === "\n") {
                    $tail12 = substr($tail12, 1);
                }
                $tail12 = rtrim($tail12);
                // REFCORR13 symmetric hoist rule: a [[footnoteblock]] marker
                // anywhere in the post-failed-closer tail is hoisted past the
                // list-end token, not only a marker that happens to sit after
                // the surviving final block closer. Scan the whole tail, split
                // at the first marker, then apply the final-closer split to the
                // bytes before it. By the time this rule runs the Footnoteblock
                // rule has tokenised the marker to a \xFF-number-\xFF
                // placeholder, so find it by token identity; a literal marker
                // (defensive) is honoured too. The bytes before the marker keep
                // their trailing LF: it is the Newline witness live emits as
                // <br />, so no rtrim is applied here (C-R5F-P1-2/-3).
                $insideAll12 = $tail12;
                $afterList12 = '';
                $hoistPos12 = null;
                foreach (Text_Wiki_Internal_TokenStream::findAll($tail12, $this->wiki->delim) as $pm12) {
                    $tk12 = isset($this->wiki->tokens[$pm12['id']])
                        ? $this->wiki->tokens[$pm12['id']] : null;
                    if ($tk12 !== null && isset($tk12[0]) && $tk12[0] === 'Footnoteblock') {
                        $hoistPos12 = $pm12['offset'];
                        break;
                    }
                }
                if ($hoistPos12 === null) {
                    $fm12 = array();
                    if (preg_match('/\[\[footnoteblock\]\]/i', $tail12, $fm12, PREG_OFFSET_CAPTURE)) {
                        $hoistPos12 = $fm12[0][1];
                    }
                }
                if ($hoistPos12 !== null) {
                    $insideAll12 = substr($tail12, 0, $hoistPos12);
                    $afterList12 = substr($tail12, $hoistPos12);
                }
                $leftover12 = '';
                if (preg_match('/^(.*\[\[\/(?:ul|ol)\]\])(.*)$/is', $insideAll12, $lm12)) {
                    $literalTail12 = $lm12[1];
                    $leftover12 = $lm12[2];
                } else {
                    $literalTail12 = $insideAll12;
                }
                $insideProse12 = $leftover12;
                // When a nested raw-case opener was flattened, the C1 regex
                // matched the nested item's closer as its "failed" closer, so
                // the tail still begins with the redundant outer item closer
                // and the real failed outer block closer. Live consumes those
                // boundary tokens; strip a leading run of item/block closers
                // (and their surrounding whitespace) from the literal tail.
                // On a non-nested tail this prefix is empty, so the guard is
                // behaviour-neutral for every prior adjacency control.
                $literalTail12 = preg_replace(
                    '/^(?:\s*\[\[\/li\]\]|\s*\[\[\/(?:ul|ol)\]\])+\s*/i',
                    '',
                    $literalTail12
                );
                // A nested raw-case ul/ol opener or closer never opens a
                // nested list on live: it is absorbed into the item stream as
                // a boundary. Strip those tags, then split the pre-closer
                // region into sibling item bodies at every [[LI]] marker.
                $preFlat12 = preg_replace_callback(
                    '/\[\[(\/?)(ul|ol)(_)?(?:\s+[^\]]*)?\]\]/i',
                    function ($m) {
                        return ($m[2] === strtolower($m[2])) ? $m[0] : '';
                    },
                    $pre12
                );
                $segs12 = preg_split('/\[\[li(?:\s+[^\]]*)?\]\]/i', $preFlat12);
                foreach ($segs12 as $k => $seg12) {
                    $segs12[$k] = rtrim(preg_replace('/\[\[\/li\]\]/i', '', $seg12));
                }
                $absorbBody12 = array_pop($segs12) . $literalTail12 . $insideProse12;
                $start12 = $this->wiki->addToken($this->rule, array(
                    'type' => 'explicit_list_start',
                    'list_type' => $op['tag'],
                    'attrs' => array(),
                    'scored' => $op['scored'],
                ));
                $liStart12 = $this->wiki->addToken($this->rule, array(
                    'type' => 'explicit_item_start', 'attrs' => array(), 'lead' => '',
                ));
                $liEnd12 = $this->wiki->addToken($this->rule, array(
                    'type' => 'explicit_item_end', 'lead' => '',
                ));
                $end12 = $this->wiki->addToken($this->rule, array(
                    'type' => 'explicit_list_end',
                    'list_type' => $op['tag'], 'trail' => '', 'scored' => $op['scored'],
                ));
                $replacement = $start12;
                foreach ($segs12 as $seg12) {
                    $replacement .= $liStart12 . $seg12 . $liEnd12;
                }
                $replacement .= $liStart12 . $absorbBody12 . $liEnd12 . $end12 . $afterList12;
                $source = substr($source, 0, $op['start']) . $replacement . substr($source, $fullEnd);
                continue;
            }

            if (!empty($matchedPair['synthetic'])) {
                // REFCORR22 R5: adjacency, not the raw-case opener alone,
                // decides whether the swallowed prose joins the last item.
                // The settled REFCORR7 sibling `[[/OL]]AFTER` concatenates,
                // while live's f06 shape has a blank line after the swallowed
                // closer and preserves one line break before AFTER.
                $blankAfterSwallowedClose = (bool) preg_match(
                    '/\[\[\/li\]\]\s*\[\[\/(?:ul|ol)\]\][^\S\n]*\n[^\S\n]*\n/is',
                    $body
                );
                $body = preg_replace('/\[\[\/(?:ul|ol)\]\]/i', '', $body);
                $liClosePos = strripos($body, '[[/li]]');
                if ($liClosePos !== false) {
                    $liClose = substr($body, $liClosePos, 7);
                    $tail = substr($body, $liClosePos + 7);
                    // REFCORR7 C-SUSPECT4A-3: live concatenates the absorbed
                    // trailing text straight into the last item on an
                    // uppercase opener, with no intervening newline or <br />.
                    $trimmedTail = trim($tail);
                    if ($trimmedTail !== '' || ($opUpper7 && $op['scored'])) {
                        $tail = $trimmedTail;
                        if ($blankAfterSwallowedClose && $trimmedTail !== '') {
                            $tail = "\n" . $tail;
                        }
                    } elseif ($unclosed7) {
                        $tail = "\n";
                    }
                    $body = substr($body, 0, $liClosePos) . $tail . $liClose;
                }
            }

            $replacement = $this->buildExplicitListBlock(
                $op['tag'],
                $op['scored'],
                $opUpper7 ? '' : $op['attrs'],
                $body,
                $matchedPair['residualBracket'],
                $unclosed7,
                $synthetic7,
                $this->hasOpenTokenBefore($source, $op['start'], 'Span')
            );

            if (!empty($matchedPair['closeUpper']) && $fullEnd < strlen($source)
                && substr($source, $fullEnd, 1) !== "\n") {
                // REFCORR7 C-SUSPECT4A-2: the line break that preceded a
                // cross-type uppercase closer survives as the separator
                // before the trailing text on live.
                $replacement .= "\n";
            }
            $source = substr($source, 0, $op['start']) . $replacement . substr($source, $fullEnd);
        }

        $source = $this->finalizeExplicitListBoundaries($source);
        $this->wiki->source = $source;
    }

    /**
     * Builds the token sequence for a single matched [[ul]]/[[ol]] block.
     */
    protected function buildExplicitListBlock($tag, $scored, $attrStr, $body, $residualBracket, $unclosed = false, $synthetic = false, $insideSpan = false)
    {
        $attrs = $this->buildListAttrs($attrStr);

        $nestedMap = array();
        $nestedCounter = 0;
        foreach ($this->explicitBlocks as $sTok => $info) {
            $eTok = $info['end_tok'];
            $sPos = strpos($body, $sTok);
            if ($sPos !== false) {
                $ePos = strpos($body, $eTok, $sPos + strlen($sTok));
                if ($ePos !== false) {
                    $spanLen = ($ePos + strlen($eTok)) - $sPos;
                    $spanStr = substr($body, $sPos, $spanLen);
                    $ph = "\x02EXPLIST_" . ($nestedCounter++) . "\x03";
                    $nestedMap[$ph] = array(
                        'str'     => $spanStr,
                        'end_key' => $info['end_key'],
                    );
                    $body = substr($body, 0, $sPos) . $ph . substr($body, $sPos + $spanLen);
                    unset($this->explicitBlocks[$sTok]);
                }
            }
        }

        $nativeMap = array();
        $nativeCounter = 0;
        $body = $this->maskNativeListsInBody($body, $nativeMap, $nativeCounter);

        // REFCORR7 C-SUSPECT4A-1: a mixed/uppercase opener nested inside a
        // lowercase list is recognized but does not open a list on live; it
        // closes the current item, and its would-be closer plus the item's
        // now-redundant closer are swallowed, leaving the inner [[li]] items
        // as ordinary siblings of the outer list.
        $body = preg_replace_callback(
            '/\[\[((?:ul|ol))(_)?(?:\s+[^\]]*)?\]\](.*?)\[\[\/\1\]\](\s*\[\[\/li\]\])?/is',
            function ($m) {
                if ($m[1] === strtolower($m[1])) {
                    return $m[0];
                }
                return '[[/li]]' . $m[3];
            },
            $body
        );

        $liPattern = '/\[\[li(?:\s+([^\s\]][^\]]*))?\]\](.*?)\[\[\/li\]\](\])?/is'; // REFCORR5 Batch 1: [[LI]]..[[/LI]] items
        $hasLi = (preg_match($liPattern, $body) === 1);

        $trailAfterClose = $residualBracket ? "\n]" : '';

        if ($hasLi) {
            preg_match_all($liPattern, $body, $liMatches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

            $items = array();
            $preNested = array();
            $leadingLoose = '';
            $cursor = 0;

            foreach ($liMatches as $lm) {
                $mStart = $lm[0][1];
                $mLen = strlen($lm[0][0]);
                $between = substr($body, $cursor, $mStart - $cursor);
                $cursor = $mStart + $mLen;

                if (preg_match_all('/\x02EXPLIST_\d+\x03/', $between, $bm)) {
                    foreach ($bm[0] as $ph) {
                        if (count($items) > 0) {
                            $items[count($items) - 1]['attached_nested'][] = $ph;
                        } else {
                            $preNested[] = $ph;
                        }
                    }
                }
                if (count($items) > 0 && preg_match('/\n[ \t]*\n/', $between) === 1) {
                    $items[count($items) - 1]['after_blank'] = true;
                }

                // REFCORR86 (snapshot-109): loose text in an explicit list
                // that also has
                // [[li]] items is preserved on live (ftml#2182, saved page
                // sandbox-for-codex.wikidot.com/ftml-batch-verify-20261207-
                // 141144-0b9626d4, revision 0 / revision id 1548860573).
                // Text before the first item becomes a none-styled synthetic
                // item; text between items is appended to the preceding item.
                $loose = trim(preg_replace(
                    '/\x02(?:EXPLIST|NATLIST)_\d+\x03/',
                    '',
                    $between
                ));
                if ($loose !== '') {
                    if (count($items) > 0) {
                        $items[count($items) - 1]['body'] .= $loose;
                    } else {
                        $leadingLoose .= $loose;
                    }
                }

                $liAttrStr = isset($lm[1][0]) ? $lm[1][0] : '';
                $liBody = $lm[2][0];
                $liResBracket = (isset($lm[3][0]) && $lm[3][0] === ']') ? ']' : '';
                $liBody .= $liResBracket;

                $items[] = array(
                    'attrs'           => $this->buildListAttrs($liAttrStr),
                    'body'            => $liBody,
                    'attached_nested' => array(),
                    'tail_after_nested' => '',
                    'after_blank' => false,
                );
            }

            $tailBetween = substr($body, $cursor);
            $hasTailNested = (preg_match_all('/\x02EXPLIST_\d+\x03/', $tailBetween, $bm, PREG_OFFSET_CAPTURE) > 0);
            if ($hasTailNested) {
                foreach ($bm[0] as $phMatch) {
                    $ph = $phMatch[0];
                    if (count($items) > 0) {
                        $items[count($items) - 1]['attached_nested'][] = $ph;
                    } else {
                        $preNested[] = $ph;
                    }
                }
            }
            // REFCORR100 (Rokurolize/ftml#2624): live Wikidot preserves loose
            // text after the final [[/li]] before [[/ul]]/[[/ol]] by appending
            // it to the last item (after any attached nested list if one
            // precedes the trailing text). Leading newline/blank-line runs and
            // trailing whitespace are stripped, while a same-line leading space
            // (e.g. `[[/li]] tail`) is preserved.
            if (count($items) > 0) {
                $stripTailLoose = function ($raw) {
                    $clean = preg_replace('/\x02(?:EXPLIST|NATLIST)_\d+\x03/', '', $raw);
                    $clean = preg_replace('/^(?:[ \t]*\r?\n)+/', '', $clean);
                    $clean = rtrim($clean, " \t\r\n");
                    return (trim($clean) === '') ? '' : $clean;
                };
                if ($hasTailNested) {
                    $firstPos = $bm[0][0][1];
                    $lastMatch = $bm[0][count($bm[0]) - 1];
                    $lastEnd = $lastMatch[1] + strlen($lastMatch[0]);
                    $beforeNested = $stripTailLoose(substr($tailBetween, 0, $firstPos));
                    if ($beforeNested !== '') {
                        $items[count($items) - 1]['body'] .= $beforeNested;
                    }
                    $afterNested = $stripTailLoose(substr($tailBetween, $lastEnd));
                    if ($afterNested !== '') {
                        $items[count($items) - 1]['tail_after_nested'] .= $afterNested;
                    }
                } else {
                    $tailLoose = $stripTailLoose($tailBetween);
                    if ($tailLoose !== '') {
                        $items[count($items) - 1]['body'] .= $tailLoose;
                    }
                }
            }

            $emittedItems = '';

            if ($leadingLoose !== '') {
                if ($this->isOnlyNativeListEndTokens($leadingLoose)) {
                    $emittedItems .= $leadingLoose;
                } else {
                    $noneStart = $this->wiki->addToken($this->rule, array('type' => 'explicit_none_item_start'));
                    $noneEnd = $this->wiki->addToken($this->rule, array('type' => 'explicit_none_item_end'));
                    $emittedItems .= $noneStart . $leadingLoose . $noneEnd;
                }
            }

            foreach ($preNested as $ph) {
                $nInfo = $nestedMap[$ph];
                $this->wiki->tokens[$nInfo['end_key']][1]['trail'] = '';
                $wStart = $this->wiki->addToken($this->rule, array('type' => 'explicit_inline_wrapper_start', 'newline' => false));
                $wEnd = $this->wiki->addToken($this->rule, array('type' => 'explicit_inline_wrapper_end', 'newline' => false, 'lead_nl' => false));
                $emittedItems .= $wStart . $nInfo['str'] . $wEnd;
            }

            $survivingCount = 0;
            $siblingAfter = '';
            $itemCount = count($items);
            foreach ($items as $itemIdx => $item) {
                $isLastItem = ($itemIdx === $itemCount - 1);
                // REFCORR10 general rule: an EMPTY item cannot hold a nested
                // list. Keep the empty item with one break and emit the
                // attached nested lists as siblings after this list closes.
                // REFCORR90 (#2301): only an empty [[li]] with attached
                // sibling nested lists (outside [[/li]]) hoists them as
                // siblings after this list closes; an explicit [[ul]]/[[ol]]
                // inside [[li]]...[[/li]] nests inside the outer <li>.
                $nestedPhs = array();
                foreach ($item['attached_nested'] as $srcPart) {
                    if (preg_match_all('/\x02EXPLIST_\d+\x03/', $srcPart, $pm)) {
                        foreach ($pm[0] as $ph) {
                            $nestedPhs[] = $ph;
                        }
                    }
                }
                if (trim($item['body']) === '' && count($nestedPhs) > 0) {
                    $emptyBr = $this->wiki->addToken($this->rule, array('type' => 'explicit_br_no_nl'));
                    $emptyLiStart = $this->wiki->addToken($this->rule, array('type' => 'explicit_item_start', 'attrs' => $item['attrs'], 'lead' => ''));
                    $emptyLiEnd = $unclosed ? '' : $this->wiki->addToken($this->rule, array('type' => 'explicit_item_end', 'lead' => ''));
                    $emittedItems .= $emptyLiStart . $emptyBr . $emptyLiEnd;
                    $survivingCount++;
                    foreach ($nestedPhs as $ph) {
                        $nInfo = $nestedMap[$ph];
                        $this->wiki->tokens[$nInfo['end_key']][1]['trail'] = "\n";
                        $siblingAfter .= $nInfo['str'];
                    }
                    continue;
                }
                $formatted = $this->formatExplicitLiItem($item, $nestedMap, $nativeMap, $unclosed && $isLastItem, $scored, $insideSpan);
                if ($formatted !== '') {
                    $emittedItems .= $formatted;
                    $survivingCount++;
                }
            }

            if ($survivingCount === 0 && count($preNested) === 0) {
                $emptyTok = $this->wiki->addToken($this->rule, array(
                    'type'      => 'explicit_empty',
                    'list_type' => strtolower($tag),
                ));
                $residualTail = $residualBracket ? ']' : '';
                return "\x02EXPDISSOLVED\x03" . $emptyTok . $residualTail;
            }

            $startTok = $this->wiki->addToken($this->rule, array(
                'type'      => 'explicit_list_start',
                'list_type' => $tag,
                'attrs'     => $attrs,
                'scored'    => $scored,
            ));
            if ($unclosed) {
                // REFCORR7 C-SUSPECT4A-3: a mixed/uppercase opener at end of
                // source yields an unclosed list: no item/list end tokens and
                // no boundary follower, exactly the live truncated bytes.
                return $startTok . $emittedItems;
            }
            $endTok = $this->wiki->addToken($this->rule, array(
                'type'      => 'explicit_list_end',
                'list_type' => $tag,
                'trail'     => '',
                'scored'    => $scored,
            ));
            $endKey = Text_Wiki_Internal_TokenStream::singlePlaceholderId($endTok, $this->wiki->delim);
            $this->explicitBlocks[$startTok] = array(
                'end_tok' => $endTok,
                'end_key' => $endKey,
                'scored'  => $scored,
                'synth'   => $synthetic,
            );

            $siblingTail = '';
            if ($siblingAfter !== '') {
                $siblingTail = $this->wiki->addToken($this->rule, array('type' => 'explicit_raw_nl')) . $siblingAfter . $this->wiki->addToken('Newline', array());
            }
            return $startTok . $emittedItems . $endTok . $trailAfterClose . $siblingTail;
        }

        $trimmedBody = trim($body);
        if ($trimmedBody === '') {
            $emptyTok = $this->wiki->addToken($this->rule, array(
                'type'      => 'explicit_empty',
                'list_type' => strtolower($tag),
            ));
            $residualTail = $residualBracket ? ']' : '';
            return "\x02EXPDISSOLVED\x03" . $emptyTok . $residualTail;
        }

        $onlyListsCheck = preg_replace('/(?:\x02EXPLIST_\d+\x03|\x02NATLIST_\d+\x03|\s)+/', '', $trimmedBody);
        if ($onlyListsCheck === '') {
            preg_match_all('/\x02(?:EXPLIST|NATLIST)_\d+\x03/', $trimmedBody, $lm);
            $listPhs = $lm[0];
            $multi = (count($listPhs) > 1);

            $innerContent = '';
            foreach ($listPhs as $idx => $ph) {
                if (isset($nestedMap[$ph])) {
                    $nInfo = $nestedMap[$ph];
                    $this->wiki->tokens[$nInfo['end_key']][1]['trail'] = $multi ? "\n" : '';
                    $innerContent .= $nInfo['str'];
                } elseif (isset($nativeMap[$ph])) {
                    $natInfo = $nativeMap[$ph];
                    if ($multi && $idx > 0) {
                        $nlTok = $this->wiki->addToken($this->rule, array('type' => 'explicit_raw_nl'));
                        $innerContent .= $nlTok;
                    }
                    $innerContent .= $this->restorePlaceholders($natInfo['str'], $nestedMap, array());
                }
            }

            $wStart = $this->wiki->addToken($this->rule, array(
                'type'    => 'explicit_inline_wrapper_start',
                'newline' => $multi,
            ));
            $wEnd = $this->wiki->addToken($this->rule, array(
                'type'    => 'explicit_inline_wrapper_end',
                'newline' => $multi,
                'lead_nl' => $multi,
            ));

            $startTok = $this->wiki->addToken($this->rule, array(
                'type'      => 'explicit_list_start',
                'list_type' => $tag,
                'attrs'     => $attrs,
                'scored'    => $scored,
            ));
            $endTok = $this->wiki->addToken($this->rule, array(
                'type'      => 'explicit_list_end',
                'list_type' => $tag,
                'trail'     => '',
                'scored'    => $scored,
            ));
            $endKey = Text_Wiki_Internal_TokenStream::singlePlaceholderId($endTok, $this->wiki->delim);
            $this->explicitBlocks[$startTok] = array(
                'end_tok' => $endTok,
                'end_key' => $endKey,
                'scored'  => $scored,
                'synth'   => $synthetic,
            );

            return $startTok . $wStart . $innerContent . $wEnd . $endTok . $trailAfterClose;
        }

        $restoredBody = $this->restorePlaceholders($trimmedBody, $nestedMap, $nativeMap);
        // Port of 54fa9c031c94 (#2184): a no-[[li]] body with two or more
        // blank-separated runs ends on live with the list terminator newline
        // before the root <br /> (`</ul>\n<br />`). REFCORR87's Paragraph-only
        // correction dropped that byte for the two-run shape; the frozen root
        // capture ftml-c-root-explicit-20261208a-plainul-two-paragraph-root
        // (revision id 1548868322) carries it.
        $noLiMultiRun = count(preg_split('/\n[ \t]*\n/', $restoredBody)) > 1;
        $noneStart = $this->wiki->addToken($this->rule, array('type' => 'explicit_none_item_start'));
        $noneEnd = $this->wiki->addToken($this->rule, array('type' => 'explicit_none_item_end'));

        $startTok = $this->wiki->addToken($this->rule, array(
            'type'      => 'explicit_list_start',
            'list_type' => $tag,
            'attrs'     => $attrs,
            'scored'    => $scored,
        ));
        $endTok = $this->wiki->addToken($this->rule, array(
            'type'      => 'explicit_list_end',
            'list_type' => $tag,
            'trail'     => $noLiMultiRun ? "\n" : '',
            'scored'    => $scored,
        ));
        $endKey = Text_Wiki_Internal_TokenStream::singlePlaceholderId($endTok, $this->wiki->delim);
        $this->explicitBlocks[$startTok] = array(
            'end_tok' => $endTok,
            'end_key' => $endKey,
            'scored'  => $scored,
            'synth'   => $synthetic,
        );

        return $startTok . $noneStart . $restoredBody . $noneEnd . $endTok . $trailAfterClose;
    }

    /**
     * Formats a single [[li...]]...[[/li]] item and any sibling nested lists attached to it.
     */
    protected function formatExplicitLiItem($item, $nestedMap, $nativeMap, $unclosed = false, $scored = false, $insideSpan = false)
    {
        $b = $item['body'];
        // REFCORR85: preserve newline ownership for `[[li]] \n= ...` (centers)
        // vs `[[li]]\n\n= ...` (stays literal).
        $hadLeadSpaceBeforeNl = (preg_match('/^[ \t]+\n= /', $b) === 1);
        $hadBlankLineBeforeCenter = (preg_match('/^\n{2,}= /', $b) === 1);
        $b = preg_replace('/^[ \t]+|[ \t]+$/', '', $b);

        if ($hadBlankLineBeforeCenter) {
            $b = ltrim($b, "\n");
        } elseif (!$hadLeadSpaceBeforeNl && substr($b, 0, 1) === "\n") {
            if (trim($b) !== '') {
                // REFCORR93 (#2399): live strips leading blank lines inside [[li]].
                $b = preg_replace('/^(?:[ \t]*\n)+/', '', $b);
                $b = preg_replace('/^[ \t]+/', '', $b);
            } else {
                $b = substr($b, 1);
                $b = preg_replace('/^[ \t]+/', '', $b);
            }
        }

        // REFCORR9 C-R5B-P1-4: an uppercase opener's empty item carries exactly
        // one trailing break on live; a whitespace-only body must not also leave
        // a raw newline that the Newline rule turns into a second break.
        if ($b !== '' && trim($b) === '' && count($item['attached_nested']) === 0) {
            $b = $this->wiki->addToken($this->rule, array('type' => 'explicit_br_no_nl'));
        }
        if ($b === '' && count($item['attached_nested']) === 0) {
            // REFCORR10 general rule: an unclosed SCORED opener keeps an empty
            // item rather than dissolving the whole list. The scored flag
            // suppresses the trailing break, so the item is bare <li>.
            if (!($unclosed && $scored)) {
                return '';
            }
        }

        $leadAfterLiOpen = '';
        $leadBeforeLiClose = '';

        if (preg_match('/^\s*(\x02NATLIST_\d+\x03)\s*$/s', $b, $nm)) {
            $ph = $nm[1];
            $natInfo = $nativeMap[$ph];
            $leadAfterLiOpen = "\n";
            $leadBeforeLiClose = "\n";
            $b = $this->restorePlaceholders($natInfo['str'], $nestedMap, array());
        } elseif (preg_match('/^(.*?)\s*(\x02NATLIST_\d+\x03)\s*$/s', $b, $nm)) {
            $prefixText = trim($nm[1]);
            $ph = $nm[2];
            $natInfo = $nativeMap[$ph];
            $nlTok = $this->wiki->addToken($this->rule, array('type' => 'explicit_raw_nl'));
            $leadBeforeLiClose = "\n";
            $b = $prefixText . $nlTok . $this->restorePlaceholders($natInfo['str'], $nestedMap, array());
        } elseif (preg_match('/^\s*(\x02EXPLIST_\d+\x03)\s*$/s', $b, $em)) {
            // REFCORR90 (#2301): nested explicit [[ul]]/[[ol]] at the start of
            // [[li]] renders directly inside the outer <li>.
            $ph = $em[1];
            $nInfo = $nestedMap[$ph];
            $this->wiki->tokens[$nInfo['end_key']][1]['trail'] = "\n";
            $leadAfterLiOpen = "\n";
            $b = $nInfo['str'];
        } elseif (preg_match('/^(.*?)(\s*)(\x02EXPLIST_\d+\x03)\s*$/s', $b, $em)) {
            // REFCORR29: when a nested explicit list is the final structural
            // child, indentation before its placeholder and same-line opener
            // forms have the same close discipline as the exact-newline form:
            // the parent item close is structural and no trailing visible
            // break follows the nested list (JP wiki-syntax:lists/side). A
            // same-line nested opener does not add a break before the child.
            $prefixText = $em[1];
            $ph = $em[3];
            $nInfo = $nestedMap[$ph];
            $this->wiki->tokens[$nInfo['end_key']][1]['trail'] = "\n";
            // REFCORR111 (ak-011): a blank line between item text and a nested
            // explicit list emits a raw newline (no <br />) on live and blocks
            // single-line inline rules like Colortext from crossing it.
            if ($em[2] === '') {
                $brTok = '';
            } elseif (preg_match('/\n[ \t]*\n/', $em[2]) === 1) {
                $brTok = $this->wiki->addToken($this->rule, array('type' => 'explicit_raw_nl'));
            } else {
                $brTok = $this->wiki->addToken('Newline', array());
            }
            $b = $prefixText . $brTok . $nInfo['str'];
        } else {
            $blockTrimmed = rtrim($b, "\n");
            if ($blockTrimmed !== $b && $this->explicitBodyEndsWithBlock($blockTrimmed)) {
                $b = $blockTrimmed;
            } elseif (preg_match('/\n[ \t]*\n[ \t\n]*$/', $b) === 1 && trim($b) !== '') {
                // REFCORR93 (#2399): live strips trailing blank lines inside [[li]]
                // without emitting spurious <br /> tags.
                $b = preg_replace('/(?:\n[ \t]*)+$/', '', $b);
            } elseif (substr($b, -1) === "\n") {
                $b = substr($b, 0, -1);
                $b = preg_replace('/[ \t]+$/', '', $b);
                if ($b === '' && count($item['attached_nested']) === 0) {
                    return '';
                }
                if (!$this->explicitBodyEndsWithBlock($b) && !$hadLeadSpaceBeforeNl) {
                    $brNoNl = $this->wiki->addToken($this->rule, array('type' => 'explicit_br_no_nl'));
                    $b .= $brNoNl;
                }
            }
            if (preg_match('/\n[ \t]*\n/', $b) === 1) {
                $segments = $this->splitExplicitItemSegments($b);
                $b = array_shift($segments);
                foreach ($segments as $segment) {
                    if (trim($segment) === '') {
                        continue;
                    }
                    if ($this->explicitSegmentStartsWithBlock($segment)) {
                        $b .= "\n\n" . $segment;
                    } elseif ($insideSpan
                        && !$this->explicitBodyEndsWithBlock($b)
                        && trim(preg_replace('/' . preg_quote($this->wiki->delim, '/') . '\d+' . preg_quote($this->wiki->delim, '/') . '/', '', $segment)) !== '') {
                        // REFCORR111 (ak-006): inside an open [[span]], live keeps
                        // `<br />\n<br />` on the first fragment before `<p>`.
                        $br1 = $this->wiki->addToken('Newline', array());
                        $br2 = $this->wiki->addToken($this->rule, array('type' => 'explicit_br_no_nl'));
                        $pStart = $this->wiki->addToken('Paragraph', array('type' => 'start'));
                        $pEnd = $this->wiki->addToken('Paragraph', array('type' => 'end'));
                        $b .= $br1 . $br2 . $pStart . $segment . $pEnd;
                    } else {
                        $pStart = $this->wiki->addToken('Paragraph', array('type' => 'start'));
                        $pEnd = $this->wiki->addToken('Paragraph', array('type' => 'end'));
                        $b .= ' ' . $pStart . $segment . $pEnd;
                    }
                }
            }
            foreach ($nestedMap as $ph => $nInfo) {
                if (strpos($b, $ph . "\n") !== false) {
                    $this->wiki->tokens[$nInfo['end_key']][1]['trail'] = "\n";
                    $b = str_replace($ph . "\n", $nInfo['str'], $b);
                }
            }
            $b = $this->restorePlaceholders($b, $nestedMap, $nativeMap);
        }

        if (count($item['attached_nested']) > 0) {
            foreach ($item['attached_nested'] as $ph) {
                $nInfo = $nestedMap[$ph];
                $this->wiki->tokens[$nInfo['end_key']][1]['trail'] = "\n";
                $nlTok = $this->wiki->addToken($this->rule, array('type' => 'explicit_raw_nl'));
                $b .= $nlTok . $nInfo['str'];
            }
        }
        if (isset($item['tail_after_nested']) && $item['tail_after_nested'] !== '') {
            $b .= $item['tail_after_nested'];
        }

        $liStart = $this->wiki->addToken($this->rule, array(
            'type'  => 'explicit_item_start',
            'attrs' => $item['attrs'],
            'lead'  => $leadAfterLiOpen,
        ));
        $liEnd = $unclosed ? '' : $this->wiki->addToken($this->rule, array(
            'type' => 'explicit_item_end',
            'lead' => $leadBeforeLiClose,
        ));

        return $liStart . $b . $liEnd;
    }

    /**
     * Splits an explicit [[li]] body on blank lines outside nested block tokens.
     *
     * @param string $body
     * @return array
     */
    protected function splitExplicitItemSegments($body)
    {
        $delim = $this->wiki->delim;
        $parts = array();
        $start = 0;
        $depth = 0;
        $len = strlen($body);
        $pos = 0;
        while ($pos < $len) {
            if ($body[$pos] === $delim) {
                $parsed = Text_Wiki_Internal_TokenStream::placeholderAt($body, $pos, $delim);
                if ($parsed !== null) {
                    if (isset($this->wiki->tokens[$parsed[0]])) {
                        $tok = $this->wiki->tokens[$parsed[0]];
                        $type = Text_Wiki_Internal_TokenTraits::tokenType($tok);
                        if (Text_Wiki_Internal_TokenTraits::isExplicitListBlockRule($tok)
                            && !Text_Wiki_Internal_TokenTraits::isExplicitListStandaloneBlockRule($tok)) {
                            if (Text_Wiki_Internal_TokenTraits::isStartType($type)) {
                                $depth++;
                            } elseif (Text_Wiki_Internal_TokenTraits::isEndType($type) && $depth > 0) {
                                $depth--;
                            }
                        }
                    }
                    $pos += $parsed[1];
                    continue;
                }
                $end = strpos($body, $delim, $pos + 1);
                if ($end !== false) {
                    $pos = $end + 1;
                    continue;
                }
            }
            if ($depth === 0 && $body[$pos] === "\n"
                && preg_match('/\G\n[ \t]*\n+/', $body, $nm, 0, $pos) === 1) {
                $parts[] = substr($body, $start, $pos - $start);
                $pos += strlen($nm[0]);
                $start = $pos;
                continue;
            }
            $pos++;
        }
        $parts[] = substr($body, $start);
        return $parts;
    }

    /**
     * Returns true when a blank-line-separated segment begins with a block-start token.
     *
     * @param string $segment
     * @return bool
     */
    protected function explicitSegmentStartsWithBlock($segment)
    {
        $trimmed = ltrim($segment, " \t\n\r\f\v");
        $id = Text_Wiki_Internal_TokenStream::leadingPlaceholderId($trimmed, $this->wiki->delim);
        if ($id === null) {
            return false;
        }
        $tok = isset($this->wiki->tokens[$id]) ? $this->wiki->tokens[$id] : null;
        if ($tok === null || !Text_Wiki_Internal_TokenTraits::isExplicitListBlockRule($tok)) {
            return false;
        }
        return Text_Wiki_Internal_TokenTraits::isExplicitListStandaloneBlockRule($tok)
            || Text_Wiki_Internal_TokenTraits::isStartType(Text_Wiki_Internal_TokenTraits::tokenType($tok));
    }

    /**
     * Returns true when an explicit item body ends with a block closer token or [[/table]].
     *
     * @param string $body
     * @return bool
     */
    protected function explicitBodyEndsWithBlock($body)
    {
        // REFCORR95 (#2503, #2500 p03): Tableadv runs after List, so a final
        // [[/table]] closer inside [[li]] has not been tokenized yet.
        if (preg_match('/\[\[\/table\]\][ \t]*$/i', $body) === 1) {
            return true;
        }
        $delim = preg_quote($this->wiki->delim, '/');
        if (!preg_match('/' . $delim . '(\d+)' . $delim . '\s*$/', $body, $m)) {
            return false;
        }
        $tok = isset($this->wiki->tokens[(int)$m[1]]) ? $this->wiki->tokens[(int)$m[1]] : null;
        return Text_Wiki_Internal_TokenTraits::isExplicitListCloserToken($tok);
    }

    /**
     * Masks top-level native line-led lists (\n\n\xFFstart\xFF...\xFFend\xFF\n\n) inside $body.
     */
    protected function maskNativeListsInBody($body, &$nativeMap, &$nativeCounter)
    {
        $tms = Text_Wiki_Internal_TokenStream::findAll($body, $this->wiki->delim);
        if (empty($tms)) {
            return $body;
        }

        $spans = array();
        $openStart = null;
        foreach ($tms as $tm) {
            $key = $tm['id'];
            $pos = $tm['offset'];
            $len = $tm['length'];
            if (!isset($this->wiki->tokens[$key]) || $this->wiki->tokens[$key][0] !== $this->rule) {
                continue;
            }
            $opts = $this->wiki->tokens[$key][1];
            $t = isset($opts['type']) ? $opts['type'] : '';
            $lvl = isset($opts['level']) ? $opts['level'] : -1;
            if (($t === 'bullet_list_start' || $t === 'number_list_start') && $lvl === 0 && $openStart === null) {
                $openStart = array(
                    'pos'  => $pos,
                    'key'  => $key,
                    'kind' => ($t === 'bullet_list_start' ? 'bullet' : 'number'),
                );
            } elseif (($t === 'bullet_list_end' || $t === 'number_list_end') && $lvl === 0 && $openStart !== null
                && (($t === 'bullet_list_end' && $openStart['kind'] === 'bullet')
                    || ($t === 'number_list_end' && $openStart['kind'] === 'number'))) {
                $spans[] = array(
                    'start_pos' => $openStart['pos'],
                    'end_pos'   => $pos + $len,
                    'start_key' => $openStart['key'],
                    'end_key'   => $key,
                );
                $openStart = null;
            }
        }

        if (count($spans) === 0) {
            return $body;
        }

        for ($i = count($spans) - 1; $i >= 0; $i--) {
            $sp = $spans[$i];
            $sPos = $sp['start_pos'];
            $ePos = $sp['end_pos'];
            $rawSpan = substr($body, $sPos, $ePos - $sPos);

            while ($sPos > 0 && $body[$sPos - 1] === "\n") {
                $sPos--;
            }
            while ($ePos < strlen($body) && $body[$ePos] === "\n") {
                $ePos++;
            }

            $ph = "\x02NATLIST_" . ($nativeCounter++) . "\x03";
            $nativeMap[$ph] = array(
                'str'       => $rawSpan,
                'start_key' => $sp['start_key'],
                'end_key'   => $sp['end_key'],
            );
            $body = substr($body, 0, $sPos) . "\n" . $ph . "\n" . substr($body, $ePos);
        }

        return $body;
    }

    /**
     * Returns true when $str contains only native list end tokens and whitespace
     * (e.g. orphaned closers from `* [[ul]]\n[[li]]x[[/li]]\n[[/ul]]`).
     *
     * @param string $str
     * @return bool
     */
    protected function isOnlyNativeListEndTokens($str)
    {
        $delim = $this->wiki->delim;
        $tms = Text_Wiki_Internal_TokenStream::findAll($str, $delim);
        if (empty($tms)) {
            return false;
        }
        $stripped = preg_replace('/' . preg_quote($delim, '/') . '\d+' . preg_quote($delim, '/') . '|\s+/', '', $str);
        if ($stripped !== '') {
            return false;
        }
        foreach ($tms as $tm) {
            $tok = isset($this->wiki->tokens[$tm['id']]) ? $this->wiki->tokens[$tm['id']] : null;
            if ($tok === null || $tok[0] !== $this->rule) {
                return false;
            }
            $ty = Text_Wiki_Internal_TokenTraits::tokenType($tok);
            if ($ty !== 'bullet_item_end' && $ty !== 'bullet_list_end'
                && $ty !== 'number_item_end' && $ty !== 'number_list_end') {
                return false;
            }
        }
        return true;
    }

    /**
     * Restores masked nested explicit/native list placeholders in $str.
     */
    protected function restorePlaceholders($str, $nestedMap, $nativeMap)
    {
        foreach ($nestedMap as $ph => $info) {
            $str = str_replace($ph, $info['str'], $str);
        }
        foreach ($nativeMap as $ph => $info) {
            $str = str_replace($ph, $info['str'], $str);
        }
        return $str;
    }

    /**
     * Finalizes boundary newlines around top-level explicit list blocks in $source.
     */
    protected function finalizeExplicitListBoundaries($source)
    {
        $delim = $this->wiki->delim;
        $d = preg_quote($delim, '/');
        $self = $this;
        $source = preg_replace_callback(
            '/([^\n]*)\x02EXPDISSOLVED\x03(' . $d . '(\d+)' . $d . ')(\n?)/',
            function ($m) use ($self) {
                $prefix = $m[1];
                $tokStr = $m[2];
                $tokId = (int)$m[3];
                $nl = $m[4];
                if (trim($prefix) !== '' && isset($self->wiki->tokens[$tokId])
                    && $self->wiki->tokens[$tokId][0] === $self->rule
                    && isset($self->wiki->tokens[$tokId][1]['type'])
                    && $self->wiki->tokens[$tokId][1]['type'] === 'explicit_empty') {
                    $self->wiki->tokens[$tokId][1]['inline_empty'] = true;
                    return $prefix . $tokStr . $nl;
                }
                return $prefix . $tokStr;
            },
            $source
        );

        foreach ($this->explicitBlocks as $sTok => $info) {
            $eTok = $info['end_tok'];
            $endKey = $info['end_key'];
            $scored = $info['scored'];

            $sPos = strpos($source, $sTok);
            if ($sPos === false) {
                continue;
            }
            $ePos = strpos($source, $eTok, $sPos + strlen($sTok));
            if ($ePos === false) {
                continue;
            }
            $afterEnd = $ePos + strlen($eTok);

            // REFCORR93 (#2399): inside a [[div]] wrapper, blank-line-separated
            // runs in a no-[[li]] explicit list split into <p>...</p> paragraphs
            // on live Wikidot (while root-level no-[[li]] lists retain the
            // REFCORR87/#2184 bare final run).
            $insideDiv = false;
            $beforeSpan = substr($source, 0, $sPos);
            $divDepth = 0;
            $anchorDepth = 0;
            foreach (Text_Wiki_Internal_TokenStream::findAllIds($beforeSpan, $delim) as $did) {
                $dtok = isset($this->wiki->tokens[$did]) ? $this->wiki->tokens[$did] : null;
                if ($dtok === null) {
                    continue;
                }
                $dtype = Text_Wiki_Internal_TokenTraits::tokenType($dtok);
                if ($dtok[0] === 'Div') {
                    if ($dtype === 'start') {
                        $divDepth++;
                    } elseif ($dtype === 'end' && $divDepth > 0) {
                        $divDepth--;
                    }
                } elseif ($dtok[0] === 'Anchor') {
                    if ($dtype === 'start') {
                        $anchorDepth++;
                    } elseif ($dtype === 'end' && $anchorDepth > 0) {
                        $anchorDepth--;
                    }
                }
            }
            $insideDiv = ($divDepth > 0);
            if ($insideDiv) {
                $innerStart = $sPos + strlen($sTok);
                $innerSpan = substr($source, $innerStart, $ePos - $innerStart);
                if (preg_match('/^(' . $d . '(\d+)' . $d . ')(.*?)(' . $d . '(\d+)' . $d . ')$/s', $innerSpan, $nmNone)) {
                    $nsTok = isset($this->wiki->tokens[(int)$nmNone[2]]) ? $this->wiki->tokens[(int)$nmNone[2]] : null;
                    $neTok = isset($this->wiki->tokens[(int)$nmNone[5]]) ? $this->wiki->tokens[(int)$nmNone[5]] : null;
                    if ($nsTok !== null && $nsTok[0] === $this->rule
                        && isset($nsTok[1]['type']) && $nsTok[1]['type'] === 'explicit_none_item_start'
                        && $neTok !== null && $neTok[0] === $this->rule
                        && isset($neTok[1]['type']) && $neTok[1]['type'] === 'explicit_none_item_end'
                        && preg_match('/\n[ \t]*\n/', $nmNone[3]) === 1) {
                        $segments = $this->splitExplicitItemSegments($nmNone[3]);
                        $rebuiltNone = array_shift($segments);
                        foreach ($segments as $segment) {
                            if (trim($segment) === '') {
                                continue;
                            }
                            if ($this->explicitSegmentStartsWithBlock($segment)) {
                                $rebuiltNone .= $segment;
                            } else {
                                $nlTok = $this->wiki->addToken($this->rule, array('type' => 'explicit_raw_nl'));
                                $pStart = $this->wiki->addToken('Paragraph', array('type' => 'start'));
                                $pEnd = $this->wiki->addToken('Paragraph', array('type' => 'end'));
                                $rebuiltNone .= $nlTok . $pStart . $segment . $pEnd;
                            }
                        }
                        $newInner = $nmNone[1] . $rebuiltNone . $nmNone[4];
                        $deltaInner = strlen($newInner) - strlen($innerSpan);
                        $source = substr($source, 0, $innerStart) . $newInner . substr($source, $ePos);
                        $ePos += $deltaInner;
                        $afterEnd += $deltaInner;
                    }
                }
            }

            if ($sPos >= 2 && $source[$sPos - 1] === "\n" && $source[$sPos - 2] !== "\n") {
                $lineStart = strrpos(substr($source, 0, $sPos - 1), "\n");
                $lineStart = ($lineStart === false) ? 0 : $lineStart + 1;
                $prevLine = substr($source, $lineStart, ($sPos - 1) - $lineStart);
                if ($prevLine !== '' && strpos($prevLine, '||') === false && substr($prevLine, -1) !== $delim) {
                    // REFCORR95 (#2500 p02, #2504, #2505): inside a [[cell]]/[[hcell]],
                    // after a bare `--` strikethrough opener, or inside a Blockquote
                    // whose [[/ul]] closes immediately before </blockquote>, live keeps
                    // the preceding lead bare (`lead<br /><ul>...`) without wrapping in <p>.
                    $openCells = preg_match_all('/\[\[(?:h)?cell(?:\s[^\]]*)?\]\]/i', $beforeSpan, $_cm1);
                    $closeCells = preg_match_all('/\[\[\/(?:h)?cell\]\]/i', $beforeSpan, $_cm2);
                    $insideCell = ($openCells > $closeCells);
                    $restAfter = substr($source, $afterEnd);
                    $closesBq = false;
                    if (preg_match('/^\n*((?:' . $d . '\d+' . $d . '\s*)+)\n*$/', $restAfter, $_bqm)) {
                        $_bqIds = Text_Wiki_Internal_TokenStream::findAllIds($_bqm[1], $delim);
                        if (!empty($_bqIds)) {
                            $closesBq = true;
                            foreach ($_bqIds as $_bqId) {
                                $_bqTok = isset($this->wiki->tokens[$_bqId]) ? $this->wiki->tokens[$_bqId] : null;
                                if ($_bqTok === null || $_bqTok[0] !== 'Blockquote'
                                    || Text_Wiki_Internal_TokenTraits::tokenType($_bqTok) !== 'end') {
                                    $closesBq = false;
                                    break;
                                }
                            }
                        }
                    }
                    $keepBareLead = $insideCell || ($prevLine === '--') || $closesBq;
                    if (!$keepBareLead) {
                        $brTok = $this->wiki->addToken($this->rule, array('type' => 'explicit_br_no_nl', 'inline_list_lead' => true));
                        $brKey = Text_Wiki_Internal_TokenStream::singlePlaceholderId($brTok, $this->wiki->delim);
                        $listSegment = substr($source, $sPos, $ePos - $sPos);
                        $hasQuoteStart = Text_Wiki_Internal_TokenStream::anyToken(
                            $listSegment,
                            $this->wiki->tokens,
                            function ($listTok) {
                                return $listTok[0] === 'Blockquote'
                                    && Text_Wiki_Internal_TokenTraits::tokenType($listTok) === 'start';
                            },
                            $delim
                        );
                        if ($hasQuoteStart) {
                            $this->wiki->tokens[$brKey][1]['quote_list_lead'] = true;
                        }
                        // REFCORR111 (ak-007): when an [[a ...]] anchor is open
                        // across an explicit list, do not split the paragraph
                        // with synthetic "\n\n" before <ul>; Stage 2 Tidy then
                        // closes <a> at <ul> without reopening it in <li>/tail.
                        $sepAfterBr = ($anchorDepth > 0) ? '' : "\n\n";
                        $source = substr($source, 0, $sPos - 1) . $brTok . $sepAfterBr . substr($source, $sPos);
                        $delta = strlen($brTok) + strlen($sepAfterBr) - 1;
                        $sPos += $delta;
                        $ePos += $delta;
                        $afterEnd += $delta;
                    }
                }
            }

            $rest = substr($source, $afterEnd);

            if (preg_match('/^(\s*\[\[\/(?:h)?cell\]\]\s*\[\[\/row\]\]\s*\[\[\/table\]\])\n(?=[^\n])/i', $rest, $tm)) {
                $prefixLen = strlen($tm[1]);
                $source = substr($source, 0, $afterEnd + $prefixLen) . "\n\n" . substr($rest, $prefixLen + 1);
                continue;
            }

            // REFCORR110 (ak-002): `> [[a href="#x"]]\n> [[ul]]...[[/ul]]\n> [[/a]]`
            // wraps the anchor + explicit list in a Paragraph inside Blockquote without
            // a trailing <br /> before </a> so Stage 2 Tidy produces
            // `<blockquote>\n<p><a href="#x"><br /></a></p>\n<ul>...</ul>\n</blockquote>`.
            if ($sPos >= 2 && $source[$sPos - 1] === "\n"
                && preg_match('/(' . $d . '(\d+)' . $d . ')\n*(' . $d . '(\d+)' . $d . ')$/', substr($source, 0, $sPos - 1), $abm)
                && preg_match('/^\n(' . $d . '(\d+)' . $d . ')\n*(' . $d . '(\d+)' . $d . ')/', $rest, $aam)) {
                $bqStartTok = isset($this->wiki->tokens[(int)$abm[2]]) ? $this->wiki->tokens[(int)$abm[2]] : null;
                $aStartTok  = isset($this->wiki->tokens[(int)$abm[4]]) ? $this->wiki->tokens[(int)$abm[4]] : null;
                $aEndTok    = isset($this->wiki->tokens[(int)$aam[2]]) ? $this->wiki->tokens[(int)$aam[2]] : null;
                $bqEndTok   = isset($this->wiki->tokens[(int)$aam[4]]) ? $this->wiki->tokens[(int)$aam[4]] : null;
                if ($bqStartTok !== null && $bqStartTok[0] === 'Blockquote'
                    && Text_Wiki_Internal_TokenTraits::tokenType($bqStartTok) === 'start'
                    && $aStartTok !== null && $aStartTok[0] === 'Anchor'
                    && Text_Wiki_Internal_TokenTraits::tokenType($aStartTok) === 'start'
                    && $aEndTok !== null && $aEndTok[0] === 'Anchor'
                    && Text_Wiki_Internal_TokenTraits::tokenType($aEndTok) === 'end'
                    && $bqEndTok !== null && $bqEndTok[0] === 'Blockquote'
                    && Text_Wiki_Internal_TokenTraits::tokenType($bqEndTok) === 'end') {
                    $pStart = $this->wiki->addToken('Paragraph', array('type' => 'start'));
                    $pEnd   = $this->wiki->addToken('Paragraph', array('type' => 'end'));
                    $this->wiki->tokens[$endKey][1]['trail'] = "\n";
                    $aStartPos = ($sPos - 1) - strlen($abm[3]);
                    $innerList = substr($source, $sPos, $afterEnd - $sPos);
                    $afterAnchorEnd = $afterEnd + 1 + strlen($aam[1]);
                    $source = substr($source, 0, $aStartPos)
                        . $pStart . $abm[3] . "\n" . $innerList . $aam[1] . $pEnd
                        . substr($source, $afterAnchorEnd);
                    continue;
                }
            }

            if (preg_match('/^(\n+)(' . $d . '\d+' . $d . ')/', $rest, $rm)) {
                $nextTok = $rm[2];
                if (isset($this->explicitBlocks[$nextTok])) {
                    if (strlen($rm[1]) === 1) {
                        $source = substr($source, 0, $afterEnd) . substr($rest, 1);
                    } else {
                        // REFCORR110 (ak-003): a blank line between two explicit lists
                        // emits <br /> between them on live Wikidot.
                        $brTok = $this->wiki->addToken($this->rule, array('type' => 'explicit_br_no_nl'));
                        $nlTok = $this->wiki->addToken($this->rule, array('type' => 'explicit_raw_nl'));
                        $this->wiki->tokens[$endKey][1]['trail'] = "\n";
                        $source = substr($source, 0, $afterEnd) . $brTok . $nlTok . substr($rest, strlen($rm[1]));
                    }
                    continue;
                }
            }

            if (preg_match('/^\n*$/', $rest)) {
                // REFCORR94 (#2456): inline prose-preceded [[ul]] at EOF (e.g.
                // `before [[ul]][[li]]a[[/li]][[/ul]]`) does not emit a trailing
                // <br /> after </ul> on live Wikidot.
                // REFCORR95 (#2495): a preceding token delimiter (e.g. consecutive
                // [[/ul]] before [[ol]]) is not inline prose; keep the trailing <br />.
                // REFCORR110 (ak-004): a native list item opener (`* [[ul]]`) is also
                // inline-preceded and does not emit a trailing <br />.
                $inlinePreceded = ($sPos > 0 && $source[$sPos - 1] !== "\n" && $source[$sPos - 1] !== $delim);
                if (!$inlinePreceded && $sPos > 0 && $source[$sPos - 1] === $delim
                    && preg_match('/' . $d . '(\d+)' . $d . '$/', substr($source, 0, $sPos), $pmPrev)) {
                    $prevTok = isset($this->wiki->tokens[(int)$pmPrev[1]]) ? $this->wiki->tokens[(int)$pmPrev[1]] : null;
                    if ($prevTok !== null && $prevTok[0] === $this->rule) {
                        $prevTy = Text_Wiki_Internal_TokenTraits::tokenType($prevTok);
                        if ($prevTy === 'bullet_item_start' || $prevTy === 'number_item_start') {
                            $inlinePreceded = true;
                        }
                    }
                }
                if (!$scored && empty($info['synth']) && !$inlinePreceded) {
                    $brTok = $this->wiki->addToken('Newline', array());
                    $source = substr($source, 0, $afterEnd) . $brTok . $rest;
                }
                continue;
            }
            // REFCORR85: an explicit list ending immediately before a Blockquote
            // end token at EOF also emits a trailing Newline (<br />) on live.
            // REFCORR95 (#2504): handle nested >> [[ul]] closing multiple
            // consecutive Blockquote end tokens before EOF.
            if (preg_match('/^\n*((?:' . $d . '\d+' . $d . '\s*)+)\n*$/', $rest, $bqm)) {
                $bqIds = Text_Wiki_Internal_TokenStream::findAllIds($bqm[1], $delim);
                if (!empty($bqIds)) {
                    $allBqEnd = true;
                    foreach ($bqIds as $bqId) {
                        $bqTok = isset($this->wiki->tokens[$bqId]) ? $this->wiki->tokens[$bqId] : null;
                        if ($bqTok === null || $bqTok[0] !== 'Blockquote'
                            || Text_Wiki_Internal_TokenTraits::tokenType($bqTok) !== 'end') {
                            $allBqEnd = false;
                            break;
                        }
                    }
                    if ($allBqEnd && !$scored && empty($info['synth'])) {
                        $brTok = $this->wiki->addToken('Newline', array());
                        $source = substr($source, 0, $afterEnd) . $brTok . $rest;
                        continue;
                    }
                }
            }

            if (!$scored && empty($info['synth'])
                && preg_match('/^\n{1,2}(' . $d . '(\d+)' . $d . ')/', $rest, $hm)) {
                // REFCORR93 (#2399): live emits a <br /> between [[/ul]]/[[/ol]]
                // and an immediately following heading or horizontal rule.
                $nextTokObj = isset($this->wiki->tokens[(int)$hm[2]]) ? $this->wiki->tokens[(int)$hm[2]] : null;
                if ($nextTokObj !== null && ($nextTokObj[0] === 'Heading' || $nextTokObj[0] === 'Horiz')) {
                    $brTok = $this->wiki->addToken('Newline', array());
                    $source = substr($source, 0, $afterEnd) . $brTok . $rest;
                    continue;
                }
            }

            if (substr($rest, 0, 1) === "\n" && substr($rest, 0, 2) !== "\n\n") {
                $nextChar = isset($rest[1]) ? $rest[1] : '';
                if ($nextChar !== '' && $nextChar !== $delim
                    && !preg_match('/^\[\[\/(?:h?cell|row|table|div|collapsible|tab|tabview)\]/i', substr($rest, 1))) {
                    $this->wiki->tokens[$endKey][1]['trail'] = "
";
                    $tailSource = substr($rest, 1);
                    if (preg_match('/^[^\n]+\n(?=\n)/', $tailSource, $pm)) {
                        $rawNl = $this->wiki->addToken($this->rule, array('type' => 'explicit_raw_nl'));
                        $insertAt = strlen($pm[0]) - 1;
                        $tailSource = substr($tailSource, 0, $insertAt) . $rawNl . substr($tailSource, $insertAt);
                    }
                    $source = substr($source, 0, $afterEnd) . $tailSource;
                    continue;
                }
            }

            // REFCORR3 C-SUSPECT-G15-1: after an explicit list and a blank
            // line, live emits the FIRST following prose run bare after a
            // <br />, not wrapped in <p>. The single-newline case above is
            // already bare on both sides; a blank line is not. Consume the
            // whole newline run, put explicit_br_no_nl plus explicit_raw_nl
            // tokens between the closer and the prose (so Paragraph never
            // forms a fresh plain-text match), and give the closer a trailing
            // newline. Scored token followers are left to the existing paths.
            if (preg_match('/^\n{2,}/', $rest, $nm)) {
                $nlLen = strlen($nm[0]);
                $nextChar = isset($rest[$nlLen]) ? $rest[$nlLen] : '';
                if ($nextChar !== '' && $nextChar !== $delim
                    && substr($rest, $nlLen, 3) !== '[[/'
                    && substr($rest, $nlLen, 2) !== '= ') {
                    $brTok = $this->wiki->addToken($this->rule, array('type' => 'explicit_br_no_nl'));
                    $nlTok = $this->wiki->addToken($this->rule, array('type' => 'explicit_raw_nl'));
                    $this->wiki->tokens[$endKey][1]['trail'] = "\n";
                    $source = substr($source, 0, $afterEnd) . $brTok . $nlTok . substr($rest, $nlLen);
                    continue;
                }
            }
        }

        return $source;
    }

    /**
     * Returns true when a paired start/end token of $ruleName is open before
     * byte offset $offset in $source.
     */
    protected function hasOpenTokenBefore($source, $offset, $ruleName)
    {
        if ($offset <= 0) {
            return false;
        }
        $prefix = substr($source, 0, $offset);
        if (strpos($prefix, $this->wiki->delim) === false) {
            return false;
        }
        $depth = 0;
        foreach (Text_Wiki_Internal_TokenStream::findAllIds($prefix, $this->wiki->delim) as $tid) {
            $tok = isset($this->wiki->tokens[$tid]) ? $this->wiki->tokens[$tid] : null;
            if ($tok !== null && $tok[0] === $ruleName) {
                $type = Text_Wiki_Internal_TokenTraits::tokenType($tok);
                if ($type === 'start') {
                    $depth++;
                } elseif ($type === 'end' && $depth > 0) {
                    $depth--;
                }
            }
        }
        return ($depth > 0);
    }

    /**
     * Parses and normalizes attributes for [[ul]], [[ol]], and [[li]] per live
     * Wikidot's allowlist (probes muse-probe-refgaps-listblocks-p06 and p07).
     */
    protected function buildListAttrs($attrStr)
    {
        if (trim($attrStr) === '') {
            return array();
        }
        return Text_Wiki_Internal_WikidotAttrNormalizer::parseStandardAttrs(
            $this->parseRule->getAttrs($attrStr),
            array(
                'keep_empty_data'                => true,
                'delim'                          => $this->wiki->delim,
                'normalize_id_controls'          => true,
                'strip_esc_and_del'              => true,
                'check_u_prefix_after_normalize' => true,
            )
        );
    }
}

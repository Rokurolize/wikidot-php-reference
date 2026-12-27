<?php

require_once __DIR__ . '/../../Internal/TokenTraits.php';
require_once __DIR__ . '/../../Internal/TokenStream.php';

/**
 * 
 * Parses for paragraph blocks.
 * 
 * @category Text
 * 
 * @package Text_Wiki
 * 
 * @author Paul M. Jones <pmjones@php.net>
 * @author Michal Frackowiak
 * 
 * @license LGPL
 * 
 * @version $Id$
 * 
 */

/**
 * 
 * Parses for paragraph blocks.
 * 
 * This class implements a Text_Wiki rule to find sections of the source
 * text that are paragraphs.  A para is any line not starting with a token
 * delimiter, followed by two newlines.
 *
 * Live Wikidot's scored alias openers (`[[span_]]` and its `[[a_]]` sibling)
 * are owned at the paragraph layer: ftml's `parsing/paragraph` module joins
 * the line-break runs on both sides of a paired scored opener and removes the
 * paragraph wrapper when the joined run is only that span (see its
 * `wikidot_scored_alias_open_joins_previous_line`,
 * `wikidot_scored_close_joins_late_line` and
 * `wikidot_current_ends_with_scored_alias` helpers), and live probe
 * muse-probe-r2contain-span-p20 plus this stage's p08/p11/p17 settle the same
 * shape. Original Wikidot had no handling for the scored form at all. The paragraph
 * rule now builds the Span token pair by reusing the existing Span rule's
 * `process()` (so the attribute grammar is not duplicated here), removes the
 * adjacent break runs, and suppresses its wrapper for a run that is only a
 * scored span. The whitespace-run collapse inside text is deliberately NOT
 * done here: live collapses a tab to one space even inside a scored span with
 * no `<p>` wrapper (probe p02), so that surface belongs to Stage 2
 * purifyHtml, not to paragraph formation.
 *
 * @category Text
 * 
 * @package Text_Wiki
 * 
 * @author Paul M. Jones <pmjones@php.net>
 * @author Michal Frackowiak
 * 
 */

class Text_Wiki_Parse_Paragraph extends Text_Wiki_Parse {
     
    /**
     * 
     * The regular expression used to find source text matching this
     * rule.
     * 
     * @access public
     * 
     * @var string
     * 
     */
     
    public $regex = "/^.*?\n\s*?\n/m";
    
    public $conf = array(
        'skip' => array('blockquote', // are we sure about this one?
 'code', 'clearfloat', 
            'heading', 'horiz', 'separator', 'deflist', 'table', 
            'tableadv', 'list', 'toc', 'center', 
            'tabview', 'div', 'divalign', 'divalignleft', 
            'divalignright', 'divaligncenter', 
            'divalignjustify', 'collapsible', 'note', 
            'math', 'module', 'module654', 
            'footnoteblock', 'footnoteitem', 
            'bibliography', 'bibitem', 'gallery', 
            'image'));

    function parse()
    {
        // An advanced table separates itself from the text around it, whatever line it starts on.
        $this->wiki->source = preg_replace_callback(
            '/' . $this->wiki->delim . '(\d+)' . $this->wiki->delim . '/',
            function ($m) {
                $token = $this->wiki->tokens[(int) $m[1]];
                if ($token[0] !== 'Tableadv' || !in_array($token[1]['type'], array('start', 'end'), true)) {
                    return $m[0];
                }
                return $token[1]['type'] === 'start' ? "\n\n" . $m[0] : $m[0] . "\n\n";
            },
            $this->wiki->source
        );
        parent::parse();
    }

    function process($matches)
    {
        $run = $matches[0];
        $text = trim($run);
        if ($text === '') {
            return '';
        }
        // A block anywhere in the text keeps it bare. Explicit lists and alignment are no blocks here; Tidy takes them out of the paragraph.
        preg_match_all('/' . $this->wiki->delim . '(\d+)' . $this->wiki->delim . '/', $run, $m);
        $tokens = array_map(fn($id) => $this->wiki->tokens[(int) $id], $m[1]);
        // REFCORR151: a list followed only by a size that is still open when the run ends stays bare as well.
        $types = implode(' ', array_map(fn($token) => $token[0] === 'Newline' ? '' : ($token[0] . ':' . ($token[1]['type'] ?? '')), $tokens));
        if (preg_match('/^List:explicit_.*List:explicit_list_end(?: |List:explicit_(?:br|raw)\w*)*Size:start(?: |List:explicit_(?:br|raw)\w*)*$/', $types) === 1) {
            return $run;
        }
        foreach ($tokens as $token) {
            if (!str_starts_with($token[1]['type'] ?? '', 'explicit_') && !in_array($token[0], array('Divalign', 'Separator'), true) && in_array(strtolower($token[0]), $this->getConf('skip', array()), true)) {
                return $run;
            }
        }
        return $this->wiki->addToken($this->rule, array('type' => 'start')) . $text
            . $this->wiki->addToken($this->rule, array('type' => 'end')) . "\n\n";
    }
}

<?php
require_once __DIR__ . '/../../Internal/WikidotLineBoundaryPolicy.php';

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


    function process($matches)
    {
        $run = $matches[0];
        $text = wikidotLineBoundaryTrim($run);
        if (wikidotLineBoundaryIsBlank($text)) {
            return '';
        }
        // A block anywhere in the text keeps it bare. Explicit lists and alignment are no blocks here; Tidy takes them out of the paragraph.
        preg_match_all('/' . $this->wiki->delim . '(\d+)' . $this->wiki->delim . '/', $run, $m);
        $tokens = array_map(fn($id) => $this->wiki->tokens[(int) $id], $m[1]);
        foreach ($tokens as $token) {
            if (!str_starts_with($token[1]['type'] ?? '', 'explicit_') && !in_array($token[0], array('Divalign', 'Separator'), true) && in_array(strtolower($token[0]), $this->getConf('skip', array()), true)) {
                return $run;
            }
        }
        return $this->wiki->addToken($this->rule, array('type' => 'start')) . $text
            . $this->wiki->addToken($this->rule, array('type' => 'end')) . "\n\n";
    }
}

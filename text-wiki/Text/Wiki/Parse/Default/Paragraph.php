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


    /**
     * Linear equivalent of the anchored one-line paragraph regex. A match
     * is a line followed immediately by a blank or whitespace-only line.
     */
    function parse()
    {
        $source = $this->wiki->source;
        $length = strlen($source);
        $out = '';
        $copyFrom = 0;
        $lineStart = 0;
        while ($lineStart < $length) {
            $lineEnd = strpos($source, "\n", $lineStart);
            if ($lineEnd === false) {
                break;
            }
            $blankEnd = $lineEnd + 1;
            while ($blankEnd < $length && strpos(" \t\r\x0b\x0c", $source[$blankEnd]) !== false) {
                $blankEnd++;
            }
            if ($blankEnd < $length && $source[$blankEnd] === "\n") {
                $match = substr($source, $lineStart, $blankEnd + 1 - $lineStart);
                $out .= substr($source, $copyFrom, $lineStart - $copyFrom);
                $out .= $this->process(array($match));
                $copyFrom = $blankEnd + 1;
                $lineStart = $copyFrom;
            } else {
                $lineStart = $lineEnd + 1;
            }
        }
        $this->wiki->source = $out . substr($source, $copyFrom);
    }

    function process($matches)
    {
        $run = $matches[0];
        $text = wikidotLineBoundaryTrim($run);
        if (wikidotLineBoundaryIsBlank($text)) {
            return '';
        }
        // A block anywhere in the text keeps it bare. Explicit lists and alignment are no blocks here; Tidy takes them out of the paragraph.
        $tokens = array();
        if (!Text_Wiki::isLiteralParseDelimiter($this->wiki->delim)
            || strpos($run, $this->wiki->delim) !== false) {
            preg_match_all('/' . $this->wiki->delim . '(\d+)' . $this->wiki->delim . '/', $run, $m);
            $tokens = array_map(fn($id) => $this->wiki->tokens[(int) $id], $m[1]);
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

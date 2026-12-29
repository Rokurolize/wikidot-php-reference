<?php

/**
 * 
 * Parses for modules.
 * 
 * @category Text
 * 
 * @package Text_Wiki
 * 
 * @author Michal Frackowiak
 * 
 * @license LGPL
 * 
 * @version $Id$
 * 
 */

/**
 * 
 * Parses for modules.
 *
 * @category Text
 * 
 * @package Text_Wiki
 * 
 * @author Michal Frackowiak
 * 
 */

class Text_Wiki_Parse_Module extends Text_Wiki_Parse {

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
    
    // The closer must start a line (REFCORR29), and a module without a body
    // leaves it as text.
    public $regex = "/^\[\[module\s+([a-z0-9_\-\/]+)(\s+.*?)?\]\]\s*\n(?:(.+?)^\[\[\/module\]\])?/ism";

    /**
     * 
     * Generates a token entry for the matched text.  Token options are:
     * 
     * 'text' => The full matched text, not including the <code></code> tags.
     * 
     * @access public
     *
     * @param array &$matches The array of matches from parse().
     *
     * @return A delimited token number to be used as a placeholder in
     * the source text.
     *
     */
    
    function parse() {
        
        do {
            $oldText = ($this->wiki->source);
            if ($this->regex) {
                $this->wiki->source = preg_replace_callback($this->regex, array($this, 'process'), $this->wiki->source);
            }
        } while ($oldText !== $this->wiki->source);
    }

    function process($matches) {
        $rawBody = Text_Wiki_Internal_WikidotLineBodyScanner::body($matches, 3, function ($body) { return $body; });
        if ($this->textHasTokenRule($rawBody, 'Html') || $this->textHasTokenRule($rawBody, 'Module')) {
            $moduleName = trim($matches[1]);
            $attr = trim($matches[2]);
            $options = array('moduleName' => $moduleName, 'attr' => $attr,
                'module_body' => '');
            $closer = substr($matches[0], -11);
            return "\n\n" . $this->wiki->addToken($this->rule, $options) . "\n\n"
                . $rawBody . $closer;
        }

        // REFCORR425: a body that holds code is printed after the module, with its closer, even if it also has another module opener.
        if ($this->textHasTokenRule($rawBody, 'Code')) {
            $options = array('moduleName' => trim($matches[1]), 'attr' => trim($matches[2]),
                'module_body' => Text_Wiki_Internal_WikidotLineBodyScanner::body($matches, 3, function ($body) { return trim($this->unquoteFormLines($body)); }));
            return "\n\n" . $this->wiki->addToken($this->rule, $options) . "\n\n"
                . $rawBody . substr($matches[0], -strlen('[[/module]]'));
        }

        // check if not containing another module!!!
        $con = $matches[0];
        
        if (preg_match_all('/^\[\[module\s+([a-z0-9_\-\/]+)(\s+.*?)?\]\]/smi', $con, $dummy) > 1) {
            // Module654 claims the outer opener. A nested opener inside a line is body text.
            return preg_replace('/^\[\[module/', '[[module654', $con);
        }
        
        $moduleName = trim($matches[1]);
        
        // are there additional attribute arguments?
        $attr = trim($matches[2] ?? '');
        
        $body = Text_Wiki_Internal_WikidotLineBodyScanner::body($matches, 3, function ($value) { return trim($this->unquoteFormLines($value)); }); // optional module "body" between tags

        $options = array('moduleName' => $moduleName, 'attr' => $attr, 
            'module_body' => $body);

        return "\n\n" . $this->wiki->addToken($this->rule, $options) . "\n\n";
    }
}

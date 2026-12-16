<?php

/**
 * 
 * Creates a collapsible content block.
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
 * Creates a collapsible content block.
 *
 * @category Text
 * 
 * @package Text_Wiki
 * 
 * @author Michal Frackowiak
 * 
 */

class Text_Wiki_Parse_Collapsible extends Text_Wiki_Parse {

    private $collapsibleCount = 0;
    function parse()
    {
        $this->collapsibleCount = 0;
        parent::parse();
    }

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
    
    public $regex = '/((?:\xFF\d+\xFF)+)?(\n)?\[\[collapsible(\s.*?)?\]\](.*?)\[\[\/collapsible\]\]((?:\xFF\d+\xFF)+)? */msi';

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
    
    function process($matches) {
        
        $content = $matches[4];

        // Keep outer Size tokens in source order. Tidy carries formatting
        // into the fold links and body across paragraph ends (REFCORR366).
        $q = preg_quote($this->wiki->delim, '/');
        $firstLine = preg_split('/\r\n|\r|\n/', $content, 2)[0];
        if (preg_match_all('/' . $q . '(\d+)' . $q . '/', $firstLine, $htokens)) {
            $firstLineIds = array_flip($htokens[1]);
            foreach ($htokens[1] as $hid) {
                $htok = isset($this->wiki->tokens[(int)$hid])
                    ? $this->wiki->tokens[(int)$hid] : null;
                if ($htok && $htok[0] === 'Heading'
                    && isset($htok[1]['type']) && $htok[1]['type'] === 'end'
                    && !isset($firstLineIds[(string)((int)$hid - 1)])) {
                    $this->wiki->tokens[(int)$hid][1]['collapsible_crossing'] = true;
                }
            }
        }

        $attr = $this->getAttrs(trim($matches[3]));

        $options = array('args' => $attr, 'type' => 'start',
            'count' => $this->collapsibleCount);
        $start = $this->wiki->addToken($this->rule, $options);

        $end = $this->wiki->addToken($this->rule, array(
            'args' => $attr, 'type' => 'end',
            'count' => $this->collapsibleCount));
        $this->collapsibleCount++;
        $trailing = $matches[5] ?? '';
        return $matches[1] . $matches[2] . $matches[2] . $start . "\n\n" . $content . "\n\n" . $end . $trailing;
    
    }

}

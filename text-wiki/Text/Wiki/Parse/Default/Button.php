<?php
require_once __DIR__ . '/../../Internal/WikidotAttributePolicy.php';

/**
 * 
 * Creates a button, e.g. edit, history etc.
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
 * Creates a button, e.g. edit, history etc.
 *
 * @category Text
 * 
 * @package Text_Wiki
 * 
 * @author Michal Frackowiak
 * 
 */
class Text_Wiki_Parse_Button extends Text_Wiki_Parse {

    public $regex = '/\[\[button\s+([a-z0-9\-_]+)(?:\s+(.+?))?\]\]/is';

    function process($matches)
    {
        $rawType = $matches[1];
        $type = str_replace("_", "-", $rawType);
        $attrString = wikidotAttributeTrim($matches[2] ?? '');
        $options = array();
        // REFCORR124 (#189) / REFCORR139 (#249) / REFCORR296 (#857):
        // `[[button set-tags +a -b text="..."]]` carries positional +/- tag
        // modifiers before standard key="value" attributes, rejecting HTML/JS
        // metacharacters (<, >, &, ') in tag tokens. Live only applies this
        // branch to the hyphenated `set-tags` spelling, not `set_tags`.
        if (strtolower($rawType) === 'set-tags' && $attrString !== '') {
            if (preg_match('/^((?:[+-][^\s="\'&<>]+(?:\s+|$))+)(.*)$/s', $attrString, $tagMatch)) {
                $options['set_tags'] = wikidotAttributeTrim($tagMatch[1]);
                $attrString = wikidotAttributeTrim($tagMatch[2]);
            }
        }
        $attr = $this->getAttrs($attrString);
        
        $options += Text_Wiki_Internal_WikidotAttributePolicy::select($attr, Text_Wiki_Internal_WikidotAttributePolicy::BUTTON);
        
        $options['type'] = $type;
        
        return $this->wiki->addToken($this->rule, $options);
        
    }
}

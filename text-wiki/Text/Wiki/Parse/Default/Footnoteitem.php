<?php

/**
* 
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
* An item within the footnoteblock.
*
* @category Text
* 
* @package Text_Wiki
* 
* @author Michal Frackowiak
* 
*/

class Text_Wiki_Parse_Footnoteitem extends Text_Wiki_Parse {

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

    public $regex = null;

    // No process(): this rule never scans source ($regex above is null, so
    // the base parse() is a no-op). Footnoteitem tokens are emitted only by
    // Footnoteblock, which borrows this rule's name via $fni->rule.
}

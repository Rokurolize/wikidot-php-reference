<?php
// vim: set expandtab tabstop=4 shiftwidth=4 softtabstop=4:
/**
 * Parse structured wiki text and render into arbitrary formats such as XHTML.
 *
 * PHP versions 4 and 5
 *
 * @category   Text
 * @package    Text_Wiki
 * @author     Paul M. Jones <pmjones@php.net>
 * @author Michal Frackowiak
 * @license    http://www.gnu.org/copyleft/lesser.html  LGPL License 2.1
 * @version    $Id$
 * @link       http://pear.php.net/package/Text_Wiki
 */

/**
 * The baseline abstract parser class.
 */
require_once __DIR__.'/Wiki/Parse.php';
/**
 * The baseline abstract render class.
 */
require_once __DIR__.'/Wiki/Render.php';
/**
 * Stage 2 HTML recovery and libtidy FFI purification subsystem.
 */
require_once __DIR__.'/Wiki/Internal/Stage2Purifier.php';

/**
 * Parse structured wiki text and render into arbitrary formats such as XHTML.
 *
 * This is the "master" class for handling the management and convenience
 * functions to transform Wiki-formatted text.
 *
 * @category   Text
 * @package    Text_Wiki
 * @author     Paul M. Jones <pmjones@php.net>
 * @author Michal Frackowiak
 * @license    http://www.gnu.org/copyleft/lesser.html  LGPL License 2.1
 * @version    Release: @package_version@
 * @link       http://pear.php.net/package/Text_Wiki
 */
class Text_Wiki {

    /**
    *
    * The default list of rules, in order, to apply to the source text.
    *
    * @access public
    *
    * @var array
    *
    */

    // PARITY-INVARIANT: Tier 4 — Do not reorder, merge, or remove entries in
    // $rules; rule application order governs token allocation, cross-rule
    // shielding, and live Wikidot parity (requires a live-backed REFCORR round).
    public $rules = array(
    		'Include',
        'Prefilter',
        'Delimiter',
       // 'Moduledelimiter',
        'Code',
        'Form',
        'Raw',
        'Rawold',
        'Html',
        'Modulepre',
        'Module',
        'Module654',
       
    	'Iftags',
    
        'Comment',
        // REFCORR19 F10: evaluate [[#expr]] / [[#ifexpr]] before the inline
        // rules so branch text is still parsed as wikitext.
        'Expr',
        'Ifexpr',
        'Iframe',
    	'Date',
        'Math',
        
        'Concatlines',
        
        'Freelink',
        'Equationreference',
        'Footnote',
        'Footnoteitem',
        'Footnoteblock',
        'Bibitem',
        'Bibliography',
        'Bibcite',
 //       'Function',
        'Divprefilter',
 //       'Embed',
        'Anchor',
        'User',
        'Blockquote',
        'Heading',
        'Toc',
        'Horiz',
        'Separator',
        'Clearfloat',
        'Break',
        'Anchorlink',
        'Span',
        'Size',
        'Div',
        'Divalign',
        'Collapsible',
        'Tabview',
        'Note',
        'Gallery',
        'List',
        'Deflist',
        'Table',
        'Tableadv',
        'Button',
        'Image',
        'Embed',
        'Social',
        'File',
 //       'Phplookup',
        'Center',
        'Newline',
        'Paragraph' ,
        // REFCORR258 (#704): live Wikidot runs Mathinline immediately after
        // Paragraph and before Url/Email (verified by live token IDs in
        // rc258-01..12 where Mathinline receives token 3 even after earlier
        // Url/Email tokens, and token 4/5 after Raw/two Paragraphs).
        'Mathinline',
        'Url',
        'Email',
        'Interwiki',
      //  'Wikilink',
        'Colortext',
        'Strong',
       // 'Bold',
        'Emphasis',
        //'Italic',
        'Underline',
        'Strikethrough',
        'Tt',
        'Superscript',
        'Subscript',
        'Typography',
        'Tighten'
    );

    /**
    *
    * The list of rules to not-apply to the source text.
    *
    * @access public
    *
    * @var array
    *
    */

    // REFCORR19 F2: the Html rule is active again so [[html]] blocks can be
    // modeled as live's html-block-iframe instead of literal source text.
    public $disable = array(
    );

    /**
    *
    * Custom configuration for rules at the parsing stage.
    *
    * In this array, the key is the parsing rule name, and the value is
    * an array of key-value configuration pairs corresponding to the $conf
    * property in the target parsing rule.
    *
    * For example:
    *
    * <code>
    * $parseConf = array(
    *     'Include' => array(
    *         'base' => '/path/to/scripts/'
    *     )
    * );
    * </code>
    *
    * Note that most default rules do not need any parsing configuration.
    *
    * @access public
    *
    * @var array
    *
    */

    public $parseConf = array();

    /**
    *
    * Custom configuration for rules at the rendering stage.
    *
    * Because rendering may be different for each target format, the
    * first-level element in this array is always a format name (e.g.,
    * 'Xhtml').
    *
    * Within that first level element, the subsequent elements match the
    * $parseConf format. That is, the sub-key is the rendering rule name,
    * and the sub-value is an array of key-value configuration pairs
    * corresponding to the $conf property in the target rendering rule.
    *
    * @access public
    *
    * @var array
    *
    */

    public $renderConf = array(
        'Docbook' => array(),
        'Latex' => array(),
        'Pdf' => array(),
        'Plain' => array(),
        'Rtf' => array(),
        'Xhtml' => array(),
        'Xhtmleditable' => array()
    );

    /**
    *
    * Custom configuration for the output format itself.
    *
    * Even though Text_Wiki will render the tokens from parsed text,
    * the format itself may require some configuration.  For example,
    * RTF needs to know font names and sizes, PDF requires page layout
    * information, and DocBook needs a section hierarchy.  This array
    * matches the $conf property of the the format-level renderer
    * (e.g., Text_Wiki_Render_Xhtml).
    *
    * In this array, the key is the rendering format name, and the value is
    * an array of key-value configuration pairs corresponding to the $conf
    * property in the rendering format rule.
    *
    * @access public
    *
    * @var array
    *
    */

    public $formatConf = array(
        'Docbook' => array(),
        'Latex' => array(),
        'Pdf' => array(),
        'Plain' => array(),
        'Rtf' => array(),
        'Xhtml' => array(),
        'Xhtmleditable' => array()
    );

    /**
    *
    * The delimiter for token numbers of parsed elements in source text.
    *
    * @access public
    *
    * @var string
    *
    */

    public $delim = "\xFF";

    /**
    *
    * The tokens generated by rules as the source text is parsed.
    *
    * As Text_Wiki applies rule classes to the source text, it will
    * replace portions of the text with a delimited token number.  This
    * is the array of those tokens, representing the replaced text and
    * any options set by the parser for that replaced text.
    *
    * The tokens array is sequential; each element is itself a sequential
    * array where element 0 is the name of the rule that generated the
    * token, and element 1 is an associative array where the key is an
    * option name and the value is an option value.
    *
    * @access private
    *
    * @var array
    *
    */

    public $tokens = array();

    /**
    *
    * The next token id for this document. Token numbering is document-local:
    * a fresh parse starts at one even when several independent documents are
    * rendered in one PHP process. Original Wikidot kept this counter in a function
    * static, which leaked numbering across batch cases and made placeholder
    * digits visible in Email and Date output diverge from live.
    *
    * @access public
    *
    * @var int
    *
    */

    public $nextTokenId = 1;

    /**
    *
    * REFCORR6 C-SUSPECT3-1: the exact authored source span each token
    * claimed, keyed by the same id as $tokens, as passed by the
    * claiming rule's addToken call. Kept parallel to $tokens rather
    * than stored inside a token entry so the compared [rule, options]
    * wire shape stays byte-identical for every stage and CAPSTONE.
    * Only Mathinline reads it, when it expands placeholders back to
    * their original source text. A rule that does not supply a span
    * has no entry here and Mathinline falls back to option values.
    *
    * @access public
    *
    * @var array
    *
    */

    public $tokenSource = array();

    /**
    *
    * The source text to which rules will be applied.
    *
    * This text will be transformed in-place, which means that it will
    * change as the rules are applied.
    *
    * @access private
    *
    * @var string
    *
    */

    public $source = '';

    /**
    *
    * Array of rule parsers.
    *
    * Text_Wiki creates one instance of every rule that is applied to
    * the source text; this array holds those instances.  The array key
    * is the rule name, and the array value is an instance of the rule
    * class.
    *
    * @access private
    *
    * @var array
    *
    */

    public $parseObj = array();

    /**
    *
    * Array of rule renderers.
    *
    * Text_Wiki creates one instance of every rule that is applied to
    * the source text; this array holds those instances.  The array key
    * is the rule name, and the array value is an instance of the rule
    * class.
    *
    * @access private
    *
    * @var array
    *
    */

    public $renderObj = array();

    /**
    *
    * Array of format renderers.
    *
    * @access private
    *
    * @var array
    *
    */

    public $formatObj = array();

    /**
    *
    * Array of paths to search, in order, for parsing and rendering rules.
    *
    * @access private
    *
    * @var array
    *
    */

    public $path = array(
        'parse' => array(),
        'render' => array()
    );

	/**
	 * Storage for temporary variables.
	 */
	public $store = array();

	public $vars = array();
	
	/**
	 * Stores format while processing the source.
	 */
	public $currentFormat;

    /**
     * Normalized format name for currently cached $this->renderObj entries.
     *
     * @var string|null
     */
    private $_renderObjFormat = null;

    /**
     * Parse rules that must be freshly instantiated per parse() call
     * (e.g. legacy pre-snapshot-123 Tabview copies overlaid by historical
     * conformance verifiers that do not reset per-document counters).
     *
     * @var array
     */
    private $_nonReusableParseRules = array();

    /**
    *
    * The directory separator character.
    *
    * @access private
    *
    * @var string
    *
    */

    public $_dirSep = DIRECTORY_SEPARATOR;

    /**
    *
    * Constructor.
    *
    * @access public
    *
    * @param array $rules The set of rules to load for this object.
    *
    */

    function __construct($rules = null)
    {
        if (is_array($rules)) {
            $this->rules = $rules;
        }

        $this->addPath(
            'parse',
            $this->fixPath(dirname(__FILE__)) . 'Wiki/Parse/Default/'
        );

        $this->addPath(
            'render',
            $this->fixPath(dirname(__FILE__)) . 'Wiki/Render/'
        );

    }

    /**
    *
    * Set parser configuration for a specific rule and key.
    *
    * @access public
    *
    * @param string $rule The parse rule to set config for.
    *
    * @param array|string $arg1 The full config array to use for the
    * parse rule, or a conf key in that array.
    *
    * @param string $arg2 The config value for the key.
    *
    * @return void
    *
    */

    function setParseConf($rule, $arg1, $arg2 = null)
    {
        $rule = ucwords(strtolower($rule));

        if (! isset($this->parseConf[$rule])) {
            $this->parseConf[$rule] = array();
        }

        // if first arg is an array, use it as the entire
        // conf array for the rule.  otherwise, treat arg1
        // as a key and arg2 as a value for the rule conf.
        if (is_array($arg1)) {
            $this->parseConf[$rule] = $arg1;
        } else {
            $this->parseConf[$rule][$arg1] = $arg2;
        }
        unset($this->parseObj[$rule]);
    }

    /**
    *
    * Get parser configuration for a specific rule and key.
    *
    * @access public
    *
    * @param string $rule The parse rule to get config for.
    *
    * @param string $key A key in the conf array; if null,
    * returns the entire conf array.
    *
    * @return mixed The whole conf array if no key is specified,
    * or the specific conf key value.
    *
    */

    function getParseConf($rule, $key = null)
    {
        $rule = ucwords(strtolower($rule));

        // the rule does not exist
        if (! isset($this->parseConf[$rule])) {
            return null;
        }

        // no key requested, return the whole array
        if (is_null($key)) {
            return $this->parseConf[$rule];
        }

        // does the requested key exist?
        if (isset($this->parseConf[$rule][$key])) {
            // yes, return that value
            return $this->parseConf[$rule][$key];
        } else {
            // no
            return null;
        }
    }

    /**
    *
    * Set renderer configuration for a specific format, rule, and key.
    *
    * @access public
    *
    * @param string $format The render format to set config for.
    *
    * @param string $rule The render rule to set config for in the format.
    *
    * @param array|string $arg1 The config array, or the config key
    * within the render rule.
    *
    * @param string $arg2 The config value for the key.
    *
    * @return void
    *
    */

    function setRenderConf($format, $rule, $arg1, $arg2 = null)
    {
        $format = ucwords(strtolower($format));
        $rule = ucwords(strtolower($rule));

        if (! isset($this->renderConf[$format])) {
            $this->renderConf[$format] = array();
        }

        if (! isset($this->renderConf[$format][$rule])) {
            $this->renderConf[$format][$rule] = array();
        }

        // if first arg is an array, use it as the entire
        // conf array for the render rule.  otherwise, treat arg1
        // as a key and arg2 as a value for the render rule conf.
        if (is_array($arg1)) {
            $this->renderConf[$format][$rule] = $arg1;
        } else {
            $this->renderConf[$format][$rule][$arg1] = $arg2;
        }
        unset($this->renderObj[$rule]);
    }

    /**
    *
    * Get renderer configuration for a specific format, rule, and key.
    *
    * @access public
    *
    * @param string $format The render format to get config for.
    *
    * @param string $rule The render format rule to get config for.
    *
    * @param string $key A key in the conf array; if null,
    * returns the entire conf array.
    *
    * @return mixed The whole conf array if no key is specified,
    * or the specific conf key value.
    *
    */

    function getRenderConf($format, $rule, $key = null)
    {
        $format = ucwords(strtolower($format));
        $rule = ucwords(strtolower($rule));

        if (! isset($this->renderConf[$format]) ||
            ! isset($this->renderConf[$format][$rule])) {
            return null;
        }

        // no key requested, return the whole array
        if (is_null($key)) {
            return $this->renderConf[$format][$rule];
        }

        // does the requested key exist?
        if (isset($this->renderConf[$format][$rule][$key])) {
            // yes, return that value
            return $this->renderConf[$format][$rule][$key];
        } else {
            // no
            return null;
        }

    }

    /**
    *
    * Set format configuration for a specific rule and key.
    *
    * @access public
    *
    * @param string $format The format to set config for.
    *
    * @param string $key The config key within the format.
    *
    * @param string $val The config value for the key.
    *
    * @return void
    *
    */

    function setFormatConf($format, $arg1, $arg2 = null)
    {
        if (! is_array($this->formatConf[$format])) {
            $this->formatConf[$format] = array();
        }

        // if first arg is an array, use it as the entire
        // conf array for the format.  otherwise, treat arg1
        // as a key and arg2 as a value for the format conf.
        if (is_array($arg1)) {
            $this->formatConf[$format] = $arg1;
        } else {
            $this->formatConf[$format][$arg1] = $arg2;
        }
        unset($this->formatObj[$format]);
    }

    /**
    *
    * Get configuration for a specific format and key.
    *
    * @access public
    *
    * @param string $format The format to get config for.
    *
    * @param mixed $key A key in the conf array; if null,
    * returns the entire conf array.
    *
    * @return mixed The whole conf array if no key is specified,
    * or the specific conf key value.
    *
    */

    function getFormatConf($format, $key = null)
    {
        // the format does not exist
        if (! isset($this->formatConf[$format])) {
            return null;
        }

        // no key requested, return the whole array
        if (is_null($key)) {
            return $this->formatConf[$format];
        }

        // does the requested key exist?
        if (isset($this->formatConf[$format][$key])) {
            // yes, return that value
            return $this->formatConf[$format][$key];
        } else {
            // no
            return null;
        }
    }

    /**
    *
    * Inserts a rule into to the rule set.
    *
    * @access public
    *
    * @param string $name The name of the rule.  Should be different from
    * all other keys in the rule set.
    *
    * @param string $tgt The rule after which to insert this new rule.  By
    * default (null) the rule is inserted at the end; if set to '', inserts
    * at the beginning.
    *
    * @return void
    *
    */

    function insertRule($name, $tgt = null)
    {
        $name = ucwords(strtolower($name));
        if (! is_null($tgt)) {
            $tgt = ucwords(strtolower($tgt));
        }

        // does the rule name to be inserted already exist?
        if (in_array($name, $this->rules)) {
            // yes, return
            return null;
        }

        // the target name is not null, and not '', but does not exist
        // in the list of rules. this means we're trying to insert after
        // a target key, but the target key isn't there.
        if (! is_null($tgt) && $tgt != '' &&
            ! in_array($tgt, $this->rules)) {
            return false;
        }

        // if $tgt is null, insert at the end.  We know this is at the
        // end (instead of resetting an existing rule) becuase we exited
        // at the top of this method if the rule was already in place.
        if (is_null($tgt)) {
            $this->rules[] = $name;
            return true;
        }

        // save a copy of the current rules, then reset the rule set
        // so we can insert in the proper place later.
        // where to insert the rule?
        if ($tgt == '') {
            // insert at the beginning
            array_unshift($this->rules, $name);
            return true;
        }

        // insert after the named rule
        $tmp = $this->rules;
        $this->rules = array();

        foreach ($tmp as $val) {
            $this->rules[] = $val;
            if ($val == $tgt) {
                $this->rules[] = $name;
            }
        }

        return true;

    }

    /**
    *
    * Delete (remove or unset) a rule from the $rules property.
    *
    * @access public
    *
    * @param string $rule The name of the rule to remove.
    *
    * @return void
    *
    */

    function deleteRule($name)
    {
        $name = ucwords(strtolower($name));
        $key = array_search($name, $this->rules);
        if ($key !== false) {
            unset($this->rules[$key]);
        }
    }

    /**
    *
    * Change from one rule to another in-place.
    *
    * @access public
    *
    * @param string $old The name of the rule to change from.
    *
    * @param string $new The name of the rule to change to.
    *
    * @return void
    *
    */

    function changeRule($old, $new)
    {
        $old = ucwords(strtolower($old));
        $new = ucwords(strtolower($new));
        $key = array_search($old, $this->rules);
        if ($key !== false) {
            $this->rules[$old] = $new;
        }
    }

    /**
    *
    * Enables a rule so that it is applied when parsing.
    *
    * @access public
    *
    * @param string $rule The name of the rule to enable.
    *
    * @return void
    *
    */

    function enableRule($name)
    {
        $name = ucwords(strtolower($name));
        $key = array_search($name, $this->disable);
        if ($key !== false) {
            unset($this->disable[$key]);
        }
    }

    /**
    *
    * Disables a rule so that it is not applied when parsing.
    *
    * @access public
    *
    * @param string $rule The name of the rule to disable.
    *
    * @return void
    *
    */

    function disableRule($name)
    {
        $name = ucwords(strtolower($name));
        $key = array_search($name, $this->disable);
        if ($key === false) {
            $this->disable[] = $name;
        }
    }

    /**
    *
    * Parses and renders the text passed to it, and returns the results.
    *
    * First, the method parses the source text, applying rules to the
    * text as it goes.  These rules will modify the source text
    * in-place, replacing some text with delimited tokens (and
    * populating the $this->tokens array as it goes).
    *
    * Next, the method renders the in-place tokens into the requested
    * output format.
    *
    * Finally, the method returns the transformed text.  Note that the
    * source text is transformed in place; once it is transformed, it is
    * no longer the same as the original source text.
    *
    * @access public
    *
    * @param string $text The source text to which wiki rules should be
    * applied, both for parsing and for rendering.
    *
    * @param string $format The target output format, typically 'xhtml'.
    *  If a rule does not support a given format, the output from that
    * rule is rule-specific.
    *
    * @return string The transformed wiki text.
    *
    */

    function transform($text, $format = 'Xhtml')
    {
    	$this->currentFormat = $format;
        $this->parse($text);
        $out = $this->render($format);
        $this->currentFormat = null;
        return $out;
    }

    /**
    *
    * Sets the $_source text property, then parses it in place and
    * retains tokens in the $_tokens array property.
    *
    * @access public
    *
    * @param string $text The source text to which wiki rules should be
    * applied, both for parsing and for rendering.
    *
    * @return void
    *
    */

    function parse($text)
    {
        // set the object property for the source text
        $this->source = $text;

        // reset the tokens and their REFCORR6 source spans.
        $this->tokens = array();
        $this->tokenSource = array();
        $this->nextTokenId = 1;
        // reset per-transform state so reused Text_Wiki instances are deterministic.
        $this->vars['footnotes'] = array();
        $this->vars['bibitems'] = array();
        $this->vars['bibitemIds'] = array();
        $this->vars['equationsArray'] = array();
        $this->vars['scored_anchors'] = array();
        $this->vars['continued_div_leads'] = array();
        $this->vars['rawCancelOwners'] = array();
        $this->vars['preserveEmptyRawPairParagraphs'] = array();
        $this->vars['externalLinks'] = array();
        $this->vars['internalLinksExist'] = array();
        $this->vars['internalLinksNotExist'] = array();
        $this->vars['inclusions'] = array();
        $this->vars['inclusionsNotExist'] = array();
        unset(
            $this->vars['headline_id'],
            $this->vars['gallery_id'],
            $this->vars['math_id'],
            $this->vars['prefilter_terminal_empty_center']
        );

        // apply the parse() method of each requested rule to the source
        // text.
        foreach ($this->rules as $name) {
            // do not parse the rules listed in $disable
            if (! in_array($name, $this->disable)) {

                // load the parsing object (reuse already-instantiated rule object)
                if (!isset($this->parseObj[$name]) || isset($this->_nonReusableParseRules[$name])) {
                    $this->loadParseObj($name);
                }

                // load may have failed; only parse if
                // an object is in the array now
                if (isset($this->parseObj[$name]) && is_object($this->parseObj[$name])) {
                    $rawStartId = ($name === 'Raw') ? $this->nextTokenId : null;
                    if ($name === 'Tighten') {
                        $this->recordPreserveEmptyRawPairParagraphs();
                    }
                    $this->parseObj[$name]->parse();
                    if ($rawStartId !== null && strpos($this->source, "\xEF\xBF\xBD") !== false) {
                        $this->renumberAngleRawBeforePlainRaw($rawStartId);
                    }
                }
            }
            
        }

        $this->renumberModuleFamilyBeforeRaw();
    }

    /**
     * REFCORR70: live allocates the module-family tokens before the
     * Raw/Rawold/Html family even though those earlier opaque rules must
     * still compose as if they had claimed their atoms first. Keep the
     * original Wikidot parse composition (which the corpus pins extensively) and
     * renumber the finished token stream into live's allocation order.
     * Only delimited token references are rewritten; ordinary numeric
     * option values are untouched.
     */
    // PARITY-INVARIANT: Tier 4 — Do not remove or simplify module-family-before-raw
    // token renumbering/compaction; live allocates Module/Modulepre/Module654 before
    // Raw/Rawold/Html and delimiter-collision probes pin exact token IDs (REFCORR70).
    function renumberModuleFamilyBeforeRaw()
    {
        if (!$this->tokens) {
            return;
        }

        $moduleFamily = array('Modulepre' => 1, 'Module' => 1, 'Module654' => 1);
        $rawFamily = array('Raw' => 2, 'Rawold' => 2, 'Html' => 2);
        $beforeFamily = array(
            'Include' => 0, 'Prefilter' => 0, 'Delimiter' => 0,
            'Code' => 0, 'Form' => 0
        );

        $needsRenumber = false;
        $hasModuleBeforeCompact = false;
        $hasRawBeforeCompact = false;
        foreach ($this->tokens as $token) {
            $rule = isset($token[0]) ? $token[0] : '';
            if (isset($moduleFamily[$rule])) {
                $hasModuleBeforeCompact = true;
            } elseif (isset($rawFamily[$rule])) {
                $hasRawBeforeCompact = true;
            }
        }
        $needsRenumber = $hasModuleBeforeCompact && $hasRawBeforeCompact;
        if (!$needsRenumber) {
            return;
        }

        // In live allocation order the module family claims its body before
        // Raw/Rawold/Html can scan it. The original Wikidot composition used above may
        // already have allocated such an opaque token inside a module body.
        // That token is not reachable from the post-parse source (the module
        // token owns the body), so compact it away and restore the authored
        // body bytes in the owning module option before renumbering. This is
        // allocation-only unless a corrupted delimiter later probes the token
        // numbering, which is exactly the behavior REFCORR70 pins.
        $moduleOwned = array();
        $delim = $this->delim;
        $placeholderRegex = '/' . preg_quote($delim, '/') . '(\d+)'
            . preg_quote($delim, '/') . '/';
        foreach ($this->tokens as $ownerId => $ownerToken) {
            $ownerRule = isset($ownerToken[0]) ? $ownerToken[0] : '';
            if (!isset($moduleFamily[$ownerRule])
                || !isset($ownerToken[1]['module_body'])
                || !is_string($ownerToken[1]['module_body'])) {
                continue;
            }
            if (!preg_match_all($placeholderRegex, $ownerToken[1]['module_body'], $bodyPlaceholders)) {
                continue;
            }
            foreach (array_unique($bodyPlaceholders[1]) as $candId) {
                $candId = intval($candId);
                if (!isset($this->tokens[$candId])) {
                    continue;
                }
                $candRule = isset($this->tokens[$candId][0]) ? $this->tokens[$candId][0] : '';
                if (!isset($rawFamily[$candRule])) {
                    continue;
                }
                $ph = $delim . $candId . $delim;
                if (strpos($this->source, $ph) === false) {
                    $moduleOwned[$candId] = true;
                }
            }
        }
        if ($moduleOwned) {
            foreach ($this->tokens as $ownerId => $ownerToken) {
                if (!isset($ownerToken[1]['module_body'])
                    || !is_string($ownerToken[1]['module_body'])) {
                    continue;
                }
                foreach (array_keys($moduleOwned) as $candId) {
                    if (!isset($this->tokens[$candId])) {
                        continue;
                    }
                    $ph = $this->delim . $candId . $this->delim;
                    if (strpos($ownerToken[1]['module_body'], $ph) === false) {
                        continue;
                    }
                    $replacement = null;
                    if (isset($this->tokenSource[$candId])) {
                        $replacement = $this->tokenSource[$candId];
                    } elseif ($this->tokens[$candId][0] === 'Rawold'
                        && isset($this->tokens[$candId][1]['text'])) {
                        $replacement = '``' . $this->tokens[$candId][1]['text'] . '``';
                    }
                    if ($replacement === null) {
                        unset($moduleOwned[$candId]);
                        continue;
                    }
                    $ownerToken[1]['module_body'] = str_replace(
                        $ph, $replacement, $ownerToken[1]['module_body']);
                }
                $this->tokens[$ownerId] = $ownerToken;
            }
            foreach (array_keys($moduleOwned) as $candId) {
                $ph = $this->delim . $candId . $this->delim;
                foreach ($this->tokens as $token) {
                    if (isset($token[1]) && strpos(serialize($token[1]), $ph) !== false) {
                        unset($moduleOwned[$candId]);
                        break;
                    }
                }
                if (isset($moduleOwned[$candId])) {
                    foreach ($this->tokenSource as $span) {
                        if (is_string($span) && strpos($span, $ph) !== false) {
                            unset($moduleOwned[$candId]);
                            break;
                        }
                    }
                }
            }
            foreach (array_keys($moduleOwned) as $candId) {
                unset($this->tokens[$candId]);
                unset($this->tokenSource[$candId]);
            }
        }

        $buckets = array(0 => array(), 1 => array(), 2 => array(), 3 => array());
        $prevId = -1;
        $keysSorted = true;
        foreach ($this->tokens as $oldId => $token) {
            if ($oldId <= $prevId) {
                $keysSorted = false;
            }
            $prevId = $oldId;
            $rule = isset($token[0]) ? $token[0] : '';
            if (isset($moduleFamily[$rule])) {
                $buckets[1][$oldId] = $token;
            } elseif (isset($rawFamily[$rule])) {
                $buckets[2][$oldId] = $token;
            } elseif (isset($beforeFamily[$rule])) {
                $buckets[0][$oldId] = $token;
            } else {
                $buckets[3][$oldId] = $token;
            }
        }
        if (!$keysSorted) {
            ksort($buckets[0], SORT_NUMERIC);
            ksort($buckets[1], SORT_NUMERIC);
            ksort($buckets[2], SORT_NUMERIC);
            ksort($buckets[3], SORT_NUMERIC);
        }

        $map = array();
        $newTokens = array();
        $newId = 1;
        $anyChanged = false;
        foreach ($buckets as $bucket) {
            foreach ($bucket as $oldId => $token) {
                $map[$oldId] = $newId;
                if ($oldId !== $newId) {
                    $anyChanged = true;
                }
                $newTokens[$newId] = $token;
                $newId++;
            }
        }

        if (!$anyChanged) {
            $this->tokens = $newTokens;
            $this->nextTokenId = $newId;
            return;
        }

        $rewriteString = function ($text) use ($map, $delim) {
            $parts = explode($delim, $text);
            $count = count($parts);
            if ($count < 3) {
                return $text;
            }
            $modified = false;
            $p = 1;
            $limit = $count - 1;
            while ($p < $limit) {
                $seg = $parts[$p];
                if ($seg !== '' && ctype_digit($seg)) {
                    $old = (int)$seg;
                    if (isset($map[$old]) && (string)$map[$old] !== $seg) {
                        $parts[$p] = (string)$map[$old];
                        $modified = true;
                    }
                    $p += 2;
                } else {
                    $p += 1;
                }
            }
            return $modified ? implode($delim, $parts) : $text;
        };

        $rewriteInPlace = function (&$val) use (&$rewriteInPlace, $rewriteString, $delim) {
            if (is_string($val)) {
                if (strpos($val, $delim) !== false) {
                    $val = $rewriteString($val);
                }
            } elseif (is_array($val)) {
                foreach ($val as &$child) {
                    if (is_string($child)) {
                        if (strpos($child, $delim) !== false) {
                            $child = $rewriteString($child);
                        }
                    } elseif (is_array($child)) {
                        $rewriteInPlace($child);
                    }
                }
                unset($child);
            }
        };

        foreach ($newTokens as $id => &$token) {
            if (isset($token[1]) && is_array($token[1])) {
                foreach ($token[1] as &$optVal) {
                    if (is_string($optVal)) {
                        if (strpos($optVal, $delim) !== false) {
                            $optVal = $rewriteString($optVal);
                        }
                    } elseif (is_array($optVal)) {
                        $rewriteInPlace($optVal);
                    }
                }
                unset($optVal);
            } elseif (isset($token[1]) && is_string($token[1]) && strpos($token[1], $delim) !== false) {
                $token[1] = $rewriteString($token[1]);
            }
        }
        unset($token);

        $oldTokenSource = $this->tokenSource;
        $newTokenSource = array();
        if (!empty($oldTokenSource)) {
            foreach ($map as $oldId => $mappedId) {
                if (isset($oldTokenSource[$oldId])) {
                    $span = $oldTokenSource[$oldId];
                    if (is_string($span) && strpos($span, $delim) !== false) {
                        $span = $rewriteString($span);
                    }
                    $newTokenSource[$mappedId] = $span;
                }
            }
        }
        if (!empty($this->vars['preserveEmptyRawPairParagraphs'])) {
            $remappedPreserve = array();
            foreach ($this->vars['preserveEmptyRawPairParagraphs'] as $oldPid => $flag) {
                if (isset($map[$oldPid])) {
                    $remappedPreserve[$map[$oldPid]] = $flag;
                }
            }
            $this->vars['preserveEmptyRawPairParagraphs'] = $remappedPreserve;
        }
        $this->tokenSource = $newTokenSource;
        $this->tokens = $newTokens;
        $this->nextTokenId = $newId;
        if (is_string($this->source) && strpos($this->source, $delim) !== false) {
            $this->source = $rewriteString($this->source);
        }
    }

    /**
    *
    * Render a document whose post-parse text contains a literal U+FFFD.
    *
    * pre() turns every U+FFFD into the delimiter byte, so a literal
    * character is indistinguishable from a placeholder afterwards. This
    * path escapes the same way pre() does, but remembers which delimiter
    * bytes were original placeholders and which were literal characters.
    * A real placeholder is still rendered. One literal delimiter sitting
    * immediately in front of a placeholder leaks that token's fresh-
    * document index (the in-document id minus the document's first id,
    * plus one: live's counter presents the paragraph-end token as 2
    * where a fresh reference document numbers it 1) and does not render
    * the placeholder; every further placeholder with nothing between it
    * and the previous one is swallowed the same way and its index is
    * leaked too, which is how an entire adjacent run merges. The walk
    * stops at the first gap or non-placeholder byte. Any other literal delimiter is dropped.
    * Two or more literal delimiters in a row are dropped without a leak,
    * and the following placeholder still renders. The resulting HTML is
    * the input live's purifyHtml tidy pass repairs: it closes open
    * blocks, drops an empty paragraph, removes a stray end tag, collapses
    * the space a dropped character left behind, and turns a paragraph end
    * trapped inside a heading into the break sequence live serves.
    *
    * @access private
    *
    * @param string $format The already-normalized format name.
    *
    * @return string The repaired XHTML, trimmed the way a page-content
    * capture is stripped.
    *
    */

    // PARITY-INVARIANT: Tier 4 — Do not over-clean literal U+FFFD recovery,
    // origin-tagged delimiter tracking, token-index leak walks, or the Stage 2
    // FFI libtidy repair (R-UFFFD-1 / REFCORR7 / REFCORR66 / REFCORR95).
    function renderLiteralUfffdRecovery($format, $purify = true)
    {
        foreach (array_keys($this->parseObj) as $rule) {
            $this->loadRenderObj($format, $rule);
        }

        $type = HTML_SPECIALCHARS;
        $quotes = ENT_COMPAT | ENT_SUBSTITUTE;
        if (is_object($this->formatObj[$format])) {
            $type = $this->formatObj[$format]->getConf('translate', HTML_ENTITIES);
            $quotes = $this->formatObj[$format]->getConf('quotes', ENT_COMPAT) | ENT_SUBSTITUTE;
            $charset = $this->formatObj[$format]->getConf('charset', 'UTF-8');
        }
        if ($type === HTML_ENTITIES) {
            $src = @htmlentities($this->source, $quotes, $charset);
        } else {
            $src = @htmlspecialchars($this->source, $quotes);
        }
        $src = str_replace("\xEF\xBF\xBD", $this->delim, $src);

        // Rebuild the escaped stream while remembering whether every
        // converted U+FFFD came from an original placeholder delimiter or
        // from authored text. htmlspecialchars() substitutes the invalid
        // 0xFF bytes of real placeholders as U+FFFD, so position arithmetic
        // after escaping cannot recover the distinction.
        $bytes = '';
        $origin = '';
        $raw = $this->source;
        $appendChunk = function ($chunk) use (&$bytes, &$origin, $type, $quotes, $charset) {
            $off = 0;
            $len = strlen($chunk);
            while (($at = strpos($chunk, "\xEF\xBF\xBD", $off)) !== false) {
                $part = substr($chunk, $off, $at - $off);
                $esc = $type === HTML_ENTITIES
                    ? @htmlentities($part, $quotes, $charset)
                    : @htmlspecialchars($part, $quotes);
                $bytes .= $esc;
                $origin .= str_repeat('T', strlen($esc));
                $bytes .= "\xFF";
                $origin .= 'L';
                $off = $at + 3;
            }
            $part = substr($chunk, $off);
            $esc = $type === HTML_ENTITIES
                ? @htmlentities($part, $quotes, $charset)
                : @htmlspecialchars($part, $quotes);
            $bytes .= $esc;
            $origin .= str_repeat('T', strlen($esc));
        };
        $pos = 0;
        while (preg_match('/\xFF([0-9]+)\xFF/', $raw, $pm, PREG_OFFSET_CAPTURE, $pos)) {
            $at = $pm[0][1];
            if ($at > $pos) {
                $appendChunk(substr($raw, $pos, $at - $pos));
            }
            $id = $pm[1][0];
            $bytes .= "\xFF" . $id . "\xFF";
            $origin .= 'O' . str_repeat('D', strlen($id)) . 'O';
            $pos = $at + strlen($pm[0][0]);
        }
        if ($pos < strlen($raw)) {
            $appendChunk(substr($raw, $pos));
        }

        $tokenIds = array_keys($this->tokens);
        $firstTokenId = $tokenIds ? min($tokenIds) : 1;
        $freshIndex = function ($id) use ($firstTokenId) {
            return $id - $firstTokenId + 1;
        };

        $html = '';
        $n = strlen($bytes);
        $i = 0;
        while ($i < $n) {
            if ($bytes[$i] !== "\xFF") {
                $j = $i;
                while ($j < $n && $bytes[$j] !== "\xFF") {
                    $j++;
                }
                $html .= substr($bytes, $i, $j - $i);
                $i = $j;
                continue;
            }

            if ($origin[$i] === 'O') {
                $match = $this->matchOriginalToken($bytes, $origin, $i, $this->tokens);
                if ($match !== null) {
                    $html .= $this->renderTokenId($match['id']);
                    $i = $match['next'];
                } else {
                    $i++;
                }
                continue;
            }

            // A literal followed by digits leading into a real placeholder
            // collides with that placeholder's opening delimiter. When the
            // authored digits name an existing token, live renders that token
            // at the collision point. The scan is local rather than an original Wikidot
            // pair cascade: the placeholder opening consumed as the closing
            // delimiter leaves its document-local digits visible, malformed
            // text remains in place, and later original placeholders still
            // render at their own positions.
            if ($i + 1 < $n && ctype_digit($bytes[$i + 1])) {
                $digitEnd = $i + 1;
                while ($digitEnd < $n && ctype_digit($bytes[$digitEnd])) {
                    $digitEnd++;
                }
                if ($digitEnd < $n && $bytes[$digitEnd] === "\xFF"
                    && ($origin[$digitEnd] === 'O' || $origin[$digitEnd] === 'L')) {
                    $collisionId = (int)substr($bytes, $i + 1, $digitEnd - $i - 1);
                    if (isset($this->tokens[$collisionId])) {
                        $html .= $this->renderTokenId($collisionId);
                        $i = $digitEnd + 1;
                        continue;
                    }
                }
            }

            // A literal delimiter is dropped. When it sits immediately before
            // a real placeholder, live's corrupted scan consumes that
            // placeholder and exposes its document-local index; adjacent real
            // placeholders are consumed into the same run. Two adjacent
            // literal delimiters break the run before it starts.
            if ($i + 1 < $n && $bytes[$i + 1] === "\xFF" && $origin[$i + 1] === 'L') {
                while ($i < $n && $bytes[$i] === "\xFF" && $origin[$i] === 'L') {
                    $i++;
                }
                continue;
            }
            $i++;
            if ($i < $n && $bytes[$i] === "\xFF" && $origin[$i] === 'O') {
                while ($i < $n && $bytes[$i] === "\xFF" && $origin[$i] === 'O') {
                    $match = $this->matchOriginalToken($bytes, $origin, $i, $this->tokens);
                    if ($match === null) {
                        break;
                    }
                    $html .= (string)$freshIndex($match['id']);
                    $i = $match['next'];
                }
                // REFCORR95 (#2499): the closing delimiter of the last consumed
                // original token pairs with an immediately following literal
                // delimiter, cancelling it so a subsequent real placeholder renders.
                if ($i < $n && $bytes[$i] === "\xFF" && $origin[$i] === 'L') {
                    $i++;
                }
            }
        }
        $src = $bytes;

        $this->source = $src;
        return $purify ? $this->purifyRecoveredHtml($html) : $html;
    }

    /**
    *
    * A real placeholder is an original delimiter, digits, and an original
    * delimiter, naming a token this document actually created.
    *
    * @access private
    *
    * @return array|null id and the index just past the closing delimiter.
    *
    */

    function matchOriginalToken($bytes, $origin, $i, $tokens)
    {
        $n = strlen($bytes);
        if ($i >= $n || $bytes[$i] !== $this->delim || $origin[$i] !== 'O') {
            return null;
        }
        $j = $i + 1;
        if ($j >= $n || !ctype_digit($bytes[$j])) {
            return null;
        }
        $k = $j;
        while ($k < $n && ctype_digit($bytes[$k])) {
            $k++;
        }
        if ($k >= $n || $bytes[$k] !== $this->delim || $origin[$k] !== 'O') {
            return null;
        }
        $id = (int)substr($bytes, $j, $k - $j);
        if (!isset($tokens[$id])) {
            return null;
        }
        return array('id' => $id, 'next' => $k + 1);
    }

    /**
    *
    * Render one token id, or nothing when that rule has no renderer.
    *
    * @access private
    *
    * @param int $id The token id.
    *
    * @return string
    *
    */

    function renderTokenId($id)
    {
        $rule = $this->tokens[$id][0];
        $opts = $this->tokens[$id][1];
        if (!isset($this->renderObj[$rule]) || !is_object($this->renderObj[$rule])) {
            return '';
        }
        return $this->renderObj[$rule]->token($opts);
    }

    /**
    *
    * Live's purifyHtml: wrap the fragment, run tidy as XHTML with no
    * indent and no wrap, and return the body. The capture extractor
    * strips the page-content text, so the body is trimmed.
    *
    * @access private
    *
    * @param string $code The unrepaired fragment.
    *
    * @return string
    *
    */

    public function purifyRecoveredHtml($code)
    {
        return Text_Wiki_Internal_Stage2Purifier::purifyRecoveredHtml($code);
    }

    /**
     * Whether the output assembled so far ends in bare non-whitespace text
     * rather than at an element boundary. Used only when a Div-rule start is
     * about to render and the trailing source characters are literal inline
     * text: generated module/error text is harness output, not the authored
     * inline boundary whose byte live's purifyHtml pass owns. Synthetic
     * offline-include error blocks are excluded as Div targets for the same
     * reason.
     */
    function outputEndsWithBareInlineText($html)
    {
        $tagEnd = strrpos($html, '>');
        $text = substr($html, $tagEnd === false ? 0 : $tagEnd + 1);
        return trim($text) !== '';
    }

    /**
    *
    * Stage 2 Tidy purification boundary: applies anchor redistribution across
    * opaque constructs followed by live's libtidy-backed purifyRecoveredHtml().
    *
    * @access public
    *
    * @param string $html Stage 1 raw XHTML fragment.
    *
    * @return string The Stage 2 purified XHTML.
    *
    */

    /**
     * REFCORR126 (#209): record Paragraph start token IDs whose pre-Tighten
     * body consists solely of >=2 empty non-angle Raw tokens separated by
     * horizontal whitespace (`@@@@ @@@@`). Stage 2 libtidy.so.58 drops empty
     * `<p></p>`, whereas live Wikidot retains `<p></p>` for these paragraphs.
     */
    /**
     * REFCORR126 (#208): ensure @<...>@ raw tokens precede @@...@@ raw tokens
     * across the full 1-indexed [$startId, $this->nextTokenId) range (working
     * around Raw::parse()'s 0-indexed count loop that skipped the final Raw token).
     */
    private function renumberAngleRawBeforePlainRaw($startId)
    {
        $angleIds = array();
        $plainIds = array();
        for ($tid = $startId; $tid < $this->nextTokenId; $tid++) {
            if (!isset($this->tokens[$tid]) || $this->tokens[$tid][0] !== 'Raw') {
                continue;
            }
            if (!empty($this->tokens[$tid][1]['angle'])) {
                $angleIds[] = $tid;
            } else {
                $plainIds[] = $tid;
            }
        }
        if (empty($angleIds) || empty($plainIds)) {
            return;
        }
        $oldOrder = array_merge($angleIds, $plainIds);
        $sorted = $oldOrder;
        sort($sorted, SORT_NUMERIC);
        if ($oldOrder === $sorted) {
            return;
        }
        $map = array();
        $newTokens = array();
        $newSources = array();
        foreach ($oldOrder as $idx => $oldId) {
            $newId = $sorted[$idx];
            $map[$oldId] = $newId;
            $newTokens[$newId] = $this->tokens[$oldId];
            if (isset($this->tokenSource[$oldId])) {
                $newSources[$newId] = $this->tokenSource[$oldId];
            }
        }
        foreach ($sorted as $id) {
            $this->tokens[$id] = $newTokens[$id];
            if (isset($newSources[$id])) {
                $this->tokenSource[$id] = $newSources[$id];
            } else {
                unset($this->tokenSource[$id]);
            }
        }
        if (!empty($this->vars['rawCancelOwners'])) {
            $remapped = array();
            foreach ($this->vars['rawCancelOwners'] as $oid => $val) {
                $remapped[isset($map[$oid]) ? $map[$oid] : $oid] = $val;
            }
            $this->vars['rawCancelOwners'] = $remapped;
        }
        $delim = $this->delim;
        $this->source = preg_replace_callback('/' . preg_quote($delim, '/') . '(\d+)' . preg_quote($delim, '/') . '/', function ($m) use ($map, $delim) {
            $oid = (int)$m[1];
            if (isset($map[$oid])) {
                return $delim . $map[$oid] . $delim;
            }
            return $m[0];
        }, $this->source);
    }

    private function recordPreserveEmptyRawPairParagraphs()
    {
        if (!is_string($this->source) || strpos($this->source, $this->delim) === false) {
            return;
        }
        $emptyNonAngleRaw = array();
        foreach ($this->tokens as $tid => $tok) {
            if (isset($tok[0]) && $tok[0] === 'Raw'
                && isset($tok[1]['text']) && $tok[1]['text'] === ''
                && empty($tok[1]['angle'])) {
                $emptyNonAngleRaw[(int)$tid] = true;
            }
        }
        if (count($emptyNonAngleRaw) < 2) {
            return;
        }
        $parts = explode($this->delim, $this->source);
        $partCount = count($parts);
        $inParaId = null;
        $rawCount = 0;
        $hasSpace = false;
        $valid = false;
        for ($p = 0; $p < $partCount; $p++) {
            if (($p & 1) === 0) {
                $chunk = $parts[$p];
                if ($inParaId !== null && $chunk !== '') {
                    if (strspn($chunk, " \t") === strlen($chunk)) {
                        $hasSpace = true;
                    } else {
                        $valid = false;
                    }
                }
            } else {
                if ($p + 1 >= $partCount) {
                    break;
                }
                $key = $parts[$p];
                if ($key === '' || !ctype_digit($key) || !isset($this->tokens[(int)$key])) {
                    $valid = false;
                    continue;
                }
                $tid = (int)$key;
                $tok = $this->tokens[$tid];
                $rule = isset($tok[0]) ? $tok[0] : '';
                $type = isset($tok[1]['type']) ? $tok[1]['type'] : null;
                if ($rule === 'Paragraph' && $type === 'start') {
                    $inParaId = $tid;
                    $rawCount = 0;
                    $hasSpace = false;
                    $valid = true;
                } elseif ($rule === 'Paragraph' && $type === 'end') {
                    if ($inParaId !== null && $valid && $rawCount >= 2 && $hasSpace) {
                        $this->vars['preserveEmptyRawPairParagraphs'][$inParaId] = true;
                    }
                    $inParaId = null;
                    $valid = false;
                } elseif ($inParaId !== null) {
                    if (isset($emptyNonAngleRaw[$tid])) {
                        $rawCount++;
                    } else {
                        $valid = false;
                    }
                }
            }
        }
    }

    public function purifyStage2($html, $emptyPSentinel = null)
    {
        return Text_Wiki_Internal_Stage2Purifier::purifyStage2($html, $emptyPSentinel);
    }

    /**
    *
    * Stage 1 raw rendering boundary: renders tokens back into the source text
    * for the requested format without running Stage 2 Tidy purification.
    *
    * @access public
    *
    * @param string $format The target output format, typically 'xhtml'.
    *
    * @return string The Stage 1 raw rendered text.
    *
    */

    public function renderRaw($format = 'Xhtml')
    {
        return $this->renderStage1($format, false);
    }

    /**
    *
    * Renders tokens back into the source text, based on the requested format.
    *
    * @access public
    *
    * @param string $format The target output format, typically 'xhtml'.
    * If a rule does not support a given format, the output from that
    * rule is rule-specific.
    *
    * @return string The transformed wiki text.
    *
    */

    function render($format = 'Xhtml')
    {
        $emptyPSentinel = null;
        if (!empty($this->vars['preserveEmptyRawPairParagraphs'])) {
            $emptyPSentinel = "\xEE\x80\x82";
            while (strpos($this->source, $emptyPSentinel) !== false) {
                $emptyPSentinel .= "\xEE\x80\x82";
            }
        }
        $output = $this->renderStage1($format, true, $emptyPSentinel);
        if ($this->isError($output)) {
            return $output;
        }

        $output = $this->purifyStage2($output, $emptyPSentinel);

        // return the rendered source text.
        return $output;
    }

    /**
    *
    * Internal Stage 1 renderer shared by renderRaw() and render().
    *
    * @param string $format Target output format.
    * @param bool $purifyUfffd Whether literal-U+FFFD recovery runs purifyRecoveredHtml inline.
    *
    * @return mixed Rendered Stage 1 string or PEAR error object.
    *
    */

    private function renderStage1($format, $purifyUfffd, $emptyPSentinel = null)
    {
        // the rendering method we're going to use from each rule
        $format = ucwords(strtolower($format));

        // the eventual output text
        $output = '';

        // load the format object, or crap out if we can't find it
        $result = $this->loadFormatObj($format);
        if ($this->isError($result)) {
        	return $result;
        }
        if ($this->_renderObjFormat !== $format) {
            $this->renderObj = array();
            $this->_renderObjFormat = $format;
        }

        // A literal U+FFFD in post-parse text collides with the delimiter
        // bytes once pre() runs (R-UFFFD-1). Live recovers that stream and
        // then tidy-repairs it (WikiTransformation::purifyHtml). Documents
        // with no literal U+FFFD take the original loop unchanged.
        $trailingLiteral = '';
        if (strpos($this->source, "\xEF\xBF\xBD") !== false) {
            $output .= $this->renderLiteralUfffdRecovery($format, $purifyUfffd);
        } else {
        // pre-rendering activity
        if (is_object($this->formatObj[$format])) {
            $output .= $this->formatObj[$format]->pre();
        }

        static $blockBoundaryRules = array(
            'Div' => true, 'Divalign' => true, 'Center' => true, 'Blockquote' => true,
        );

        // Linear C-level split on $this->delim replaces the byte-by-byte PHP
        // loop: even indices are literal text outside delimiters; odd indices
        // with a following closing delimiter ($p + 1 < $partCount) are token
        // keys. An odd trailing delimiter leaves its tail unclosed and dropped,
        // matching the original $in_delim state machine byte-for-byte.
        $parts = explode($this->delim, $this->source);
        $partCount = count($parts);
        for ($p = 0; $p < $partCount; $p++) {
            if (($p & 1) === 0) {
                $chunk = $parts[$p];
                if ($chunk !== '') {
                    $output .= $chunk;
                    $trailingLiteral .= $chunk;
                }
            } else {
                if ($p + 1 >= $partCount) {
                    break;
                }
                $key = $parts[$p];
                    if ($key === '' || !ctype_digit($key) || !isset($this->tokens[(int)$key])) {
                        continue;
                    }
                    $key = (int)$key;
                    $rule = $this->tokens[$key][0];
                    $opts = $this->tokens[$key][1];
                    if ($rule === 'Collapsible'
                        && isset($opts['type']) && $opts['type'] === 'start'
                        && isset($opts['leading_size_newline'])) {
                        $size = $opts['leading_size_newline'];
                        $sizeOpen = '<span style="font-size:' . $size . ';">';
                        if (substr($output, -strlen($sizeOpen)) === $sizeOpen) {
                            $output = substr($output, 0, -strlen($sizeOpen))
                                . $sizeOpen . '<br />' . "\n"
                                . '<br /></span>' . "\n"
                                . $sizeOpen;
                        }
                    }
                    if ($rule === 'Horiz' && isset($opts['loose_scope_breaks'])) {
                        $output .= '<br />' . "\n" . '<br />' . "\n";
                    }
                    if (!isset($this->renderObj[$rule])) {
                        $this->loadRenderObj($format, $rule);
                    }
                    $renderedToken = (isset($this->renderObj[$rule]) && is_object($this->renderObj[$rule]))
                        ? $this->renderObj[$rule]->token($opts)
                        : '';
                    if ($trailingLiteral !== '' && $output !== '' && !ctype_space($output[strlen($output) - 1])) {
                        $startsMeasuredBlockBoundary = ($rule === 'Paragraph' && isset($opts['type']) && $opts['type'] === 'start')
                            || $rule === 'Horiz'
                            || (isset($blockBoundaryRules[$rule])
                                && isset($opts['type']) && ($opts['type'] === 'start' || substr($opts['type'], -6) === '_start'));
                        if ($startsMeasuredBlockBoundary
                            && trim($trailingLiteral) !== ''
                            && $this->outputEndsWithBareInlineText($output)) {
                            $output .= "\n";
                        }
                    }
                    $output .= $renderedToken;
                    if ($emptyPSentinel !== null
                        && $rule === 'Paragraph'
                        && isset($opts['type']) && $opts['type'] === 'start'
                        && !empty($this->vars['preserveEmptyRawPairParagraphs'][$key])
                        && $renderedToken === '<p>') {
                        $output .= $emptyPSentinel;
                    }
                    $trailingLiteral = '';
            }
        }
        }

        // post-rendering activity
        if (is_object($this->formatObj[$format])) {
            $output .= $this->formatObj[$format]->post();
        }

        // Tier A note: this </div> newline shim is retained (unlike the
        // other post-render shims above it historically sat beside). In
        // crossed heading/div Stage-1 output (e.g. <span>Head</div>tail),
        // libtidy.so.58 does not reproduce the space that the shimmed
        // </div>\ntail form tidies to, so removing it caused byte diffs
        // (heading/captures::p23-div-barrier-inline, corpus p01564).
        if (strpos($output, '</div>') !== false) {
            $output = preg_replace('/<\/div>(?!þmodule)(?=[^<\s])/', "</div>\n", $output);
        }

		// this is a nasty hack... should be put somewhere else, e.g. Postfilter?
		
		// fix TOC tags within entries
		// C-SUSPECT-XRULE-4: NUL pair matches Render/Xhtml/Toc.php's sentinel.
		$d = "\x00";
		if (strpos($output, "\x00\x00") !== false) {
			$output = preg_replace_callback("/$d$d(.*?)$d$d/s", array($this, 'strip'), $output);
		}

        return $output;
    }

    public function strip($matches){
    	return strip_tags($matches[1]);	
    }

    /**
    *
    * Returns the parsed source text with delimited token placeholders.
    *
    * @access public
    *
    * @return string The parsed source text.
    *
    */

    function getSource()
    {
        return $this->source;
    }

    /**
    *
    * Returns tokens that have been parsed out of the source text.
    *
    * @access public
    *
    * @param array $rules If an array of rule names is passed, only return
    * tokens matching these rule names.  If no array is passed, return all
    * tokens.
    *
    * @return array An array of tokens.
    *
    */

    function getTokens($rules = null)
    {
        if (is_null($rules)) {
            return $this->tokens;
        } else {
            settype($rules, 'array');
            $result = array();
            foreach ($this->tokens as $key => $val) {
                if (in_array($val[0], $rules)) {
                    $result[$key] = $val;
                }
            }
            return $result;
        }
    }

    /**
    *
    * Add a token to the Text_Wiki tokens array, and return a delimited
    * token number.
    *
    * @access public
    *
    * @param array $options An associative array of options for the new
    * token array element.  The keys and values are specific to the
    * rule, and may or may not be common to other rule options.  Typical
    * options keys are 'text' and 'type' but may include others.
    *
    * @param boolean $id_only If true, return only the token number, not
    * a delimited token string.
    *
    * @param string|null $sourceText REFCORR6: the exact authored source
    * span this token replaces, supplied by the claiming rule from the
    * $matches groups its callback received. Stored in $tokenSource, not
    * in $tokens, and read only by Mathinline's recursive expansion.
    *
    * @return string|int By default, return the number of the
    * newly-created token array element with a delimiter prefix and
    * suffix; however, if $id_only is set to true, return only the token
    * number (no delimiters).
    *
    */

    function addToken($rule, $options = array(), $id_only = false, $sourceText = null)
    {
        // Increment this document's token id. parse() resets it with the
        // token array, so independent renders in one PHP process number their
        // placeholders independently as live does.
        $id = $this->nextTokenId++;

        // force the options to be an array
        settype($options, 'array');

        // add the token
        $this->tokens[$id] = array(
            0 => $rule,
            1 => $options
        );

        // REFCORR6: remember the exact source span the claiming rule
        // replaced. Null means the call site did not supply one; the
        // compared token entry above is deliberately unchanged.
        if ($sourceText !== null) {
            $this->tokenSource[$id] = $sourceText;
        }

        // return a value
        if ($id_only) {
            // return the last token number
            return $id;
        } else {
            // return the token number with delimiters
            return $this->delim . $id . $this->delim;
        }
    }

    /**
    *
    * Set or re-set a token with specific information, overwriting any
    * previous rule name and rule options.
    *
    * @access public
    *
    * @param int $id The token number to reset.
    *
    * @param int $rule The rule name to use.
    *
    * @param array $options An associative array of options for the
    * token array element.  The keys and values are specific to the
    * rule, and may or may not be common to other rule options.  Typical
    * options keys are 'text' and 'type' but may include others.
    *
    * @return void
    *
    */

    function setToken($id, $rule, $options = array())
    {
        // reset the token
        $this->tokens[$id] = array(
            0 => $rule,
            1 => $options
        );
    }

    /**
    *
    * Load a rule parser class file.
    *
    * @access public
    *
    * @return bool True if loaded, false if not.
    *
    */

    function loadParseObj($rule)
    {
        $rule = ucwords(strtolower($rule));
        $class = "Text_Wiki_Parse_$rule";
        if (isset($this->parseObj[$rule])
            && $this->parseObj[$rule] instanceof $class
            && !isset($this->_nonReusableParseRules[$rule])) {
            return;
        }

        if (!class_exists($class, false)) {
            $file = $rule . '.php';
            $loc = $this->findFile('parse', $file);

            if ($loc) {
                // found the class
                include_once $loc;
            } else {
                // can't find the class
                $this->parseObj[$rule] = null;
                // can't find the class
                return $this->error(
                	"Parse rule '$rule' not found"
                );
            }
        }

        if ($rule === 'Tabview' && !defined($class . '::REUSE_SAFE')) {
            $this->_nonReusableParseRules[$rule] = true;
        }

        $this->parseObj[$rule] = new $class($this);

    }

    /**
    *
    * Load a rule-render class file.
    *
    * @access public
    *
    * @return bool True if loaded, false if not.
    *
    */

    function loadRenderObj($format, $rule)
    {
        $format = ucwords(strtolower($format));
        $rule = ucwords(strtolower($rule));
        $class = "Text_Wiki_Render_$format" . "_$rule";
        if (isset($this->renderObj[$rule]) && $this->renderObj[$rule] instanceof $class) {
            return;
        }

        if (!class_exists($class, false)) {
            $file = "$format/$rule.php";
            // load the class
            $loc = $this->findFile('render', $file);
            if ($loc) {
                // found the class
                include_once $loc;
            } else {
                // can't find the class
                return $this->error(
                	"Render rule '$rule' in format '$format' not found"
                );
            }
        }

        $this->renderObj[$rule] = new $class($this);
    }

    /**
    *
    * Load a format-render class file.
    *
    * @access public
    *
    * @return bool True if loaded, false if not.
    *
    */

    function loadFormatObj($format)
    {
        $format = ucwords(strtolower($format));
        $class = "Text_Wiki_Render_$format";
        if (isset($this->formatObj[$format]) && $this->formatObj[$format] instanceof $class) {
            return;
        }

        if (!class_exists($class, false)) {
            $file = $format . '.php';
            $loc = $this->findFile('render', $file);
            if ($loc) {
                // found the class
                include_once $loc;
            } else {
                // can't find the class
                return $this->error(
                	"Rendering format class '$class' not found"
                );
            }
        }

        $this->formatObj[$format] = new $class($this);
    }

    /**
    *
    * Add a path to a path array.
    *
    * @access public
    *
    * @param string $type The path-type to add (parse or render).
    *
    * @param string $dir The directory to add to the path-type.
    *
    * @return void
    *
    */

    function addPath($type, $dir)
    {
        $dir = $this->fixPath($dir);
        if (! isset($this->path[$type])) {
            $this->path[$type] = array($dir);
        } else {
            array_unshift($this->path[$type], $dir);
        }
        if ($type === 'parse') {
            $this->parseObj = array();
        } elseif ($type === 'render') {
            $this->renderObj = array();
            $this->formatObj = array();
            $this->_renderObjFormat = null;
        }
    }

    /**
    *
    * Get the current path array for a path-type.
    *
    * @access public
    *
    * @param string $type The path-type to look up (plugin, filter, or
    * template).  If not set, returns all path types.
    *
    * @return array The array of paths for the requested type.
    *
    */

    function getPath($type = null)
    {
        if (is_null($type)) {
            return $this->path;
        } elseif (! isset($this->path[$type])) {
            return array();
        } else {
            return $this->path[$type];
        }
    }

    /**
    *
    * Searches a series of paths for a given file.
    *
    * @param array $type The type of paths to search (template, plugin,
    * or filter).
    *
    * @param string $file The file name to look for.
    *
    * @return string|bool The full path and file name for the target file,
    * or boolean false if the file is not found in any of the paths.
    *
    */

    function findFile($type, $file)
    {
        // get the set of paths
        $set = $this->getPath($type);

        // start looping through them
        foreach ($set as $path) {
            $fullname = $path . $file;
            if (file_exists($fullname) && is_readable($fullname)) {
                return $fullname;
            }
        }

        // could not find the file in the set of paths
        return false;
    }

    /**
    *
    * Append a trailing '/' to paths, unless the path is empty.
    *
    * @access private
    *
    * @param string $path The file path to fix
    *
    * @return string The fixed file path
    *
    */

    function fixPath($path)
    {
        $len = strlen($this->_dirSep);

        if (! empty($path) &&
            substr($path, -1 * $len, $len) != $this->_dirSep)    {
            return $path . $this->_dirSep;
        } else {
            return $path;
        }
    }

    /**
    *
    * Simple error-object generator.
    *
    * @access public
    *
    * @param string $message The error message.
    *
    * @return object PEAR_Error
    *
    */

    function &error($message)
    {
    	throw new ProcessException($message);
    	// FIX?
    	if (! class_exists('PEAR_Error')) {
    		include_once 'PEAR.php';
    	}
    	return PEAR::throwError($message);
    }

    /**
    *
    * Simple error checker.
    *
    * @access public
    *
    * @param mixed $obj Check if this is a PEAR_Error object or not.
    *
    * @return bool True if a PEAR_Error, false if not.
    *
    */

    function isError(&$obj)
    {
    	return is_object($obj) && is_a($obj, 'PEAR_Error');
    }
}

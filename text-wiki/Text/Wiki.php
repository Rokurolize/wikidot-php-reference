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
        // REFCORR408: modules claim their arguments and body before Raw does.
        'Html',
        'Modulepre',
        'Module',
        'Module654',
        'Raw',
        'Rawold',
        // REFCORR412: the parser functions run before Iftags and Comment.
        'Expr',
        'Iftags',
        'Comment',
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
     * Literal substrings without which a parse rule cannot match. A rule
     * absent from this map always runs; stripos makes every probe
     * case-insensitive, which is conservative for case-sensitive rules.
     */
    private static $parseNeedles = array(
        'Include' => array('[[include'),
        'Code' => array('[[code'),
        'Form' => array('[[form]]'),
        'Html' => array('[[html'),
        'Modulepre' => array('[[module654'),
        'Module' => array('[[module'),
        'Module654' => array('[[module654'),
        'Rawold' => array('``'),
        'Expr' => array('[[#'),
        'Iftags' => array('[[iftags'),
        'Comment' => array('[!--'),
        'Iframe' => array('[[iframe'),
        'Date' => array('[[date'),
        'Math' => array('[[math'),
        'Concatlines' => array("\\\n"),
        'Freelink' => array('[[['),
        'Equationreference' => array('[[eref '),
        'Footnote' => array('[[footnote]]'),
        // These two never scan source themselves; their users load them lazily.
        'Footnoteitem' => array(),
        'Bibitem' => array(),
        'Bibliography' => array('[[bibliography'),
        'Bibcite' => array('((bibcite'),
        'Divprefilter' => array('[[/div]]'),
        'Anchor' => array('[[# '),
        'User' => array('user '),
        'Blockquote' => array("\n>"),
        'Heading' => array('+'),
        'Toc' => array('toc'),
        'Horiz' => array('----'),
        'Separator' => array('===='),
        'Clearfloat' => array('~~~~'),
        'Break' => array(" _\n"),
        'Anchorlink' => array('[[a'),
        'Span' => array('[[span'),
        'Size' => array('[[size'),
        'Div' => array('[[div'),
        'Divalign' => array('[[=]]', '[[<]]', '[[>]]', '[[==]]'),
        'Collapsible' => array('[[collapsible'),
        'Tabview' => array('[[tabview', '[[tabs'),
        'Note' => array('[[note]]'),
        'Gallery' => array('[[gallery'),
        'List' => array('* ', '# ', '[[ul', '[[ol'),
        'Deflist' => array("\n: "),
        'Table' => array("\n||"),
        'Tableadv' => array('[[table'),
        'Button' => array('[[button'),
        'Image' => array('image'),
        'Embed' => array('[[embed'),
        'Social' => array('[[social'),
        'File' => array('[[file'),
        'Center' => array('= '),
        'Mathinline' => array('[[$'),
        'Email' => array('@'),
        'Interwiki' => array(':'),
        'Colortext' => array('##'),
        'Strong' => array('**'),
        'Emphasis' => array('//'),
        'Underline' => array('__'),
        'Strikethrough' => array('--'),
        'Tt' => array('{{'),
        'Superscript' => array('^^'),
        'Subscript' => array(',,'),
    );

    private const URL_SCHEMES = array(
        'http://', 'https://', 'ftp://', 'gopher://', 'news://', 'mailto:',
        'mms://', 'ssh://', 'git://', 'sftp://', 'svn://', 'telnet://', 'cvs://'
    );

    /** Stock parse-rule directory; custom paths or replacement classes disable fast paths. */
    private $stockParseDir = null;

    /** Constructor-time parseConf snapshots for rules deferred past their first parse. */
    private $deferredParseConf = array();

    /** Constructor-time $delim snapshots for rules deferred past their first parse. */
    private $deferredParseDelim = array();

    /** Constructor-time $delim values recorded when each parse rule object is built. */
    private $constructedParseDelim = array();

    /** Cached virtual-method override status, keyed by subclass name. */
    private static $virtualParseMethods = array();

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
        'Xhtml' => array()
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
        'Xhtml' => array()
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

        $this->stockParseDir = $this->fixPath(dirname(__FILE__)) . 'Wiki/Parse/Default/';
        $this->addPath(
            'parse',
            $this->stockParseDir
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
        unset($this->deferredParseConf[$rule]);
        unset($this->deferredParseDelim[$rule]);
        unset($this->constructedParseDelim[$rule]);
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
            $this->rules[$key] = $new;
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

        // reset the tokens
        $this->tokens = array();
        $this->nextTokenId = 1;
        // reset per-transform state so reused Text_Wiki instances are deterministic.
        $this->vars['footnotes'] = array();
        $this->vars['bibitems'] = array();
        $this->vars['bibitemIds'] = array();
        $this->vars['equationsArray'] = array();
        $this->vars['externalLinks'] = array();
        $this->vars['internalLinksExist'] = array();
        $this->vars['internalLinksNotExist'] = array();
        $this->vars['inclusions'] = array();
        $this->vars['inclusionsNotExist'] = array();
        unset(
            $this->vars['headline_id'],
            $this->vars['gallery_id'],
            $this->vars['math_id']
        );

        // apply the parse() method of each requested rule to the source
        // text.
        foreach ($this->rules as $name) {
            // do not parse the rules listed in $disable
            if (! in_array($name, $this->disable)) {

                // Stock rules construct on their first parse, snapshotting
                // parseConf and $delim in their constructors. Deferred rules
                // must take the same snapshots so later mutations cannot
                // affect either the needle probes or construction.
                if ($this->shouldSkipParseRule($name)) {
                    if (!array_key_exists($name, $this->deferredParseConf)) {
                        $this->deferredParseConf[$name] = array_key_exists($name, $this->parseConf)
                            ? $this->parseConf[$name]
                            : null;
                    }
                    if (!array_key_exists($name, $this->deferredParseDelim)) {
                        $this->deferredParseDelim[$name] = $this->delim;
                    }
                    continue;
                }

                // load the parsing object (reuse already-instantiated rule object)
                if (!isset($this->parseObj[$name])) {
                    $this->loadParseObjWithDeferredConf($name);
                }

                // load may have failed; only parse if
                // an object is in the array now
                if (isset($this->parseObj[$name]) && is_object($this->parseObj[$name])) {
                    $this->parseObj[$name]->parse();
                }
            }
            
        }
    }

    /**
     * True only when a caller-supplied $delim has no regex or PCRE-delimiter
     * semantics. Stock rules interpolate $delim directly into regexes, so
     * literal prechecks are conservative only for purely literal delimiters.
     */
    public static function isLiteralParseDelimiter($delim)
    {
        return $delim !== ''
            && preg_quote($delim, '/') === $delim
            && preg_quote($delim, '#') === $delim
            && strpos($delim, '@') === false;
    }

    /**
     * True only when this rule resolves to the stock implementation in the
     * canonical parse directory, never to an already-defined replacement
     * class, a caller-added parse path, or a virtual loader override.
     */
    private function isStockParseRule($name)
    {
        $class = get_class($this);
        if (!array_key_exists($class, self::$virtualParseMethods)) {
            self::$virtualParseMethods[$class] =
                (new ReflectionMethod($this, 'loadParseObj'))->getDeclaringClass()->getName() !== 'Text_Wiki'
                || (new ReflectionMethod($this, 'findFile'))->getDeclaringClass()->getName() !== 'Text_Wiki';
        }
        if (self::$virtualParseMethods[$class]) {
            return false;
        }
        if ($this->stockParseDir === null || $this->getPath('parse') !== array($this->stockParseDir)) {
            return false;
        }
        $parseClass = 'Text_Wiki_Parse_' . $name;
        if (class_exists($parseClass, false)) {
            $ref = new ReflectionClass($parseClass);
            return $ref->getFileName() === $this->stockParseDir . $name . '.php';
        }
        return true;
    }

    /**
     * Conservative fast-path skip for a stock rule whose configured syntax
     * cannot match the current source.
     */
    private function shouldSkipParseRule($name)
    {
        if (!$this->isStockParseRule($name)) {
            return false;
        }
        if (!self::isLiteralParseDelimiter($this->delim)) {
            return false;
        }
        if (array_key_exists($name, $this->constructedParseDelim)
            && !self::isLiteralParseDelimiter($this->constructedParseDelim[$name])) {
            return false;
        }
        if (array_key_exists($name, $this->deferredParseDelim)
            && !self::isLiteralParseDelimiter($this->deferredParseDelim[$name])) {
            return false;
        }
        // An already-constructed rule keeps its constructor-time conf even if
        // parseConf was later mutated directly; stock rules never mutate $conf.
        if (isset($this->parseObj[$name]) && is_object($this->parseObj[$name])) {
            $conf = $this->parseObj[$name]->conf;
        } elseif (array_key_exists($name, $this->deferredParseConf)) {
            $conf = $this->deferredParseConf[$name];
        } else {
            $conf = array_key_exists($name, $this->parseConf) ? $this->parseConf[$name] : null;
        }

        if ($name === 'Footnoteblock' && stripos($this->source, '[[footnoteblock') === false
            && count($this->vars['footnotes'] ?? array()) === 0) {
            return true;
        }

        if ($name === 'Url') {
            $schemes = is_array($conf) ? ($conf['schemes'] ?? self::URL_SCHEMES) : self::URL_SCHEMES;
            // An empty scheme list leaves an empty alternative in Url's
            // regex, so its historical scan can still match; only skip
            // the rule when configured schemes are present and absent.
            $possible = count($schemes) === 0 || strpos($this->source, '[') !== false;
            foreach ($schemes as $scheme) {
                if ($possible) {
                    break;
                }
                if (stripos($this->source, $scheme) !== false) {
                    $possible = true;
                }
            }
            if (!$possible) {
                return true;
            }
        }

        if ($name === 'Raw'
            && strpos($this->source, '@') === false
            && strpos($this->source, $this->delim . '<') === false) {
            return true;
        }

        if (isset(self::$parseNeedles[$name])) {
            $possible = false;
            foreach (self::$parseNeedles[$name] as $needle) {
                if (stripos($this->source, $needle) !== false) {
                    $possible = true;
                    break;
                }
            }
            if (!$possible) {
                return true;
            }
        }
        return false;
    }

    /**
     * Construct a deferred rule against its first-parse parseConf snapshot,
     * then restore the live parseConf so external inspection is unchanged.
     */
    private function loadParseObjWithDeferredConf($name)
    {
        if (!array_key_exists($name, $this->deferredParseConf)) {
            $this->loadParseObj($name);
            return;
        }
        $snapshot = $this->deferredParseConf[$name];
        unset($this->deferredParseConf[$name]);
        $liveExists = array_key_exists($name, $this->parseConf);
        $live = $liveExists ? $this->parseConf[$name] : null;
        if ($snapshot !== null) {
            $this->parseConf[$name] = $snapshot;
        } else {
            unset($this->parseConf[$name]);
        }
        try {
            $this->loadParseObj($name);
        } finally {
            if ($liveExists) {
                $this->parseConf[$name] = $live;
            } else {
                unset($this->parseConf[$name]);
            }
        }
    }

    /**
    *
    * Stage 2 boundary: live runs every page through Tidy.
    *
    * @access public
    *
    * @param string $html Stage 1 raw XHTML fragment.
    *
    * @return string The Stage 2 purified XHTML.
    *
    */

    public function purifyStage2($html)
    {
        return Text_Wiki_Internal_Stage2Purifier::purifyStage2($html);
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
        return $this->renderStage1($format);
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
        $output = $this->renderStage1($format);
        if ($this->isError($output)) {
            return $output;
        }

        $output = $this->purifyStage2($output);

        // return the rendered source text.
        return $output;
    }

    /**
    *
    * Internal Stage 1 renderer shared by renderRaw() and render().
    *
    * @param string $format Target output format.
    *
    * @return mixed Rendered Stage 1 string or PEAR error object.
    *
    */

    private function renderStage1($format)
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

        // pre-rendering activity
        if (is_object($this->formatObj[$format])) {
            $output .= $this->formatObj[$format]->pre();
        }

        // PARITY-INVARIANT: Tier 4 - live pairs delimiters from left to right,
        // and authored ones count (see Text_Wiki_Render_Xhtml::pre()). An empty
        // pair is consumed, a pair around an unknown number leaves the number,
        // and a delimiter without a partner is dropped. An authored delimiter
        // in front of a placeholder takes its opening delimiter, which is why
        // the token number shows up as text (REFCORR407).
        $parts = preg_split('/' . $this->delim . '(\d*)' . $this->delim . '/', $this->source, -1, PREG_SPLIT_DELIM_CAPTURE);
        foreach ($parts as $p => $part) {
            if (($p & 1) === 0 || !isset($this->tokens[$part])) {
                $output .= str_replace($this->delim, '', $part);
                continue;
            }
            $key = (int)$part;
            $rule = $this->tokens[$key][0];
            $opts = $this->tokens[$key][1];
            if (!isset($this->renderObj[$rule])) {
                $this->loadRenderObj($format, $rule);
            }
            if (isset($this->renderObj[$rule]) && is_object($this->renderObj[$rule])) {
                $output .= $this->renderObj[$rule]->token($opts);
            }
        }

        // post-rendering activity
        if (is_object($this->formatObj[$format])) {
            $output .= $this->formatObj[$format]->post();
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
    * @return string The number of the new token, between delimiters.
    *
    */

    function addToken($rule, $options = array())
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

        return $this->delim . $id . $this->delim;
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
            && $this->parseObj[$rule] instanceof $class) {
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

        // A deferred rule captures the $delim of its first (skipped) parse,
        // not the live value at deferred construction time. Only restore $delim
        // when a deferred snapshot was bound so extensions that mutate $delim
        // inside their constructor keep that mutation.
        if (array_key_exists($rule, $this->deferredParseDelim)) {
            $savedDelim = $this->delim;
            $boundDelim = $this->deferredParseDelim[$rule];
            unset($this->deferredParseDelim[$rule]);
            $this->delim = $boundDelim;
            try {
                $this->parseObj[$rule] = new $class($this);
                $this->constructedParseDelim[$rule] = $boundDelim;
            } finally {
                $this->delim = $savedDelim;
            }
        } else {
            $boundDelim = $this->delim;
            $this->parseObj[$rule] = new $class($this);
            $this->constructedParseDelim[$rule] = $boundDelim;
        }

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
            $this->deferredParseConf = array();
            $this->deferredParseDelim = array();
            $this->constructedParseDelim = array();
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

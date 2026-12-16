<?php

/**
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
 * Parses for tabviews.
 *
 * @category Text
 * 
 * @package Text_Wiki
 * 
 * @author Michal Frackowiak
 * 
 */

class Text_Wiki_Parse_Tabview extends Text_Wiki_Parse {

    public const REUSE_SAFE = true;

    private $_tabviewCounter = 0;
    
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
    
    public $regex = '/^\[\[(?:tabview|tabs)(\s.*?)?\]\]\s*((?:\[\[tab(\s.*?)?\]\].*?\[\[\/tab\]\]\s*)+)\[\[\/(?:tabview|tabs)\]\] */msi';
    
    private $_endTabToken;
    private $_tabs = array();
    
    private $_tabCounter = 0;

    function process($matches) {
        $this->_tabs = array();
        $this->_tabCounter = 0;
        
        $elId = $this->_tabviewCounter;
        
        $content = $matches[2];
        
        $attr = $this->getAttrs(trim($matches[1]));
        
        $args = array();
        if (!empty($attr['class'])) {
            $args['class'] = $attr['class'];
        }
        
        // REFCORR367: reserve the shared boundary pair before the
        // per-tab starts. Only the shared end enters the source, but
        // the start still advances every subsequent token ID.
        $this->wiki->addToken($this->rule, array(
            'type' => 'tabStart', 'tabviewId' => $elId));
        $this->_endTabToken = $this->wiki->addToken($this->rule, array(
            'type' => 'tabEnd', 'tabviewId' => $elId));

        $content = preg_replace_callback(';\[\[tab(\s+[^\]]+?)?((?:\s+[a-z0-9\-_]+="[^"]+")+)?\]\](.*?)\[\[\/tab\]\]\n*;msi', array(
            $this, '_handleTab'), $content);
        
        $options = array('args' => $args, 'type' => 'start', 
            'tabs' => $this->_tabs, 
            'tabviewId' => $elId);
        
        $start = $this->wiki->addToken($this->rule, $options);
        
        $end = $this->wiki->addToken($this->rule, array(
            'type' => 'end', 'tabviewId' => $elId));
        
        $this->_tabviewCounter++;
        
        // REFCORR98 (p08-view-class) echoed the opener attributes twice.
        // REFCORR120 correction: REFCORR98 also appended a space before the
        // start token claiming live emits a trailing space before
        // `\n<script>`; its own saved capture (probe-captures p08 and
        // conformance/refcorr98/captures.json) shows
        // `class=&quot;x&quot; class=&quot;x&quot;\n<script` with no space.
        // The appended space was masked by the intertag-whitespace
        // normalizer in the equivalence bank (4 tabview cases).
        $prefix = $matches[1] . $matches[1];
        return $prefix . $start . "\n\n" . $content . "\n\n" . $end;
    
    }

    function parse($isRecursive = false) {
        if (!$isRecursive) {
            $this->_tabviewCounter = 0;
        }
        $oldSource = $this->wiki->source;
        $this->wiki->source = preg_replace_callback($this->regex, array(
            &$this, 'process'), $this->wiki->source);
        if ($oldSource != $this->wiki->source) {
            $this->parse(true);
        }
    }

    protected function _tabTitle($text) {
        // REFCORR97 (U1 p07a/p07b): an explicit whitespace-only title attribute
        // (`[[tab title=" "]]`, `[[tab title="\t"]]`) is truthy in PHP before
        // trimming and renders as an empty `<a></a>` on live, not `untitled`.
        // REFCORR13 R13-AGY2 D11: live uses a PHP falsy test here, not a
        // strict empty-string test, so the positional `[[tab 0]]` and the
        // `[[tab title="0"]]` forms both default to `untitled`. The strict
        // `=== ''` kept `"0"` as a visible label. Cached witnesses:
        // muse-probe-agy-hunt-m09a/m09b.
        if (! $text || trim($text) === '0') {
            return 'untitled';
        }
        $text = trim($text);
        if ($text === '') {
            return '';
        }
        if (preg_match('/@@.*@@|@<.*>@/s', $text) || strpos($text, "\xFF") !== false) {
            return '';
        }
        return preg_replace('/\s+/', ' ', $text);
    }

    protected function _handleTab($matches) {
        $argString = trim($matches[2]);
        // bad hack - I will forgget how it works in a few minutes
        $ff = false;
        if (preg_match(';^[a-z0-9\-_]+="[^"]+"$;si', trim($matches[1]))) {
            $argString .= ' ' . $matches[1];
            $ff = true;
        }
        $args = $this->getAttrs($argString);
        if (!isset($args['title']) && !$ff) {
            $args['title'] = trim($matches[1]);
        }
        // Live collapses whitespace runs in a tab label, defaults a missing
        // label to the literal word "untitled", and renders a label carrying
        // raw inline markup as an empty anchor; settled by the cached probes
        // muse-probe-r2contain-tab-p02/p03/p07/p14.
        $args['title'] = $this->_tabTitle(isset($args['title']) ? $args['title'] : '');
        $this->_tabs[] = array_merge($args, array(
            'tabId' => $this->_tabCounter));
        $content = $matches[3];
        $startTabToken = $this->wiki->addToken($this->rule, array(
            'type' => 'tabStart', 
            'tabviewId' => $this->_tabviewCounter,
            'tabId' => $this->_tabCounter));
        $this->_tabCounter++;
        return $startTabToken . "\n\n" . $content . "\n\n" . $this->_endTabToken;
    }

}

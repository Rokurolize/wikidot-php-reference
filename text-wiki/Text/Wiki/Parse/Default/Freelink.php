<?php
require_once __DIR__ . '/../../Internal/WikidotPageName.php';

/**
* 
* Parses for wiki freelink text.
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
* Parses for freelinked page links.
* 
* This class implements a Text_Wiki_Parse to find source text marked as a
* wiki freelink, and automatically create a link to that page.
* 
* A freelink is any page name not conforming to the standard
* StudlyCapsStyle for a wiki page name.  For example, a page normally
* named MyHomePage can be renamed and referred to as ((My Home Page)) --
* note the spaces in the page name.  You can also make a "nice-looking"
* link without renaming the target page; e.g., ((MyHomePage|My Home
* Page)).  Finally, you can use named anchors on the target page:
* ((MyHomePage|My Home Page#Section1)).
*
* @category Text
* 
* @package Text_Wiki
* 
* @author Paul M. Jones <pmjones@php.net>
* @author Michal Frackowiak
* 
*/

class Text_Wiki_Parse_Freelink extends Text_Wiki_Parse {

    /**
    * 
    * Constructor.  We override the Text_Wiki_Parse constructor so we can
    * explicitly comment each part of the $regex property.
    * 
    * @access public
    * 
    * @param object &$obj The calling "parent" Text_Wiki object.
    * 
    */
    
    function __construct(&$obj)
    {
    
        parent::__construct($obj);

        $this->regex =
            '/'.                                        // START regex
            "\[\[\[".                            // triple open
            "([^\]\[]+?)".                          // target (no brackets, non-greedy)
            "(\|[^\]\[]*)?".                    // optional pipe label (pipes allowed)
            "\]\]\]".                            // triple close
            '/';                                        // END regex
    }


    function process($matches)
    {
        list($full, $target) = $matches;
        $label = $matches[2] ?? '';
        // A target holding another token, an empty name or two "#" is not a link.
        if (strpos($full, $this->wiki->delim) !== false || strpos('|#', $target[0]) !== false || substr_count($target, '#') > 1) {
            return $full;
        }

        // [[[page/#/route]]] keeps its slash in the shown text only.
        preg_match('~^(.*?)(/#/.*|#.*)?$~sD', $target, $parts);
        list(, $target) = $parts;
        $suffix = $parts[2] ?? '';
        $route = $suffix !== '' && $suffix[0] === '/';
        $emptyLabel = trim($label) === '|';
        $options = array(
            'text' => $label === '' ? $target . ($route ? '/' : '') : substr($label, 1),
            'anchor' => $route ? '' : rtrim($suffix),
            'extra' => $route ? substr($suffix, 1) : '',
            'textFromTitle' => $emptyLabel,
        );

        $star = $target !== '' && $target[0] === '*';
        $url = trim($star ? substr($target, 1) : $target);
        if (!preg_match('/^[ \t]/', $target) && ($url !== '' && $url[0] === '/' || Text_Wiki_Internal_WikidotPageName::isUrl($url))) {
            $options['url'] = $url;
            $options['page'] = WDStringUtils::toUnixName($url);
            $options['extra'] = $route ? $suffix : '';
            if ($label === '') {
                $options['text'] = $url . ($route ? '/' : '');
            }
            if ($star) {
                $options['target'] = '_blank';
            }
        } else {
            $options['page'] = Text_Wiki_Internal_WikidotPageName::normalizePageName($target);
            if ($label === '') {
                // The category is not shown, unless the name starts with ":" or "/".
                $options['text'] = preg_replace('~^[^:/][^:]*:~', '', $options['text']);
            } elseif ($emptyLabel) {
                $options['text'] = '|';
            }
        }
        return $this->wiki->addToken($this->rule, $options);
    }
}

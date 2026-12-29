<?php
require_once __DIR__ . '/../../Internal/WikidotXhtml.php';
require_once __DIR__ . '/../../Internal/WikidotMedia.php';
// vim: set expandtab tabstop=4 shiftwidth=4 softtabstop=4:
/**
 * Image rule end renderer for Xhtml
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
 * This class inserts an image in XHTML.
 *
 * @category   Text
 * @package    Text_Wiki
 * @author     Paul M. Jones <pmjones@php.net>
 * @author Michal Frackowiak
 * @license    http://www.gnu.org/copyleft/lesser.html  LGPL License 2.1
 * @version    Release: @package_version@
 * @link       http://pear.php.net/package/Text_Wiki
 */
class Text_Wiki_Render_Xhtml_Image extends Text_Wiki_Render {

    public $conf = array(
        'url_base' => null,
        'css_link' => null
    );

    /**
    *
    * Renders a token into text matching the requested format.
    *
    * @access public
    *
    * @param array $options The "options" portion of the token (second
    * element).
    *
    * @return string The text rendered from the token options.
    *
    */

    function token($options)
    {
        // note the image source
        $src = $options['src'];

        $size = $options['attr']['size'] ?? null;
        
        $postVars = $this->getConf("post_vars");
        
        if (preg_match('/^:first/', $src)) {
    		$page = DB_PagePeer::instance()->selectByName($GLOBALS['site']->getSiteId(), $this->wiki->vars['pageName'] ?? '');
    		if (! $page) {
    			return "";
    		}
    		$c = new Criteria();
    		$c->add("page_id", $page->getPageId());
    		$c->add("mimetype", "^image", "~*");
    		$c->add("has_resized", true);
    		$c->addOrderAscending("filename");
    		if ($file = DB_FilePeer::instance()->selectOne($c)) {
    			$src = $file->getFileName();
    			$options['src'] = $src;
    		} else {
    			return "";
    		}
        }
        
        // see if is a flickr image
        if (strpos($src, 'flickr:') !== false) {
        		//check if valid arguments, handle sizes etc. 
			preg_match(Text_Wiki_Internal_WikidotMedia::FLICKR_SOURCE, $src, $mat2);
        		$photoId = $mat2[1] ?? '';
        		$secret = $mat2[2] ?? null;
        		if(!in_array($size, array("small", "medium", "thumbnail", "square", "large", "original"))){
	        		$size = null;	
	        }
        		
        		$flickr = FlickrHandler::instance();
			$photo = $flickr->photos_getInfo($photoId, $secret);
			
			if($photo == null){
				return '<span class="error-inline">'.sprintf(_('Cannot fetch Flickr photo (id: %s). The photo either does not exist, or is private'),$photoId).'</span>';
			}
			
			$src = $flickr->buildPhotoURL($photo, $size); //"http://static.flickr.com/".$photo['_attributes']['server']."/".$photo['_attributes']['id']."_".$photo['_attributes']['secret'].".jpg"; 	
         	// set/override link attribute
         	$options['attr']['link'] = $photo['urls']['url'][0]['_value'];
        }elseif (strpos($src, '://') === false) {
        		// 	is the source a local file or URL?
            // the source refers to a local file.
            // add the URL base to it.
            if(!in_array($size, array("small", "medium", "thumbnail", "square"))){
	        		$size = null;	
	        }
	        
	        // should we force size? yes if the file has resized version but is 
	        // not a viewable image, e.g. .pdf
	        
	        if(!$size && !preg_match('/\.(png|jpg|gif)$/i', $src)){
	        		$size = "medium";	
	        }
            
            // see if it refers to a different page
            	if($postVars || preg_match("/^%%%[^%]+%%$/", $src)){
            			// this is ok. used for feed parsing.
            	}elseif (strpos($src, '/') !== false) {
            		if($size){
            			$src = preg_replace("/^\//", '', $src);
            			$src = "/local--resized-images/".$src.'/'.$size.'.jpg';
            			if(($options['attr']['link'] ?? null) == null){
            				// link to the original image
            				$srch = preg_replace("/^\//", '', $options['src']);
            				$options['attr']['link'] = 	"/local--files/".$srch;
            			}
            		}else{
	            		// 	ok, hardcode the path... sorry.
            			$src = preg_replace("/^\//", '', $src);
            			$src = "/local--files/".$src;
            		}
            }else{

		        	$noLocal = $this->getConf("no_local");
		    		if($noLocal){
		    			return '<span class="error-inline">' .
		   					_('Sorry, local images without page name specified not allowed. Use <em>pagename</em>/<em>filename</em> as the image source').'</span>';	
		    		}
		      		
	       		if($size){
	        			$src = "/local--resized-images/".
					$this->resolvePageSegment().'/'.$src.'/'.$size.'.jpg';
					if(($options['attr']['link'] ?? null) == null){
            				// link to the original image
            				$srch = preg_replace("/^\//", '', $options['src']);
            				$options['attr']['link'] = 	"/local--files/".$this->resolvePageSegment() .'/'. $srch;
            			}	
	            	}else{
	         		$src = "/local--files/".$this->resolvePageSegment() .'/'. $src;
	         	}
            }
        }

        if (isset($options['attr']['link'])) {
            $link = $options['attr']['link'];
            if (strpos($link, '://')) {
                $href = $this->getConf('url_base') . $link;
            } elseif ($link === '#') {
                $href = 'javascript:;';
            } elseif (strpos($link, '#') === 0) {
                $href = $link;
            } else {
                $href = '/' . ltrim($link, '/');
            }
        } else {
            // image is not clickable.
            $href = null;
        }
        // unset so it won't show up as an attribute
        unset($options['attr']['link']);

        $output = '<img src="' . wikidotXhtmlEscape($src) . '"';

        // Without a class or alt of its own, the image gets these.
        $attr = $options['attr'] + array('alt' => basename($options['src']), 'class' => 'image');
        foreach ($attr as $key => $val) {
            if ($key != 'size') {
                $output .= " $key=\"" . wikidotXhtmlEscape($val) . '"';
            }
        }
        $output .= ' />';

        // was the image clickable?
        if ($href) {
            // yes, add the href and return
            $href = htmlspecialchars($href, ENT_COMPAT, 'UTF-8');
            $css = $this->formatConf(' class="%s"', 'css_link');
            $target = '';
            if (!empty($options['target'])) {
                $target = ' target="'.$options['target'].'"';
            }
            $output = "<a$css href=\"$href\"$target>$output</a>";
        }
        
        $classes = array('f<' => 'floatleft', 'f>' => 'floatright', '<' => 'alignleft', '>' => 'alignright', '=' => 'aligncenter');
        if (isset($options['align'])) {
            $class = trim('image-container ' . ($classes[$options['align']] ?? ''));
            $output = "<div class=\"$class\">$output</div>";
        }

        return $output;
    }
}

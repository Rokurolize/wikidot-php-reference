<?php
require_once __DIR__ . '/../../Parse.php';
require_once __DIR__ . '/../../Internal/WikidotUri.php';

/**
 * @category   Text
 * @package    Text_Wiki
 * @author     Michal Frackowiak
 * @license    http://www.gnu.org/copyleft/lesser.html  LGPL License 2.1
 * @version    $Id$
 * @link       http://pear.php.net/package/Text_Wiki
 */

/**
 * Gallery.
 *
 * @category   Text
 * @package    Text_Wiki
 * @author     Michal Frackowiak
 * @license    http://www.gnu.org/copyleft/lesser.html  LGPL License 2.1
 * @version    Release: @package_version@
 * @link       http://pear.php.net/package/Text_Wiki
 */
class Text_Wiki_Render_Xhtml_Gallery extends Text_Wiki_Render {

     public $conf = array(
        'base' => '/',
        'url_base' => null,
        'css'  => null,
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
 
    /**
     * REFCORR19 F8: a gallery item line may contain already-tokenized
     * nested rules (Span, Size, ... run before Gallery in the parse order).
     * Their placeholders are raw 0xFF-delimited byte sequences, so splicing
     * them straight into a generated image href/src emits invalid UTF-8
     * (witness ga-24, ": [[span]]x[[/span]]"). Resolve each placeholder to
     * the item's real text: the authored source span when the claiming rule
     * recorded one, else the token's own text, else its rendered content
     * with markup stripped.
     */
    private function itemText($value)
    {
        if (!is_string($value) || strpos($value, $this->wiki->delim) === false) {
            return $value;
        }
        $delim = preg_quote($this->wiki->delim, '/');
        return preg_replace_callback('/' . $delim . '(\d+)' . $delim . '/', function ($m) {
            $id = (int)$m[1];
            if (isset($this->wiki->tokenSource[$id])
                && is_string($this->wiki->tokenSource[$id])) {
                return $this->wiki->tokenSource[$id];
            }
            if (isset($this->wiki->tokens[$id][1]['text'])
                && is_string($this->wiki->tokens[$id][1]['text'])) {
                return $this->wiki->tokens[$id][1]['text'];
            }
            if (isset($this->wiki->tokens[$id])) {
                return strip_tags($this->wiki->renderTokenId($id));
            }
            return '';
        }, $value);
    }

    /**
     * REFCORR132 (#217): Normalize ASCII whitespace runs to %20,
     * percent-encode non-ASCII bytes as uppercase %XX, and HTML-escape
     * (ENT_COMPAT, UTF-8) before interpolating into href/src attributes.
     */
    private function escapeUriAttr($uri)
    {
        $uri = preg_replace('/[ \t]+/', '%20', (string)$uri);
        $uri = Text_Wiki_Internal_WikidotUri::encodeNonAscii($uri);
        return htmlspecialchars($uri, ENT_COMPAT, 'UTF-8');
    }

    function token($options)
    {
    
    	$pageName = $this->wiki->vars['pageName'] ?? '';	
    		
    	$size = $options['size'] ?? null;
    			
    	if(!in_array($size, array("small", "medium", "thumbnail", "square", "original"))){
	    		$size = "thumbnail";
	    }
        
        if (!isset($this->wiki->vars['gallery_id'])) {
            $this->wiki->vars['gallery_id'] = 0;
        }
        $galleryId = $this->wiki->vars['gallery_id'];
        $this->wiki->vars['gallery_id']++;

        $sources = $options['sources'] ?? null;
      
      	if($sources){
      		
      		$noLocal = $this->getConf("no_local");
      		
      		// each line is a source + parameters.
      		// parse in a similar way as the image rule.	
      		
      		// parse sources
      		$sources = explode("\n", $sources);
      		if(count($sources) === 0){
      			return '<div class="error-block">'._('Sorry, no images found.').'</div>';
      		}
      		
      		$out = '<div class="gallery-box" id="gallery-box-' . $galleryId . '">';
      		
      		foreach($sources as $row){
      			// REFCORR5 Batch 8 (p20): the star target is per row; the original Wikidot
      			// let a starred row leak target="_blank" into every later row.
      			$target = '';
      			if(!preg_match("/^: /", $row)){
      				continue;
      			}
      			$row = trim(preg_replace("/^: /", '', $row));
      			$pos = strpos($row, ' ');
      			if ($pos === false) {
      				$src = $row;
      				$attr = array();
      			}else{
      				 // everything after the space is attribute arguments
      				 $src = substr($row, 0, $pos);
      				 $attr = Text_Wiki_Parse::getAttrs(substr($row, $pos+1));	
      			}
      			
      			// REFCORR19 F8: resolve tokenized nested rules in the item source to
       			// their real text before splicing it into the generated URLs.
       			$src = $this->itemText($src);
       			// SINGLE IMAGE PROCESSING BEGINS

				if($src && $src[0] == '*'){
					$src = substr($src, 1);
				   	$target  = 'target="_blank"';
				}

		      	// see if is a flickr image
		        if (strpos($src, 'flickr:') !== false) {
		        		preg_match("/^flickr:([0-9]+)(?:_([a-z0-9]+))?/i", $src, $mat2);
		        		$photoId = $mat2[1] ?? '';
		        		$secret = $mat2[2] ?? null;

		        		$flickr = FlickrHandler::instance();
					$photo = $flickr->photos_getInfo($photoId, $secret);
					
					if($photo == null){
						// C-SUSPECT-CODEEMBED-8: live serves the unsprintf'd
						// template text verbatim when the anchored flickr id
						// regex fails; the reference follows live rather than
						// interpolating the empty id.
						return '<div class="error-block">Error fetching flickr image (id: $s) info. ' .
								'The file does not exist, is private or other problem.</div>';
					}
					
					$src = $flickr->buildPhotoURL($photo, $size); //"http://static.flickr.com/".$photo['_attributes']['server']."/".$photo['_attributes']['id']."_".$photo['_attributes']['secret'].".jpg"; 	
		         	// set/override link attribute
		         	$attr['link'] = $photo['urls']['url'][0]['_value'];
		        }elseif (strpos($src, '://') === false) {
		        		// 	is the source a local file or URL?
		            // the source refers to a local file.
		            // add the URL base to it.

		            // see if it refers to a different page
		            if (strpos($src, '/') !== false) {
		            		$src = preg_replace("/^\//", '', $src);
		            		$osrc = "/local--files/".$src;
            				$src = "/local--resized-images/".$src.'/'.$size.'.jpg';
		            }else{
		            		if($noLocal){
	    						return '<div class="error-block">' .
						    				'Error fetching local image (: '.$row.').' .
						    				'Sorry, can not load files attached to this page in this mode. ' .
						    				'You should specify source page for each local image.</div>';	
						    	}
		            		$osrc = "/local--files/".$pageName .'/'. $src;
		            		$src = "/local--resized-images/".
								$pageName.'/'.$src.'/'.$size.'.jpg';
		            }
		            if($size == "original"){
		            	$src = $osrc;	
		            }
		        }elseif(strpos($src, '://') !== false){
		        	$attr['link'] = $src;
		        }else{
		        		return '<div class="error-block">Sorry, format for gallery item:<pre>'.$row.'</pre> is not supported.</div>';	
		        }
		        
		       if (isset($attr['link'])) {
		       		$link = $attr['link'];
		       		if($link !== '' && $link[0] == '*'){
	        				$link = substr($link, 1);
	        				$target  = 'target="_blank"';
	        				$attr['link'] = $link;
	     			}
		       	
		            // yes, the image is clickable.
		            // are we linked to a URL or a wiki page?
		            if (strpos($attr['link'], '://')) {
		                // it's a URL
		                $href = $attr['link'];
		            } else {
		                // it's a WikiPage; assume it exists.
		                /** @todo This needs to honor sprintf wikilinks (pmjones) */
		                /** @todo This needs to honor interwiki (pmjones) */
		                /** @todo This needs to honor freelinks (pmjones) */
		                $href = $this->wiki->getRenderConf('xhtml', 'wikilink', 'view_url') .
		                    $attr['link'];
		            }
		        } else {
		            // image is not clickable.
		            $href = $osrc;
		        }

		      	// REFCORR13 D09: live maps script/data URL schemes in a
	      	// link= to '#', case-insensitively, and leaves mailto: and
	      	// other schemes intact. Apply after any external-source
	      	// link override and before the href is emitted.
	      	$lowerHref = strtolower(ltrim($href));
	      	if (strpos($lowerHref, 'javascript:') === 0 ||
	      	    strpos($lowerHref, 'vbscript:') === 0 ||
	      	    strpos($lowerHref, 'data:') === 0) {
	      		$href = '#';
	      	}
	      	$linkAttr = ($target !== '') ? $target : 'class="with-lb"';
	      	$out .= '<div class="gallery-item '.$size.'">';	
    				$out .= '<table><tr><td>';
    				$out .= '<a href="'.$this->escapeUriAttr($href).'" '.$linkAttr.'>';
    				$alt = isset($attr['alt']) ? htmlspecialchars($attr['alt'], ENT_COMPAT, 'UTF-8') : '';
    				$out .= '<img src="'.$this->escapeUriAttr($src).'" alt="'.$alt.'" class="gallery-image-size-'.$size.'"/>';
    				$out .= '</a>';
    				$out .= '</td></tr></table>';
    				$out .= '</div>';
		      			
      			// SINGLE IMAGE PROCESSING ENDS
      			
      		}
            
        		$out .= '</div>';
        		$viewer = $options['viewer'] ?? null;
        		if ($viewer !== 'false') {
        		    $out .= '<script type="text/javascript" src="/common--javascript/lightbox-jquery.js"></script>' . "\n"
        		        . '<script type="text/javascript">' . "\n"
        		        . 'jQuery(function(){' . "\n"
        		        . "jQuery('#gallery-box-" . $galleryId . " a.with-lb').lightBox();    \n"
        		        . '});         ' . "\n"
        		        . '</script>';
        		}

      		return $out;
      	}
        
        // local mode
        $noLocal = $this->getConf("no_local");
	   	if($noLocal){
	    		return '<div class="error-block">' .
	    				'Sorry, can not load files attached to the page in this mode. ' .
	    				'You should specify sources for each image.</div>';	
	    	}
            	
    		// get page first
    		
    		$site = $GLOBALS['site'];
    		$page = DB_PagePeer::instance()->selectByName($site->getSiteId(), $pageName);
    		if($page == null){
    			return '<div class="error-block">Error selecting page.</div>';	
    		}
    		// get attachments that might be images.
    		$c = new Criteria();
    		$c->add("page_id", $page->getPageId());
    		$c->add("mimetype", "^image", "~*");
    		$c->add("has_resized", true);
    		$files = DB_FilePeer::instance()->select($c);
    		
    		if(count($files) == 0){
    			return '<div class="error-block">Sorry, we couldn\'t find any images attached ' .
    					'to this page.</div>';	
    		}
    		
    		// ok, we have images. now GOGOGO!!!
    		$out = '<div class="gallery-box" id="gallery-box-' . $galleryId . '">';
    		
    		foreach($files as $file){
    			
    			$src = '/local--resized-images/'.
					$pageName.'/'.$file->getFilename().'/'.$size.'.jpg';
    			$href = 'local--files/'.$pageName.'/'.$file->getFilename();
    			
    			if($size == "original"){
		            $src = $href;
		         
		        }
    			
    			$out .= '<div class="gallery-item '.$size.'">';	
    			$out .= '<table><tr><td>';
    			$out .= '<a href="'.$this->escapeUriAttr($href).'" class="with-lb">';
    			$out .= '<img src="'.$this->escapeUriAttr($src).'" alt="" class="gallery-image-size-'.$size.'"/>';
    			$out .= '</a>';
    			$out .= '</td></tr></table>';
    			$out .= '</div>';
    		}

    		$out .= '</div>';
    		$viewer = $options['viewer'] ?? null;
    		if ($viewer !== 'false') {
    		    $out .= '<script type="text/javascript" src="/common--javascript/lightbox-jquery.js"></script>' . "\n"
    		        . '<script type="text/javascript">' . "\n"
    		        . 'jQuery(function(){' . "\n"
    		        . "jQuery('#gallery-box-" . $galleryId . " a.with-lb').lightBox();    \n"
    		        . '});         ' . "\n"
    		        . '</script>';
    		}
    			
    	 	return $out;

    }
}

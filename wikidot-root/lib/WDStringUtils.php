<?php
/**
 * Wikidot - free wiki collaboration software
 * Copyright (c) 2008, Wikidot Inc.
 * 
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as
 * published by the Free Software Foundation, either version 3 of the
 * License, or (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU Affero General Public License for more details.
 *
 * For more information about licensing visit:
 * http://www.wikidot.org/license
 * 
 * @category Wikidot
 * @package Wikidot
 * @version $Id$
 * @copyright Copyright (c) 2008, Wikidot Inc.
 * @license http://www.gnu.org/licenses/agpl-3.0.html GNU Affero General Public License
 */

class WDStringUtils {
	
	public static $CONVERT_ARRAY = array( 
			// REFCORR-NEXT (m2 FIX 2): live deletes U+2019 (right single
			// quotation mark / curly apostrophe) during slugification, so
			// "O5’s" -> o5s rather than o5-s. Independent cached-live anchors
			// confirm deletion (isn’t->isnt, David’s->davids, O5’s->o5s). The
			// straight apostrophe U+0027 is NOT deleted: live keeps the
			// generic punctuation->hyphen rule ("War is Child's Play" ->
			// war-is-child-s-play), so it has no entry here. Deleting before
			// the 60-byte freelink cut also shifts that cut one byte later.
			'’'=>'',
			// REFCORR13 R13-AGY2 D12: the duplicate `Ä` key collapsed under
			// PHP array-literal last-key-wins to `Ä => A`, so `Äpfel` slugified
			// to `apfel` while `äpfel` slugified to `aepfel`. One `Ä => Ae`
			// restores the upper/lower transliteration symmetry.
			// L1g: deduplicated 65 identical/shadowed repeat keys in this array
			// literal (preserving exact PHP last-key-wins runtime table).
			'À'=>'A','Á'=>'A','Â'=>'A',
			'Ã'=>'A','Ä'=>'Ae','Å'=>'A',
			'Æ'=>'AE',
			'Ā'=>'A','Ą'=>'A','Ă'=>'A',			
			'Ç'=>'C','Ć'=>'C','Č'=>'C','Ĉ'=>'C','Ċ'=>'C',
			'Ď'=>'D','Đ'=>'D','Ð'=>'D',
			'È'=>'E','É'=>'E','Ê'=>'E','Ë'=>'E',
			'Ē'=>'E','Ę'=>'E','Ě'=>'E','Ĕ'=>'E','Ė'=>'E',
			'Ƒ'=>'F',
			'Ĝ'=>'G','Ğ'=>'G','Ġ'=>'G','Ģ'=>'G',
			'Ĥ'=>'H','Ħ'=>'H',
			'Ì'=>'I','Í'=>'I','Î'=>'I','Ï'=>'I',
			'Ī'=>'I','Ĩ'=>'I','Ĭ'=>'I','Į'=>'I','İ'=>'I',
			'Ĳ'=>'IJ',
			'Ĵ'=>'J',
			'Ķ'=>'K',
			// REFCORR13 R13-AGY2 D12: the original Wikidot typo mapped `Ł` to `K`;
			// live resolves `Łukasz` to the user `lukasz`, i.e. `Ł -> l`.
			// strtolower() below folds this `L` to `l`.
			'Ł'=>'L','Ľ'=>'L','Ĺ'=>'L','Ļ'=>'L','Ŀ'=>'L',
			'Ñ'=>'N','Ń'=>'N','Ň'=>'N','Ņ'=>'N','Ŋ'=>'N',
			'Ò'=>'O','Ó'=>'O','Ô'=>'O','Õ'=>'O',
			'Ö'=>'Oe',
			'Ø'=>'O','Ō'=>'O','Ő'=>'O','Ŏ'=>'O',
			'Œ'=>'OE',
			'Ŕ'=>'R','Ř'=>'R','Ŗ'=>'R',
			'Ś'=>'S','Š'=>'S','Ş'=>'S','Ŝ'=>'S','Ș'=>'S',
			'Ť'=>'T','Ţ'=>'T','Ŧ'=>'T','Ț'=>'T',
			'Ù'=>'U','Ú'=>'U','Û'=>'U',
			'Ü'=>'Ue','Ū'=>'U',
			'Ů'=>'U','Ű'=>'U','Ŭ'=>'U','Ũ'=>'U','Ų'=>'U',
			'Ŵ'=>'W',
			'Ý'=>'Y','Ŷ'=>'Y','Ÿ'=>'Y',
			'Ź'=>'Z','Ž'=>'Z','Ż'=>'Z',
			'Þ'=>'T',
			'à'=>'a','á'=>'a','â'=>'a','ã'=>'a','ä'=>'ae',
			'å'=>'a','ā'=>'a','ą'=>'a','ă'=>'a',
			'æ'=>'ae',
			'ç'=>'c','ć'=>'c','č'=>'c','ĉ'=>'c','ċ'=>'c',
			'ď'=>'d','đ'=>'d','ð'=>'d',
			'è'=>'e','é'=>'e','ê'=>'e','ë'=>'e','ē'=>'e',
			'ę'=>'e','ě'=>'e','ĕ'=>'e','ė'=>'e',
			'ƒ'=>'f',
			'ĝ'=>'g','ğ'=>'g','ġ'=>'g','ģ'=>'g',
			'ĥ'=>'h','ħ'=>'h',
			'ì'=>'i','í'=>'i','î'=>'i','ï'=>'i','ī'=>'i',
			'ĩ'=>'i','ĭ'=>'i','į'=>'i','ı'=>'i',
			'ĳ'=>'ij',
			'ĵ'=>'j',
			'ķ'=>'k','ĸ'=>'k',
			'ł'=>'l','ľ'=>'l','ĺ'=>'l','ļ'=>'l','ŀ'=>'l',
			'ñ'=>'n','ń'=>'n','ň'=>'n','ņ'=>'n','ŉ'=>'n',
			'ŋ'=>'n',
			'ò'=>'o','ó'=>'o','ô'=>'o','õ'=>'o','ö'=>'oe',
			'ø'=>'o','ō'=>'o','ő'=>'o','ŏ'=>'o',
			'œ'=>'oe',
			'ŕ'=>'r','ř'=>'r','ŗ'=>'r',
			// REFCORR13 R13-AGY2 D12: the lowercase `ś` entry was missing
			// (only `š` was present), so `ślimak` slugified to `limak`.
			// Live resolves the user `slimak`, i.e. `ś -> s`.
			'ś'=>'s','š'=>'s','ş'=>'s','ŝ'=>'s','ș'=>'s',
			'ť'=>'t','ţ'=>'t','ŧ'=>'t','ț'=>'t',
			'ù'=>'u','ú'=>'u','û'=>'u','ü'=>'ue','ū'=>'u',
			'ů'=>'u','ű'=>'u','ŭ'=>'u','ũ'=>'u','ų'=>'u',
			'ŵ'=>'w',
			'ý'=>'y','ÿ'=>'y','ŷ'=>'y',
			'ž'=>'z','ż'=>'z','ź'=>'z',
			'þ'=>'t',
			'ß'=>'ss',
			'ſ'=>'ss',
			' '=>'-',
			','=>'-',
			'/'=>'-',
			'.'=>'-'
			
		);
		
	public static function toUnixName($text){
		$text = (string) ($text ?? '');
		$text = strtr($text, self::$CONVERT_ARRAY);
		
		// and absolutely purify the string removing all unwanted characters
		$text = strtolower($text);
		$text = preg_replace('/[^a-z0-9\-:_]/', '-', $text);

		// REFCORR275 (#768): live Wikidot preserves a lone `_` or a trailing
		// `:_` (after a non-empty, non-underscore prefix) verbatim, while
		// stripping `_` that has no following `[a-z0-9]` whenever surrounded
		// by `-`, extra `_`, or `:` (including spaces/non-ASCII transliterated
		// to `-`), and normalizing leading/colon-prefixed `[-_]*_+[-_:]*`
		// before `[a-z0-9]` to a single `_`.
		if ($text === '_') {
			return '_';
		}
		// REFCORR277 (#775): chained trailing `:_` segments (e.g. `a:_:_`,
		// `a:_:_:_`, `a:b:_:_`) collapse to `/a` / `/a:b` on live Wikidot rather
		// than recursively preserving each `:_`.
		if (preg_match('/^(.+):_$/', $text, $m) && !preg_match('/(?:^|:)_$/', $m[1])) {
			$prefix = self::toUnixName($m[1]);
			if ($prefix !== '' && $prefix !== '_' && substr($prefix, -2) !== ':_') {
				return $prefix . ':_';
			}
		}

		$text = preg_replace('/(^|:)_+:/', '$1_', $text);
		$text = preg_replace('/[:]{2,}/', ':', $text);
		$text = preg_replace('/[\-]{2,}/', '-', $text);
		$text = str_replace(':-', ':', $text);
		$text = str_replace('-:', ':', $text);
		$text = preg_replace('/(^|:)[\-]*_+[\-_:]*(?=[a-z0-9])/', '$1_', $text);
		$text = preg_replace('/(?<!^)(?<!:)_/', '-', $text);
		$text = preg_replace('/_(?![a-z0-9])/', '-', $text);
		$text = preg_replace('/[\-]{2,}/', '-', $text);
		$text = preg_replace('/[:]{2,}/', ':', $text);
		$text = str_replace(':-', ':', $text);
		$text = str_replace('-:', ':', $text);
		$text = preg_replace('/^\-+/', '', $text);
		$text = preg_replace('/\-+$/', '', $text);
		$text = preg_replace('/^:+/', '', $text);
		$text = preg_replace('/:+$/', '', $text);

		return $text;
	}	
	
}

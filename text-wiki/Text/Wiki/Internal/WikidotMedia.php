<?php

/**
 * Shared media-source grammars used by XHTML renderers.
 *
 * Keep these patterns byte-for-byte aligned with live Wikidot. The Flickr
 * matcher is anchored at the start, accepts decimal photo ids, and treats the
 * optional lowercase-alphanumeric suffix as the secret. It is intentionally
 * not end-anchored, so a renderer can preserve trailing source text exactly as
 * the legacy implementation does.
 */
class Text_Wiki_Internal_WikidotMedia
{
    public const FLICKR_SOURCE = '/^flickr:([0-9]+)(?:_([a-z0-9]+))?/i';

    /**
     * Build the local-file and rendered-image URLs used by image rules.
     * Callers retain their own source validation and page-selection quirks.
     */
    public static function localPaths($source, $size = null, $pageName = null, $trimLeadingSlash = true)
    {
        $qualified = $trimLeadingSlash ? ltrim((string) $source, '/') : (string) $source;
        if ($pageName !== null && strpos($qualified, '/') === false) {
            $qualified = $pageName . '/' . $qualified;
        }
        $file = '/local--files/' . $qualified;
        $render = $size === null
            ? $file
            : '/local--resized-images/' . $qualified . '/' . $size . '.jpg';
        return array('file' => $file, 'render' => $render);
    }
}

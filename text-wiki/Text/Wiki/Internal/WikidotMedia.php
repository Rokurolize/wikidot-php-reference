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
}

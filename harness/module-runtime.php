<?php
// The serving layer's module step. Render/Xhtml/Module.php leaves a
// "\xC3\xBEmodule ...\xC3\xBE" marker in the page body, and live replaces it with the
// module's output after Tidy has run, so that output is never purified.
//
// Module output is page state, so only a render that names its page serves
// modules. RecentThreads prints the same thing on every captured page. The rest
// read the site (ListPages, RecentPosts, TagCloud...), so their output is
// replayed from the page's recording in harness/live-modules/<page>.json, which
// scripts/record_live_modules.py extracts from a saved-page capture. A module
// with no recording keeps its marker.

const REF_MODULE_MARKER = '/\xC3\xBEmodule "([^"]*)"(?: (\S*) )?\xC3\xBE/';

// In a nameless render these modules vanish instead of leaving a marker; many
// historical pins were taken that way.
const REF_SILENT_MODULES = array(
    'listusers', 'mailform', 'comments', 'themepreviewer',
    'whoinvited', 'recentthreads', 'recentposts', 'managesite',
    'forumcategory', 'forumnewthread', 'forumstart', 'forumthread',
    'frontforum', 'membershipapply', 'sitechanges', 'userinfo',
    'listdrafts', 'watchers', 'miniactivethreads', 'minirecentposts',
    'minirecentthreads',
    'pages', 'pagesbytag', 'ratedpages',
    'previouspage', 'nextpage', 'searchusers',
    'searchall', 'sendinvitations', 'adsenseunit',
    'membershipbypassword', 'clone', 'forumminirecentthreads',
    'forumminirecentposts', 'forumminiactivethreads',
);

function ref_serve_modules($html, $pageName) {
    if ($pageName === '') {
        // One line break stays, as if the marker had never reached Tidy.
        return preg_replace_callback(substr(REF_MODULE_MARKER, 0, -1) . '\n*/', function ($m) {
            return in_array(strtolower($m[1]), REF_SILENT_MODULES, true) ? '' : $m[0];
        }, $html);
    }
    $recorded = ref_recorded_modules($pageName);
    return preg_replace_callback(REF_MODULE_MARKER, function ($m) use (&$recorded) {
        if ($recorded && $recorded[0]['marker'] === $m[0]) {
            return array_shift($recorded)['output'];
        }
        if (strtolower($m[1]) === 'recentthreads') {
            return 'later.';
        }
        return $m[0];
    }, $html);
}

function ref_recorded_modules($pageName) {
    $file = __DIR__ . '/live-modules/' . rawurlencode($pageName) . '.json';
    return is_file($file) ? json_decode((string) file_get_contents($file), true)['modules'] : array();
}

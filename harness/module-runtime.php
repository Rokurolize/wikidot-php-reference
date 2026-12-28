<?php
// The serving layer's module step. Render/Xhtml/Module.php leaves a
// "\xC3\xBEmodule ...\xC3\xBE" marker in the page body, and live replaces it with the
// module's output after Tidy has run, so that output is never purified.
//
// Module output is page state, so only a render that names its page serves
// modules. CSS, Rate and RecentThreads print the same thing on every captured
// page and are produced here. The rest read the site (ListPages, RecentPosts,
// TagCloud...), so their output is replayed from the page's recording in
// harness/live-modules/<page>.json, which scripts/record_live_modules.py
// extracts from a saved-page capture. A module with no recording keeps its
// marker.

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

// The rating widget of a page nobody has voted on, for a Rate module without a
// recording. The recorder sets REF_KEEP_RATE_MARKER, so a page with votes gets
// one.
const REF_UNRATED_WIDGET = '<div class="page-rate-widget-box"><span class="rate-points">rating:&nbsp;<span class="number prw54353">0</span></span>'
    . '<span class="rateup btn btn-default"><a title="I like it" href="javascript:;" onclick="WIKIDOT.modules.PageRateWidgetModule.listeners.rate(event, 1)">+</a></span>'
    . '<span class="cancel btn btn-default"><a title="Cancel my vote" href="javascript:;" onclick="WIKIDOT.modules.PageRateWidgetModule.listeners.cancelVote(event)">x</a></span></div>';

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
        switch (strtolower($m[1])) {
            case 'css':
                return ref_serve_css($m[2] ?? '');
            case 'rate':
                return getenv('REF_KEEP_RATE_MARKER') ? $m[0] : REF_UNRATED_WIDGET;
            case 'recentthreads':
                return 'later.';
        }
        return $m[0];
    }, $html);
}

function ref_recorded_modules($pageName) {
    $file = __DIR__ . '/live-modules/' . rawurlencode($pageName) . '.json';
    return is_file($file) ? json_decode((string) file_get_contents($file), true)['modules'] : array();
}

// The stylesheet goes to the page head. show="true" also prints it as a code
// block, which the module runs through Tidy itself.
function ref_serve_css($encodedAttributes) {
    $attributes = Text_Wiki_Parse::getAttrs(urldecode($encodedAttributes));
    if (($attributes['show'] ?? '') !== 'true') {
        return "\n\n";
    }
    require_once 'Text/Wiki/Render/Xhtml/Code.php';
    $wiki = new Text_Wiki();
    $code = new Text_Wiki_Render_Xhtml_Code($wiki);
    $listing = $code->token(array(
        'text' => urldecode($attributes['module_body'] ?? ''),
        'attr' => array('type' => 'css'),
    ));
    return "\n\n" . Text_Wiki_Internal_Stage2Purifier::purifyStage2($listing) . "\n";
}

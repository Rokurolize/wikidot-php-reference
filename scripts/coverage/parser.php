<?php
// Stage-one tests use the rule's native token representation. No
// intermediate stream here is an oracle for saved HTML.
function ruleFor($w, $rule) {
    $w->loadParseObj($rule);
    return $w->parseObj[$rule];
}

function checkRuleSettings() {
    $w = ref_configure_wiki(new Text_Wiki());
    checkContract((new Text_Wiki_Parse($w))->process(array('bytes')) === 'bytes', 'base callback');
    $w->currentFormat = 'XhtmlEditable';
    $toc = ruleFor($w, 'Toc')->process(array('[[toc]]', '', ''));
    checkContract(str_contains($toc, $w->delim), 'editable toc placeholder');
    checkContract(ruleFor($w, 'Iftags')->process(array('', '', '')) === '', 'no page dependency');
    $w->setParseConf('Url', 'post_vars', true);
    $w->source = '[*%%path%% text]';
    ruleFor($w, 'Url')->parse();
    checkContract(!str_contains($w->source, '%%path%%'), 'post variable claimed');
}

checkRuleSettings();

function checkLazyRuleGuards() {
    $w = ref_configure_wiki(new Text_Wiki());
    $footnoteblock = ruleFor($w, 'Footnoteblock');
    $w->source = 'no footnote constructs here';
    $footnoteblock->parse();
    checkContract($w->source === 'no footnote constructs here', 'footnoteblock guard without footnotes');

    $raw = ruleFor($w, 'Raw');
    $w->source = 'no raw constructs here';
    $raw->parse();
    checkContract($w->source === 'no raw constructs here', 'raw guard without at-sign or form marker');

    // An explicitly empty scheme list leaves an empty alternative in Url's
    // regex; its historical scan still matches, so the fast path must not skip it.
    $w = ref_configure_wiki(new Text_Wiki());
    $w->parseConf['Url']['schemes'] = array();
    $out = $w->transform('http://example.com [http://example.org Descr] [[#anchor label]]');
    checkContract($out === '5<a href="http://example.com">http://example.com</a> 7 8]9',
        'empty Url scheme list preserves historical scan');
}

checkLazyRuleGuards();

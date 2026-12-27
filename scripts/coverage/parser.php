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
    checkContract(ruleFor($w, 'Iftags')->process(array('', '', '')) === null, 'no page dependency');
    $w->setParseConf('Url', 'post_vars', true);
    $w->source = '[*%%path%% text]';
    $url = ruleFor($w, 'Url');
    $url->parse();
    checkContract(!str_contains($w->source, '%%path%%'), 'post variable claimed');
    // REFCORR95/257. Historical rule order can leave a math opener
    // visible to Url. Verify the callback partitions the original bytes.
    $tail = '|[[$x$]]';
    $raw = 'https://example.org/' . $tail;
    $w->source = $raw;
    $out = $url->process(array($raw, '', '', $raw));
    checkContract(str_ends_with($out, $tail), 'math suffix outside URL');
}

checkRuleSettings();

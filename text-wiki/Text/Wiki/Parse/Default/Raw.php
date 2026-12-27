<?php
require_once __DIR__ . '/../../Internal/WikidotEntityCodec.php';
require_once __DIR__ . '/../../Internal/OpaqueBodyInspector.php';

class Text_Wiki_Parse_Raw extends Text_Wiki_Parse {
    // Equivalent double-at grammar for the rule inventory.
    public $regex = '/(?<!@)@@(.*?\n?)@@/';

    function parse()
    {
        $this->wiki->vars['rawCancelOwners'] = array();
        $src = $this->wiki->source;

        // Lines that Form quoted. A blank line still renders as a <br />.
        $d = $this->wiki->delim;
        $src = preg_replace_callback("/$d<([^$d]*)>$d/", function ($m) {
            return $this->wiki->addToken('Form', $m[1] !== '' ? array('text' => $m[1]) : array('blank' => 1));
        }, $src);

        if (strpos($src, '@') === false) {
            $this->wiki->source = $src;
            return;
        }

        // REFCORR354: all angle raws allocate first, even inside a later
        // double-at span. Scan to the first closer or LF per opener, so
        // repeated unterminated openers never rescan the rest of the line.
        $out = '';
        $start = $pos = 0;
        while (($open = strpos($src, '@<', $pos)) !== false) {
            if (!preg_match('/>@|\n/', $src, $match, PREG_OFFSET_CAPTURE, $open + 2)) {
                break;
            }
            list($end, $close) = $match[0];
            $pos = $close + strlen($end);
            if ($end === "\n") {
                continue;
            }
            $body = substr($src, $open + 2, $close - $open - 2);
            $text = Text_Wiki_Internal_WikidotEntityCodec::decodeRawEntities($body);
            $out .= substr($src, $start, $open - $start);
            $out .= $this->wiki->addToken($this->rule, array('text' => $text, 'angle' => true),
                false, substr($src, $open, $pos - $open));
            $start = $pos;
        }
        if ($start) {
            $src = $out . substr($src, $start);
        }

        // Match the lazy double-at grammar above without a backtracking
        // limit on long lines. Exactly two closing bytes are claimed.
        // The lookbehind on the next opener still sees the preceding @.
        $out = '';
        $start = $pos = 0;
        while (preg_match('/(?<!@)@@/', $src, $match, PREG_OFFSET_CAPTURE, $pos)) {
            $open = $match[0][1];
            if (!preg_match('/@@|\n/', $src, $match, PREG_OFFSET_CAPTURE, $open + 2)) {
                break;
            }
            list($end, $close) = $match[0];
            // The optional LF is part of the body, even when it is
            // the only byte. Tidy hoists whitespace from the raw span.
            $crossLine = $end === "\n";
            if ($crossLine && substr($src, $close + 1, 2) !== '@@') {
                $pos = $close + 1;
                continue;
            }
            $pos = $close + ($crossLine ? 3 : 2);
            $out .= substr($src, $start, $open - $start);
            $full = substr($src, $open, $pos - $open);
            $out .= $this->process(array($full, substr($full, 2, -2)));
            $start = $pos;
        }
        $this->wiki->source = $out . substr($src, $start);
    }

    function process($matches)
    {
        list($full, $body) = $matches;
        // A nested angle token suppresses the double-at body. Keep
        // its placeholder in the source span for recursive restoration
        // by Html, Mathinline and module ownership (REFCORR353).
        if (Text_Wiki_Internal_OpaqueBodyInspector::containsAnyRule($this->wiki, $body, array($this->rule))) {
            $body = '';
        }
        $id = $this->wiki->addToken($this->rule, array('text' => $body), true, $full);
        // Strikethrough distinguishes a four-at cancellation from
        // other empty tokens when deciding who owns a trailing @ run.
        if ($full === '@@@@') {
            $this->wiki->vars['rawCancelOwners'][$id] = true;
        }
        return $this->wiki->delim . $id . $this->wiki->delim;
    }
}

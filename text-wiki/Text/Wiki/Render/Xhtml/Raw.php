<?php

class Text_Wiki_Render_Xhtml_Raw extends Text_Wiki_Render {

    // A text that holds a token is not valid UTF-8, so it prints as nothing.
    function token($options)
    {
        return '<span style="white-space: pre-wrap;">'
            . str_replace(' ', '&#32;', htmlspecialchars($options['text'], ENT_COMPAT, 'UTF-8'))
            . '</span>';
    }
}

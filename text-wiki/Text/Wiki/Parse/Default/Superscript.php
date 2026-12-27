<?php

class Text_Wiki_Parse_Superscript extends Text_Wiki_Parse {

    // The empty pair comes first: live drops it and pairs the markers after it separately.
    public $regex = "/\^\^\^\^|\^\^([^\s](?:.*[^\s])?)\^\^/U";

    function process($matches)
    {
        if (!isset($matches[1])) {
            return '';
        }
        return $this->wiki->addToken($this->rule, array('type' => 'start'))
            . $matches[1]
            . $this->wiki->addToken($this->rule, array('type' => 'end'));
    }
}

<?php

class Text_Wiki_Parse_Strikethrough extends Text_Wiki_Parse {

    public $regex = "/\-\-([^\s](?:.*[^\s])?)\-\-/U";

    function process($matches)
    {
        return $this->wiki->addToken($this->rule, array('type' => 'start'))
            . $matches[1]
            . $this->wiki->addToken($this->rule, array('type' => 'end'));
    }
}

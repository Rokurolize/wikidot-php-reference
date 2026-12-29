<?php
/** Shared XHTML escaping used by render rules. */
if (!function_exists('wikidotXhtmlEscape')) {
    function wikidotXhtmlEscape($value)
    {
        return htmlspecialchars($value, ENT_COMPAT, 'UTF-8');
    }
}

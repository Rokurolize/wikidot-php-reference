<?php
/**
 * @category   Text
 * @package    Text_Wiki
 * @author     Michal Frackowiak
 * @license    http://www.gnu.org/copyleft/lesser.html  LGPL License 2.1
 * @version    $Id$
 * @link       http://pear.php.net/package/Text_Wiki
 */

/**
 * Math equation.
 *
 * @category   Text
 * @package    Text_Wiki
 * @author     Michal Frackowiak
 * @license    http://www.gnu.org/copyleft/lesser.html  LGPL License 2.1
 * @version    Release: @package_version@
 * @link       http://pear.php.net/package/Text_Wiki
 */
class Text_Wiki_Render_Xhtml_Math extends Text_Wiki_Render {
    
    public $conf = array();

    /**
     *
     * Renders a token into text matching the requested format.
     *
     * @access public
     *
     * @param array $options The "options" portion of the token (second
     * element).
     *
     * @return string The text rendered from the token options.
     *
     */
    
    function token($options) {
        $content = $this->_joinMathSource($options['content']);
        if (!empty($options['suppressed'])) {
            $idPrefix = $this->getConf("id_prefix");
            $equationNumberLabel = '<span class="equation-number">(' . $options['id'] . ')</span>';
            $out = '<div class="math-equation" id="equation-' . $idPrefix . $options['id'] . '"></div>';
            return $equationNumberLabel . "\n" . $out;
        }
        $type = (string) $options['type'];
        $resolved = $this->_resolveEnvironment($type, $content);
        if ($resolved[0] === false) {
            return '<div class="error-block">' . _('Unsupported math environment "' . $this->_escapeMathText($resolved[1]) . '"') . '</div>';
        }

        // REFCORR77: live no longer exposes the original Wikidot PNG-generation
        // boundary. A supported block is served as its escaped LaTeX
        // envelope in the page HTML, with the source's horizontal and line
        // whitespace joined to single spaces. Empty bodies keep the single
        // separator space inside the envelope.
        $env = $resolved[0];
        $body = $resolved[1];
        $wrapped = $body === ''
            ? "\\begin{" . $env . "} \\end{" . $env . "}"
            : "\\begin{" . $env . "} " . $body . " \\end{" . $env . "}";
        $idPrefix = $this->getConf("id_prefix");
        $equationNumberLabel = '<span class="equation-number">(' . $options['id'] . ')</span>';
        $out = '<div class="math-equation" id="equation-' . $idPrefix . $options['id'] . '">'
            . $this->_escapeMathText($wrapped) . '</div>';

        return $equationNumberLabel . "\n" . $out;
    }

    private function _joinMathSource($source) {
        return preg_replace('/[ \t\r\n]+/', ' ', trim($source));
    }

    private function _escapeMathText($text) {
        return strtr($text, array(
            '&' => '&amp;',
            '<' => '&lt;',
            '>' => '&gt;',
            '"' => '&quot;',
            "\0" => ' ',
        ));
    }

    private function _resolveEnvironment($type, $source) {
        static $environments = array(
            'eqnarray', 'align', 'equation', 'gather', 'multline', 'matrix',
            'pmatrix', 'bmatrix', 'Bmatrix', 'vmatrix', 'Vmatrix',
            'smallmatrix', 'cases', 'split', 'gathered', 'aligned',
            'alignedat', 'alignat', 'array', 'subarray'
        );

        if (preg_match('/^\\\\begin\{([A-Za-z0-9*]+)\}(.*)\\\\end\{\1\}$/s', $source, $m)) {
            $env = str_replace('*', '', $m[1]);
            if (in_array($env, $environments, true)) {
                return array($env, trim($m[2]));
            }
            return array(false, $env);
        }

        $env = str_replace('*', '', $type);
        if ($env !== 'equation') {
            if (in_array($env, $environments, true)) {
                return array($env, $source);
            }
            return array(false, $env);
        }

        return array(strpos($source, '&') !== false || strpos($source, '\\') !== false
            ? 'align' : 'equation', $source);
    }
}

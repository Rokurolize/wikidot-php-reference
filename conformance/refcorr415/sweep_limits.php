<?php
// Runs the original recursive Div pattern on the captured sources of REFCORR414 and REFCORR415 under several PCRE settings, and reports which settings fail on exactly the pages that live left empty.
//
// Usage: php conformance/refcorr415/sweep_limits.php [limit ...]
//
// "atomic" keeps the recursion from being re-entered by backtracking, as PCRE did before PCRE2 10.30. It emulates that one rule only, not how an older version counts its steps.

const PATTERN = '/(\n)?\[\[div(\s.*?)?\]\] *\n((?:%s|.)*?)\[\[\/div\]\] */msi';

$cases = array();
foreach (array('refcorr414', 'refcorr415') as $round) {
    foreach (json_decode(file_get_contents(dirname(__DIR__) . "/$round/captures.json"), true)['cases'] as $id => $capture) {
        if (!str_contains($id, 'packed')) {
            $cases[$id] = array("\n" . $capture['source'] . "\n\n", $capture['live_html'] === '');
        }
    }
}
$limits = array_slice($argv, 1) ?: array(100000, 1000000, 5000000, 10000000, 20000000, 25000000, 28000000, 30000000, 50000000, 100000000);
foreach (array('plain' => '(?R)', 'atomic' => '(?>(?R))') as $name => $recursion) {
    foreach (array(0, 1) as $jit) {
        ini_set('pcre.jit', (string) $jit);
        // PHP keeps compiled patterns, so without a difference in the text the second run would reuse the one compiled without JIT.
        $pattern = sprintf(PATTERN, $recursion . "(?#jit$jit)");
        foreach ($limits as $limit) {
            ini_set('pcre.backtrack_limit', (string) $limit);
            $wrong = array();
            foreach ($cases as $id => list($source, $empty)) {
                $failed = preg_replace_callback($pattern, fn($matches) => '', $source) === null;
                if ($failed !== $empty) {
                    $wrong[] = str_replace('refcorr', '', $id) . ($failed ? ' fails' : ' renders');
                }
            }
            echo "$name jit=$jit limit=$limit: ", $wrong ? count($wrong) . ' wrong (' . implode(', ', $wrong) . ')' : 'all ' . count($cases) . ' pages agree', "\n";
        }
    }
}

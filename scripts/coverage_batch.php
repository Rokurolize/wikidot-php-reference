<?php
// Coverage driver for one harness/batch.php mode, run by
// scripts/run_coverage.py as a subprocess per mode:
//   php -d pcov.enabled=1 -d pcov.directory=<repo> \
//       scripts/coverage_batch.php <mode> <output.json> < corpus.jsonl
// PCOV must be loaded and enabled by the caller; this script only starts
// collection, includes the batch harness (which reads the corpus from
// stdin and writes results to stdout), and writes the collected line map
// as JSON: {file: {line: hits}} with hits > 0 for executed lines and -1
// for executable lines that never ran.
if (!extension_loaded('pcov')) {
    fwrite(STDERR, "coverage_batch.php: the pcov extension is not loaded\n");
    exit(2);
}
$mode = $argv[1] ?? '';
$out = $argv[2] ?? '';
if ($mode === '' || $out === '') {
    fwrite(STDERR, "usage: coverage_batch.php <mode> <output.json>\n");
    exit(2);
}
$repo = dirname(__DIR__);
\pcov\start();
$argv = array('batch.php', $mode);
$argc = 2;
include $repo . '/harness/batch.php';
$data = \pcov\collect();
\pcov\stop();
$json = json_encode($data);
if ($json === false || file_put_contents($out, $json) === false || !is_file($out)) {
    fwrite(STDERR, "coverage_batch.php: failed to write coverage data to $out\n");
    exit(2);
}
fwrite(STDERR, "coverage_batch.php: mode=$mode files=" . count($data) . "\n");

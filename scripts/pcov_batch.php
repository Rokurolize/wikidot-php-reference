<?php
// Coverage driver for one harness/batch.php mode, run by
// scripts/run_coverage.py as a subprocess per mode:
//   php -d pcov.enabled=1 -d pcov.directory=<repo> \
//       scripts/pcov_batch.php <mode> <output.json> < corpus.jsonl
// PCOV must be loaded and enabled by the caller; this script only starts
// collection, includes the batch harness (which reads the corpus from
// stdin and writes results to stdout), and writes the collected line map
// as JSON: {file: {line: hits}} with hits > 0 for executed lines and -1
// for executable lines that never ran.
if (!extension_loaded('pcov')) {
    fwrite(STDERR, "pcov_batch.php: the pcov extension is not loaded\n");
    exit(2);
}
$mode = $argv[1] ?? '';
if ($mode === '' || ($argv[2] ?? '') === '') {
    fwrite(STDERR, "usage: pcov_batch.php <mode> <output.json>\n");
    exit(2);
}
// harness/batch.php is included in this same scope and assigns its own
// $out and $mode per case, so the destination path travels in $GLOBALS
// under a name the harness never touches.
$GLOBALS['__coverage_batch_out'] = $argv[2];
$repo = dirname(__DIR__);
\pcov\start();
if (in_array($mode, array('no-ffi', 'disabled-ffi', 'empty-save'), true)) {
    require $repo . '/scripts/coverage/purifier.php';
} elseif ($mode === 'contracts') {
    // Empty stdin initializes the same include path and stubs as the corpus.
    $argv = array('batch.php', 'render');
    $argc = 2;
    include $repo . '/harness/batch.php';
    require $repo . '/scripts/coverage/contracts.php';
    require $repo . '/scripts/coverage/render.php';
    require $repo . '/scripts/coverage/parser.php';
    require $repo . '/scripts/coverage/blocks.php';
    $mode = 'contracts';
} else {
    $argv = array('batch.php', $mode);
    $argc = 2;
    include $repo . '/harness/batch.php';
}
$data = \pcov\collect();
\pcov\stop();
$out = $GLOBALS['__coverage_batch_out'];
$json = json_encode($data);
if ($json === false || file_put_contents($out, $json) === false || !is_file($out)) {
    fwrite(STDERR, "pcov_batch.php: failed to write coverage data to $out\n");
    exit(2);
}
fwrite(STDERR, "pcov_batch.php: mode=$mode files=" . count($data) . "\n");

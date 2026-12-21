<?php
// Separate process: neither a failed FFI initialization nor its static
// cache may affect the mandatory successful Stage 2 corpus measurement.
require_once dirname(__DIR__, 2) . '/text-wiki/Text/Wiki/Internal/Stage2Purifier.php';
if ($mode === 'no-ffi' && class_exists('FFI')) {
    throw new RuntimeException('no-ffi must run without the FFI extension');
}
if ($mode === 'disabled-ffi' && (!class_exists('FFI') || ini_get('ffi.enable'))) {
    throw new RuntimeException('expected disabled FFI bindings');
}
if ($mode === 'empty-save') {
    // Fault injection for the two native save calls. Return empty buffers
    // first, then throw at save time. All initialized buffers must be freed.
    if (extension_loaded('ffi')) {
        throw new RuntimeException('native bindings must be isolated from the test double');
    }
    // Restrict library discovery to the portable soname in this process.
    ini_set('open_basedir', dirname(__DIR__, 2) . PATH_SEPARATOR . dirname($GLOBALS['__coverage_batch_out']));
    set_error_handler(static function ($severity, $message) {
        return str_contains($message, 'open_basedir') && str_contains($message, 'libtidy.so.58');
    }, E_WARNING);
    class FFI {
        public static $library;
        public static int $released = 0;
        public static int $freed = 0;
        public static int $saves = 0;
        public static function cdef($def, $lib) { self::$library = $lib; return new self(); }
        public static function addr($buffer) { return $buffer; }
        public static function memcpy($to, $from, $len) {}
        public function new($name) { return (object) array('size'=>0); }
        public function tidyCreate() { return new stdClass(); }
        public function tidyRelease($doc) { self::$released++; }
        public function tidyBufFree($buffer) { self::$freed++; }
        public function tidySaveBuffer($doc, $buffer) {
            if (++self::$saves > 2) {
                throw new RuntimeException('simulated save failure');
            }
        }
        public function __call($method, $args) { return 0; }
    }
}
foreach (array('first', 'second') as $text) {
    $input = '<p>'.$text;
    if (Text_Wiki_Internal_Stage2Purifier::purifyRecoveredHtml($input) !== $input) {
        throw new RuntimeException('FFI fallback lost source bytes');
    }
}
if ($mode === 'empty-save' && (FFI::$freed !== 6 || FFI::$released !== 2 || FFI::$saves !== 3)) {
    throw new RuntimeException('incomplete native cleanup');
}
if ($mode === 'empty-save') {
    restore_error_handler();
    if (FFI::$library !== 'libtidy.so.58') {
        throw new RuntimeException('expected portable library resolution');
    }
}

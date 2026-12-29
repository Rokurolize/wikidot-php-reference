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
    // Fault injection for the native save call. Return an empty buffer
    // first, then throw at save time. The persistent document and buffers
    // intentionally survive both calls instead of being freed per document.
    if (extension_loaded('ffi')) {
        throw new RuntimeException('native bindings must be isolated from the test double');
    }
    class FFI {
        public static int $created = 0;
        public static int $released = 0;
        public static int $freed = 0;
        public static int $saves = 0;
        public static function cdef($def, $lib) { return new self(); }
        public static function addr($buffer) { return $buffer; }
        public function new($name) { return (object) array('size'=>0); }
        public function tidyCreate() { self::$created++; return new stdClass(); }
        public function tidyRelease($doc) { self::$released++; }
        public function tidyBufFree($buffer) { self::$freed++; }
        public function tidySaveBuffer($doc, $buffer) {
            if (++self::$saves > 1) {
                throw new RuntimeException('simulated save failure');
            }
        }
        public function __call($method, $args) { return 0; }
    }
}
foreach (array('first', 'second') as $text) {
    $input = '<p>'.$text;
    try {
        $output = Text_Wiki_Internal_Stage2Purifier::purifyStage2($input);
    } catch (RuntimeException $e) {
        $output = $e->getMessage();
    }
    if ($output !== ($mode === 'empty-save' && $text === 'second' ? 'simulated save failure' : $input)) {
        throw new RuntimeException('FFI fallback lost source bytes or hid a failure');
    }
}
if ($mode === 'empty-save' && (FFI::$created !== 1 || FFI::$freed !== 0 || FFI::$released !== 0 || FFI::$saves !== 2)) {
    throw new RuntimeException('persistent native state was recreated or released per document');
}

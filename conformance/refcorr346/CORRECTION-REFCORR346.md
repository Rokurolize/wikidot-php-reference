# REFCORR346

Generalizes three OOD live-verified mechanisms: (1) only attributeless `[[table]]` openers demote in `TableadvHelper::isConsecutiveOpenerSeam()`, and `Tableadv::rejectOuterOrFallback()` splits glued `[[/table]]` tails; (2) `Image.php` preserves both VT (`\x0b`) and FF (`\x0c`) before `/` prepending so Stage-2 `libtidy` strips them identically; (3) `ExplicitListParser::neutralizeBlockBoundaryDeflistSeparator()` does not suppress `Deflist` after `Horiz` (`----`).

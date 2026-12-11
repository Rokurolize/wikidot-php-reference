# REFCORR164 — Wave 54 Slot 2 (`Raw.php` fixes for `#335`, `#336`)

- **Base commit:** `27bbc030a0` (`origin/main`)
- **Modified implementation file:** `text-wiki/Text/Wiki/Parse/Default/Raw.php`
- **Issues fixed:**
  - `#335`: `Raw::findDoubleAtClose()` now skips any complete same-line `@<...>@` span preceding a candidate `@@` closer (including `@@` inside `@<...>@` or overlapping its closing `>@`), matching live Wikidot's `@<...>@`-before-`@@...@@` precedence (`@@a @<x@@>@`, `@@[[footnote]]nf[[/footnote]] @<x@@>@`, `@@a @<x@@>@ b@@`).
  - `#336`: In `Raw::parse()`, the glued 3-/4-`@` opener + `@<...>@` discard branch now consumes only 2 closing `@` bytes (`$afterClose + 2`) instead of the entire trailing `@`-run, preserving `(?<!@)` lookbehind blocking on immediately-following `@@` and reserving a trailing `@` that opens a complete same-line `@<...>@` (`@@@<angle>@@@@@z@@`, `||||@@@@<angle>@@@@ ||`, `@@@<a>@@@@<b >@`).
- **Deferred (`#339`):**
  - Live diagnostic probe `w54-s2-diag-01` (`[[table]]/[[row]]/[[hcell]]a[[/hcell]]/[[hcell_]]x\n\ny\n\nz[[/hcell]]/[[/row]]/[[/table]]`) renders `[[hcell_]]x\n<p>y</p>\nz[[/hcell]]\n<table>...` on live Wikidot, proving that `Tableadv` preserves the blank lines and `Paragraph.php` is responsible for treating `Tableadv:rowEnd`/`end` tokens as paragraph-skip tokens (so `z[[/hcell]]` stays bare instead of wrapping in `<p>`, and `x\n\ny` collapses to `xy` when no middle paragraph intervenes). Because `Paragraph.php` is owned by Wave 54 Slot 3, `#339` is intentionally left open and untouched here to avoid merge conflicts.
- **Live probe pages (left in place on `sandbox-for-codex.wikidot.com`):**
  - `w54-s2-diag-01`
  - `w54-s2-diag-02`
  - `w54-s2-diag-03`
  - `w54-s2-diag-04`

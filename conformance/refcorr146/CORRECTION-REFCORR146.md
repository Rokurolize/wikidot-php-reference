# REFCORR146 — Scored `[[span_]]` Opener Newline Strip & Preceding-Line Trailing Space Preservation (`#268`)

- **Issue**: `Rokurolize/wikidot-php-reference#268`
- **Base commit**: `b2ab3e2165`
- **File modified**: `text-wiki/Text/Wiki/Parse/Default/Span.php`
- **Live witnesses** (verified on `sandbox-for-codex.wikidot.com`, 2026-12-12):
  - `http://sandbox-for-codex.wikidot.com/w44-s6-min-01`: `[[span_ class="sp"]] \na\nb\n[[/span]]` -> `<span class="sp">a<br />\nb</span>`
  - `http://sandbox-for-codex.wikidot.com/w44-s6-min-04`: `foo \n[[span_ class="sc"]]bar[[/span]]` -> `foo <span class="sc">bar</span>`

## Root Cause & Fix
1. In `Text_Wiki_Parse_Span::replaceScoredSpanEarly()`, `$inner = trim($bodyRaw, "\r\n")` failed to strip horizontal whitespace (`[ \t]*`) immediately following `[[span_ ...]]` before a line break, leaving a leading `\n` that `Newline` rendered as a spurious `<br />`. Stripping `/\A[ \t]*(?=\r|\n)/` before `trim(..., "\r\n")` removes the opener's trailing horizontal whitespace and immediate newline while leaving same-line leading spaces intact.
2. When `$leadRaw` contained a line break, `$this->earlyRunHasBreak($leadRaw) ? '' : $leadRaw` discarded the entire run, eating trailing horizontal spaces from the preceding line. Extracting the horizontal whitespace prefix before the first `\r`/`\n` (`strcspn($leadRaw, "\r\n")`) preserves the preceding line's trailing space while still collapsing the line break and any indentation on the `[[span_]]` line.

# Runtime differences between live Wikidot and this reference

Live Wikidot's output follows the defaults of an older PHP than the one this repository runs on. This page lists the runtime differences that can change rendered HTML, where the code compensates for each one, and which ones another implementation (such as [ftml](https://github.com/Rokurolize/ftml)) should copy.

Each statement has one of three kinds of support:

- **Live:** a saved Wikidot page recorded in `conformance/` shows it. The round is named.
- **Local:** measured on the reference runtime below, or a documented PHP, PCRE or Tidy change. It says nothing about Wikidot by itself.
- **Unproven:** no evidence in this repository settles it.

"Pinned by" lists rounds that fail when the compensation is switched off. A pin may be a recorded live page or an expectation derived from one; the round says which.

## Runtimes

| Component | This reference (local, December 2026) | Live Wikidot |
| --- | --- | --- |
| PHP | 8.6.1 CLI | Version unproven. The output follows defaults older than PHP 8.1 (see below). |
| Regex engine | PCRE2 10.49, JIT on, `pcre.backtrack_limit=1000000`, `pcre.recursion_limit=100000` | Likely PCRE 8.38–8.45 or PCRE2 10.23 with JIT on, under PHP 7.0–7.2. Live behavior fits one approximately 10,000,000 match-step limit per regex call (see [Empty pages](#empty-pages)). |
| Tidy | libtidy 5.8.0 (`libtidy.so.58`) through FFI | Version unproven. An early study narrowed it to 5.4 or 5.8, which it could not tell apart ([adjudication](../conformance/refval/gallery/ADJUDICATION-CSUSPECT-CODEEMBED-9.md)). Later captures show that it does not know three attributes that 5.8.0 knows (see [Tidy](#tidy-stage-2)). |

Check your own runtime with `php -v` and `php -i | grep -iE 'pcre|ffi'`.

## PHP

| Difference | Live result | Compensation | Pinned by |
| --- | --- | --- | --- |
| **Quote escaping.** Since PHP 8.1, `htmlspecialchars()` and `htmlentities()` default to `ENT_QUOTES \| ENT_SUBSTITUTE \| ENT_HTML401`. Before, the default was `ENT_COMPAT`. | `'` stays literal and `"` becomes `&quot;`. | Renderers pass `ENT_COMPAT`. The global setting is in [`Render/Xhtml.php`](../text-wiki/Text/Wiki/Render/Xhtml.php). | REFCORR44, 59, 66, 70, 72, 77, 85, 95, 99, 128, 132, 356, 389, 392, 395. First settled in [R2-CODE](../conformance/R2-CODE.md) (C4), [Url](../conformance/inline1/url/CORRECTION-HTMLCHARS.md), [Bibliography](../conformance/notes/CORRECTION-R4C1.md) and [Iframe](../conformance/next/iframe/SECTION.md) (C4). |
| **Invalid UTF-8 without `ENT_SUBSTITUTE`** gives an empty string. | A gallery `href` or `src` that contains a raw token delimiter (`0xFF`) becomes `""`. | [`Gallery.php`](../text-wiki/Text/Wiki/Render/Xhtml/Gallery.php) deliberately omits `ENT_SUBSTITUTE`. | REFCORR370 |
| **Invalid UTF-8 with `ENT_SUBSTITUTE`** gives U+FFFD. | A token delimiter inside an email label appears as U+FFFD around the token number. | [`Email.php`](../text-wiki/Text/Wiki/Render/Xhtml/Email.php) passes `ENT_NOQUOTES \| ENT_SUBSTITUTE`. | REFCORR258, 350–355, 357–368, 404 |
| **Delimiters during escaping.** Every parsed document contains `0xFF` delimiters, so escaping must neither empty the text nor lose them. | An authored U+FFFD acts as a delimiter, which can expose token numbers. | `Render/Xhtml.php` swaps delimiters and authored U+FFFD for an ASCII sentinel, escapes, then turns both into delimiters. | REFCORR407, 410, [U+FFFD family](../conformance-ufffd/CORRECTION-R-UFFFD-1.md) |
| **Entity table.** PHP 8.1 kept `ENT_HTML401` as the default, but `ENT_HTML5` decodes more names. | `@<...>@` decodes HTML 4.01 names only; `&apos;` stays literal. | [`Parse/Default/Raw.php`](../text-wiki/Text/Wiki/Parse/Default/Raw.php) passes `ENT_HTML401`. | REFCORR88, 96, 99, 136 |
| **Form feed in `trim()`.** PHP 8.6 strips `0x0C` by default; older versions do not. | A form feed before an attribute name is kept, so the attribute is dropped. A form feed at the start of an image `link` survives until Tidy. | `getAttrs()` in [`Parse.php`](../text-wiki/Text/Wiki/Parse.php) and the [`List`](../text-wiki/Text/Wiki/Parse/Default/List.php), [`Anchorlink`](../text-wiki/Text/Wiki/Parse/Default/Anchorlink.php), [`Div`](../text-wiki/Text/Wiki/Parse/Default/Div.php) and [`Span`](../text-wiki/Text/Wiki/Parse/Default/Span.php) rules pass the old character list. | REFCORR109 (`ak-037`, `ak-077`) for `getAttrs()`; REFCORR345 for the image link. No round pins the lists in the four rules. |
| **Float formatting.** PHP's `precision` is 14 here. This is a setting, not a version change. | `[[#expr 1/3]]` prints `0.333333333333` (12 digits). | [`ExprEvaluator.php`](../text-wiki/Text/Wiki/Internal/ExprEvaluator.php) sets `precision` to 12 while formatting. | REFCORR91 |
| **Static call of an instance method** is a fatal error since PHP 8.0. | Highlighted `[[code]]` works. | [`Code.php`](../text-wiki/Text/Wiki/Render/Xhtml/Code.php) creates the `Text_Highlighter` factory first. | [R2-CODE](../conformance/R2-CODE.md) (C1) |

Several other PHP changes matter when you edit this code, but no live difference is attributed to them:

- PHP 8.0 made `0 == "a"` false (it was true). `[[#expr]]` works on parsed numbers, booleans and null, so this case does not reach its operators.
- PHP 8 throws an exception for division or modulo by zero. `ExprEvaluator` tests the divisor first and prints the live error text (REFCORR91, 285).
- PHP 8.1 deprecates passing null to string functions. `WDStringUtils::toUnixName()` guards against it ([L1g](../conformance/l1g-eall-and-stubs/README.md)).
- Calling `trim()` without a character list strips form feeds on 8.6. Pass the list `" \n\r\t\v\0"` where a form feed can reach the call.

## Regular expressions

### Shared media grammar

The Flickr source grammar is defined once in [`WikidotMedia.php`](../text-wiki/Text/Wiki/Internal/WikidotMedia.php) and consumed by the Image and Gallery renderers. It is case-insensitive, anchored only at the start, and accepts a decimal photo id followed by an optional underscore and lowercase-alphanumeric secret. The matcher deliberately has no end anchor, preserving the legacy renderers' treatment of trailing source text. A Rust port should keep this grammar and its byte-mode semantics together rather than silently tightening either boundary.

### PCRE1 and PCRE2

PHP has bundled PCRE2 since 7.3. One syntax difference is known to have affected this code: PCRE2 rejects an unknown escape such as `\i`, which PCRE1 read as a plain `i`. The original guard in the Math rule contained `\include` and `\input`. Under PCRE2 it failed to compile, `preg_match()` returned false, and the guard silently stopped working. [`Math.php`](../text-wiki/Text/Wiki/Parse/Default/Math.php) now spells it `include\s*\{|input\s*\{`. This restores the PCRE1 reading but is not live-proven, because Wikidot refuses to save such a source ([Math section](../conformance/next/math/SECTION.md), C1).

### Character classes

These points are not PCRE version differences. They are listed because they look like them.

- The patterns in `text-wiki/` run on bytes, without the `/u` flag. In byte mode `\v` matches `0x85`, which is also the last byte of U+2005, so it can damage UTF-8 text. Write `\x0B` and `\x0C` instead (REFCORR40).
- Live treats NBSP and the Unicode separators as ordinary characters in ids and technical attributes. ASCII whitespace collapses; vertical tab and form feed disappear (REFCORR40, 63).

### Limits and recursive patterns

The original rules for paired tags use recursive patterns such as `((?:(?R)|.)*?)`. On this runtime such a pattern gives up on moderately large input. A minimal `[[x]]...[[/x]]` pattern of this shape, with default settings, behaved as follows (local):

| Body size | JIT on | JIT off |
| --- | --- | --- |
| 5,000 bytes | matches | matches |
| 10,000 bytes | `JIT stack limit exhausted` | matches |
| 20,000 bytes | `JIT stack limit exhausted` | matches |
| 100,000 bytes | `JIT stack limit exhausted` | `Recursion limit exhausted` |

Patterns without recursion have a limit too: a lazy `.*?` over 2,000,000 bytes ends with `Backtrack limit exhausted`, with JIT on or off.

On such an error `preg_match()` returns false and `preg_replace()` and `preg_replace_callback()` return null. No exception is thrown. Code that assigns the result straight back to the document loses the whole text.

Live does not fail at the sizes recorded here. REFCORR24 saved 45 table pages, 30 of them above 8,192 bytes and the largest 16,000 bytes, and live parsed the table on every one ([notes](../conformance/CORRECTION-REFCORR24-M1.md)). The reference used to fail on 18 of them because of the JIT stack.

[`WikidotRecursiveScanner`](../text-wiki/Text/Wiki/Internal/WikidotRecursiveScanner.php) therefore replaces the recursive patterns. It finds the same pairs, including the backtracking that turns an unmatched inner opener into text, but remembers each result and uses only short anchored patterns. It serves the Code, Div, Divalign, Iftags, List, Math, Size, Span and Tableadv rules. The `$regex` properties in Code, Divalign, Iftags, Math and Size remain as the definition of the grammar. The result of the backtracking is live behavior and must be kept (REFCORR148, 176, 251, 339); the limits are not.

### Empty pages

A page with many unclosed `[[div]]` tags, or a long tabview without a proper end, comes back from live with an empty `#page-content`, while this reference renders it.

**Live:** REFCORR414 saved five pages. A page of 29 packed cases is empty, although each half of it renders as it does here. Two small pages isolate the cause: 24 `[[div]]` openers with one `[[/div]]` (662 characters) give an empty page, and the same openers with 24 closers (869 characters) render normally. REFCORR415 saved 15 more pages to find the boundary: with one closer, **10 openers render and 11 give an empty page**. Longer text or class names move the boundary, as they add backtracking.

**Local:** the original Div pattern tries every nesting of the openers that have no closer. Each further one multiplies the backtracking by almost four, from about 130,000 steps for 6 openers to 26 million for 10. At the limit the replacement returns null, which erases the text as described above. This explains the empty pages, but it is an inference, because Wikidot does not show the error.

**Limit value (live evidence, partly inferred):** all 17 Div pages in REFCORR414/415, all 117 Tabview pages in REFCORR427, and the eight pre-registered REFCORR432 probes fit one approximately **10,000,000 match-step limit per regex call** on PCRE 8.38–8.45 or PCRE2 10.23 with JIT on. `A-combined` renders even though its Div and Tabview calls together exceed the limit, which shows the limit is per call rather than per page. `A-pairing` also shows the pre-PCRE2-10.43 atomic `(?R)` behavior. The exact value remains inside the 9.73–11.60 million window, and the exact PHP version remains inferred as 7.0–7.2. The earlier 26.9–29.6 million window came from PCRE2 10.43+ non-atomic `(?R)`, a missing second Div pass, and JIT off.

**Tabview:** the same approximately 10,000,000 per-call limit explains the 117 saved pages measured by REFCORR427. The live tab-title group appears to be `\(\s.*?|\)` rather than the historical `\(\s.*?)?`, but that spelling remains inferred.

This reference does not imitate the empty page. An empty capture from a page with several unclosed tags says nothing about the markup on it: split the page or close the tags, and capture again.

**Module654:** `jp/10th-interview-hub` is a deliberate limit-driven divergence. Its unclosed `[[module654 Rate]]` opener scans about 1.29 MB to EOF in `Module654.php`, reaches the server PCRE backtrack limit, and produces an empty live page. A synthetic unclosed opener passes at about 900 kB and fails at about 1.1 MB. The reference keeps rendering the source. `Module654.php` is unchanged.

## Tidy (Stage 2)

Live sends every rendered page through Tidy, and so does [`Stage2Purifier.php`](../text-wiki/Text/Wiki/Internal/Stage2Purifier.php). Most of the visible difference between the raw renderer output and a saved page comes from this step.

### Configuration

| Setting | Value | Evidence |
| --- | --- | --- |
| Library | libtidy 5.8.0 called through FFI | |
| Wrapper | XHTML 1.0 Strict document with the page between two `<!--wrapdelimiter-->` comments | The conformance suite also passes with the Transitional doctype, so no round pins this choice. |
| Encoding | UTF-8 | |
| Options | `indent=0`, `output-xhtml=1`, `wrap=0`, `show-warnings=0`, `show-errors=0` | |
| `preserve-entities` | `1` (the library default is `0`) | 106 of 402 suites failed without it (measured at `8461100`). |
| `tidyCleanAndRepair()` | not called | 96 of 402 suites failed when it was called. |
| Saves | one | A second save, as PHP's tidy extension makes, changed nothing in 7,408 pages (REFCORR413). |

For execution, the purifier keeps one Tidy document and its input and output buffers across calls. It snapshots the configured options once and restores that snapshot before every parse because libtidy deliberately does not reset options after a save; this reuse does not change the wrapper, parse or save pipeline. The wrapper omits only the system identifier because libtidy's version detection reads the XHTML `PUBLIC` identifier, while the remainder of the document head is unchanged. Input without NUL bytes uses `tidyParseString()`; input containing one uses `tidyParseBuffer()` so its length is explicit.

The `tidy` command is not a substitute, because it runs the clean-and-repair step and decodes entities. If FFI or the library is missing, the purifier returns the unrepaired HTML without an error, which looks like a parser bug. Check with:

```sh
php -r '$t = FFI::cdef("char* tidyLibraryVersion(void);", "libtidy.so.58"); echo FFI::string($t->tidyLibraryVersion()), "\n";'
```

### Workaround in `Stage2Purifier.php`

One correction for a library difference remains. libtidy 5.8.0 knows the boolean attributes `muted`, `open` and `playsinline`; live's older Tidy does not.

| Case | libtidy 5.8.0 | Live | Evidence |
| --- | --- | --- | --- |
| `<iframe>` with `muted`, `open` or `playsinline` and no value | `muted="muted"` | `muted=""` | Live HTML: REFCORR413 (all three), `ak-026` in REFCORR108 (`playsinline`), `i183-embed-iframe-open-attr` in REFCORR123 (`open`). Pinned by REFCORR109, 123, 413. |

`renameInIframes()` puts `new-` in front of these names before Tidy runs and takes it off afterwards, so 5.8.0 does not know them either. It changes attribute names inside `<iframe>` tags only, never text within an attribute value, and an explicit `playsinline="playsinline"` keeps its value. The REFCORR413 page tried all 35 boolean attributes on one `<iframe>`, and no others differ: `allowfullscreen` without a value becomes `allowfullscreen="allowfullscreen"` on live too (also REFCORR88).

The file also removes the wrapper and `<body>` tags and trims the result, which are not corrections.

### Behavior that comes from Tidy itself

No code imitates the following; libtidy 5.8.0 does it, and the rounds show the same on live.

| Behavior | Example | Rounds |
| --- | --- | --- |
| Closes a paragraph before a block and leaves the text after it bare | `<p>a<div>b</div>c</p>` → `<p>a</p>`, `<div>b</div>`, `c` | REFCORR180, 205, 286 |
| Drops empty paragraphs, inline elements and `<div>`s without attributes | `<div></div>` → nothing; `<div id="a"></div>` stays | REFCORR87, 101 |
| Keeps a paragraph holding two empty inline elements separated by a space | `@@@@ @@@@` → `<p></p>` | REFCORR126, 341, 344 |
| Repeats an inline element across a boundary it crosses | a link or size around a block | REFCORR123, 224, 350 |
| Wraps loose list text in an item | `<ul>x<li>` → `<li style="list-style: none">x</li>` | REFCORR182, 264 |
| Moves stray table text in front of the table | `<table>t<tr>` → `t<table><tr>` | REFCORR123, 127, 251 |
| Collapses spaces, moves edge spaces out of inline elements, drops a space before `<br />` | `a  b` → `a b` | REFCORR136, 253, 410 |
| Writes U+00A0 as `&nbsp;` and keeps authored entities | `&#39;` stays `&#39;` | REFCORR87, 88 |

### Workarounds that were removed

Five earlier workarounds turned out to hide errors in the parser or the renderers. Do not add them back.

| Workaround | Real cause | Removed in |
| --- | --- | --- |
| U+E001 sentinel that kept empty `white-space: pre-wrap` spans | The Raw renderer hid whitespace from Tidy | REFCORR136 |
| Removing the newline between empty headings | Live keeps the newline | REFCORR197 |
| Moving reopened links into `<div class="code">` | The parser split one link into several | REFCORR350 (narrowed in REFCORR191) |
| Sentinel that kept `<p></p>` for `@@@@ @@@@` | The parser removed the empty elements before Tidy saw them | REFCORR351 |
| Removing the space after the gallery's `lightbox-jquery.js` script | The Gallery renderer printed a line break between its two `<script>` elements, and Tidy made a space of it | REFCORR413 |

If output differs from live after Tidy, compare `harness/batch.php render-raw` with `render` first. Suspect the parser until a saved page shows that the same Stage 1 HTML leaves live's Tidy differently.

## What to copy

For parity with saved Wikidot pages, an implementation in any language must copy:

- `ENT_COMPAT` escaping: `&`, `<`, `>` and `"` are escaped, `'` is not. An authored `&amp;` in text becomes `&amp;amp;`.
- The HTML 4.01 entity table inside `@<...>@`.
- The handling of U+FFFD and of token delimiters that reach the output, if byte parity on such input matters. It exposes internal token numbers.
- The ASCII whitespace rules, with vertical tab and form feed treated separately from spaces.
- 12-digit float output and the `[[#expr]]` error texts.
- The pairing that results from regex backtracking.
- Tidy's repairs, including the three `<iframe>` attributes where live differs from 5.8.0. Comparing with `render-raw` is not enough.

Do not copy:

- PCRE backtracking, recursion or JIT stack limits, or an empty page caused by one (REFCORR414, 415, 427). They depend on server settings and page size and say nothing about the meaning of the markup.
- PHP warnings, deprecations and fatal errors.
- The way this repository compensates: the ASCII sentinel, the scanner's memory, the renamed `<iframe>` attributes and the FFI calls.

When you capture live pages, save one case per page. Cases on a shared page can affect each other: REFCORR410 replaced a REFCORR108 expectation for that reason. An empty capture from a page with many cases is not evidence about any single one.

## Checking a claim on this page

Switch off the compensation, run `python3 scripts/run_conformance.py`, and see which rounds fail. To find rounds by construct or source file, use `python3 scripts/conformance_index.py`. When a runtime upgrade or a new round changes something here, update the table together with the code.

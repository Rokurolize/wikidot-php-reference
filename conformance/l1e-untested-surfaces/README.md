# L1e — untested PHP surfaces (offline regression pins)

Lane `L1e-php-untested-surfaces` (snapshot-131 audit of surfaces the
1843-case clean-parity bank does not exercise warning-freely: the 80
active `Render/Xhtml/*.php` renderers, `Text/Wiki.php` post-parse shims,
multi-call `transform()` state, and harness string/page-var setup).

## Fixed here (each with a pin in `verify_l1e_untested.py`)

- **Button** `Render/Xhtml/Button.php`: `set-tags` has no `$defaultText`
  entry; `text=""`/`text="0"` warned + deprecated. `?? ''` (live empty
  label shape already documented in-code from cached probes).
- **Image** `Render/Xhtml/Image.php`: digit-less `flickr:` src indexed
  `$mat2[1]` unchecked. `?? ''`; `:first` branch pageName `?? ''`.
- **Gallery** `Render/Xhtml/Gallery.php`: digit-less `flickr:` item
  indexed `$mat2[1]`/`[2]` unchecked; `vars['pageName']` read unchecked
  (warns via documented `harness/transform.php`, which unlike
  `batch.php` never set it); `sources` and empty `link` guards.
- **Iftags** `Parse/Default/Iftags.php`: `vars['page']`/`pageName`
  unchecked under `transform.php`.
- **Toc** `Parse/Default/Toc.php`: `strtolower(null)` deprecation when
  `currentFormat` is unset (batch/transform `tokens` mode).
  `Render/Xhtml/Toc.php`: `align` key guards.
- **Social** `Render/Xhtml/Social.php` (dead renderer — parse emits a
  module placeholder): site lookup now uses the lowercased key it
  checks, unknown sites and missing options/vars are warning-free.
- **Tighten B1** `Parse/Default/Tighten.php`: edge-hoist/eject loop was
  hard-capped at 8 passes; a lead/trail space crosses one placeholder
  per pass, so depth-9 nesting left spaces inside `<strong>`. Bound is
  now `max(8, count(tokens)+2)` with the existing no-change break.
- **Tighten B2**: `isInvisibleResidualRange` treated a space-only text
  segment as visible (unlike the sibling pass in the same rule), so a
  heading holding only a whitespace Span atom rendered an inner span
  holding a space. Space/tab-only segments are now transparent.
- **Tighten B3**: paragraph-edge trims required the space immediately
  beside the edge token; a direct-invisible empty-atom placeholder
  blocked the trim (`<p> x</p>` raw). New segment pass trims through
  direct-invisible placeholders only; visible tokens still block.
  The pass is U+FFFD-gated like its sibling passes: ungated, it deleted
  the space between a literal U+FFFD and a placeholder, manufacturing
  the adjacency `renderLiteralUfffdRecovery` treats as a token-index
  leak (pr-reviewer blocking issue on the first head; gated output
  verified byte-identical to the `2ecf738` baseline on U+FFFD shapes
  and pinned in the verifier §G).
- **Newline** `Parse/Default/Newline.php`: `_blockSkipList()` cached the
  first instance's Paragraph `skip` conf in a function static, leaking it
  to every later `Text_Wiki` instance in the process (proven pre-fix by
  `blockskiplist_driver.php`: second instance returned the first's list).
  Resolved per call now; `loadParseObj` early-returns once loaded.
- **Harness** `harness/transform.php`: injects the untagged page object
  and page name exactly as `batch.php` does per case, so single-shot
  renders no longer diverge from batch/production var setup.
- **State-leak negative pinned (subagent C)**: sequential `transform()`
  calls restart footnote/TOC/equation counters in every entry point
  (`Text_Wiki::parse()` resets `vars`); the toc-id/equation/footnote
  normalizer buckets are live page-scoping semantics, not reuse leaks.

B1/B2/B3 change do not change any final (post-tidy) bytes: libtidy
already masked the raw defects; the pins assert raw and final bytes.

## Deliberately not patched (live oracle required, appended to backlog)

- Gallery href/src attribute escaping: a quote in a gallery item source
  breaks out of the attribute in Stage-1 raw and the injected handler
  survives Stage-2 tidy in the php final (sibling Image escapes). The
  correct live shape (entity-escape vs percent-encode) is undecidable
  offline; queued as live probes instead of guessed.
- Collapsible `leading_size_newline` Wiki.php shim never fires (its
  suffix precondition is contradicted by intervening `</p>`/`</li>`
  renders); final is tidy-repaired. Queued for a live pin before any
  raw-shape guess.
- Crossed-scope finals (div/span, span/strong, size×collapsible,
  heading×collapsible duplicate `toc0`, bare-inline div final) from
  the 240-case shim matrix: queued where the final shape is the
  question.

Process note: `harness/batch.php` and sibling batch drivers suppress
`E_WARNING|E_DEPRECATED`, which hid every E_ALL defect above from
prior censuses. `transform.php` keeps warnings; the verifier above
uses it plus a true-E_ALL tokens driver. Consider an E_ALL stderr
sweep as a recurring gate (not changed here to keep this diff focused).

Run: `timeout 120 python3 conformance/l1e-untested-surfaces/verify_l1e_untested.py`

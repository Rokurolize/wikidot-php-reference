# Rust port contract

This document records the contracts a Rust implementation must preserve when it replaces the PHP reference. The saved-page renderer remains the behavioral oracle. These details are read from the current parser and purifier implementation and are covered by the conformance corpus.

## Stage 1 rule order

`Text_Wiki::$rules` applies these rules in this exact order. Rule order allocates token IDs and shields source text from later rules, so it is part of the output contract.

```text
Include, Prefilter, Delimiter, Code, Form, Html, Modulepre, Module,
Module654, Raw, Rawold, Expr, Iftags, Comment, Iframe, Date, Math,
Concatlines, Freelink, Equationreference, Footnote, Footnoteitem,
Footnoteblock, Bibitem, Bibliography, Bibcite, Divprefilter, Anchor, User,
Blockquote, Heading, Toc, Horiz, Separator, Clearfloat, Break, Anchorlink,
Span, Size, Div, Divalign, Collapsible, Tabview, Note, Gallery, List,
Deflist, Table, Tableadv, Button, Image, Embed, Social, File, Center,
Newline, Paragraph, Mathinline, Url, Email, Interwiki, Colortext, Strong,
Emphasis, Underline, Strikethrough, Tt, Superscript, Subscript,
Typography, Tighten
```

The commented-out entries in the PHP table are inactive and must stay inactive unless a live-backed correction changes the contract. `Mathinline` follows `Paragraph` and precedes `Url` and `Email`.

## Token and delimiter contract

- The delimiter byte is `0xFF`. A parser replacement is the byte sequence `FF`, decimal token ID, `FF`.
- Token IDs are document-local, start at `1`, increase monotonically, and reset for every fresh parse, including independent documents handled by one process.
- Each token is a pair of `(rule_name, options_map)`. The numeric ID is the array position and is not reused during a parse.
- Stage 1 rendering scans delimiter pairs from left to right. A delimiter without a partner is removed. An authored delimiter immediately before a placeholder consumes the opening delimiter, leaving the digits as source text. This pairing behavior is parity-invariant.
- `render-raw` returns the Stage 1 fragment after token rendering and before Tidy. `render` always sends that fragment through Stage 2.

## PCRE and string boundaries

The PHP parser uses PCRE patterns without the `u` modifier unless a rule explicitly adds it. Ported regular expressions therefore operate on bytes by default. `strlen`, `substr`, `strpos`, `stripos`, `substr_compare`, and `PREG_OFFSET_CAPTURE` offsets are byte offsets. Do not reinterpret offsets as Unicode scalar indexes.

HTML escaping is UTF-8 `ENT_COMPAT`. Attribute and text escaping must preserve the existing entity choices. The parser may carry invalid UTF-8 token bytes internally, including the `0xFF` delimiter, so escaping is performed only by the renderer at the same rule boundary as the PHP implementation.

## Stage 2 `libtidy.so.58` contract

Stage 2 runs unconditionally for every render. It wraps the Stage 1 fragment in the fixed XHTML document used by `Text_Wiki_Internal_Stage2Purifier`, calls the `libtidy.so.58` FFI API, extracts the body, and trims the wrapper boundary. The exact Tidy options are:

```text
indent=no
output-xhtml=yes
wrap=0
preserve-entities=yes
show-warnings=no
show-errors=0
```

The implementation must call `tidyParseBuffer` and `tidySaveBuffer` without `tidyCleanAndRepair`. If FFI or `libtidy.so.58` cannot be loaded, the reference returns the unpurified Stage 1 fragment.

Before Tidy, boolean iframe attributes that old Tidy does not know are temporarily renamed. After body extraction they are restored byte-for-byte. The protected attributes are `muted`, `open`, and `playsinline`, including their empty-value form such as `muted=""`.

## Verification surface

A port is compatible only when it agrees with the reference for all four harness modes: `expand`, `tokens`, `render-raw`, and `render`. The repository gates are the complete conformance suite, the script unit tests, and the corpus differential. Any intentional behavioral change requires a new provenance-backed REFCORR round.

## Shared parser contracts

The PHP reference centralizes these boundaries for a Rust port. `WikidotMedia::localPaths` assembles `/local--files/` and `/local--resized-images/` paths after each caller applies its own source and page rules, including the Gallery leading-slash quirk. `WikidotColor::normalize` handles hexadecimal colors and returns an explicit invalid marker while renderers preserve the authored fallback. `WikidotAttributePolicy` defines shared key selection and ASCII whitespace collapsing, with rule-specific key lists retained by each parser. `WikidotUrl::assemble` applies the legacy template-or-append URL rule, and `WikidotUrl::escape` is the XHTML escaping boundary used by URL rendering.

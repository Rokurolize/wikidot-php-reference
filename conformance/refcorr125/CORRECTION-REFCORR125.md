# CORRECTION-REFCORR125: Wave 40 Batch A — Inline Formatting & Anchor (#194-#198)

REFCORR125 resolves five live-verified inline formatting and anchor divergences filed from Wave 39 parity sweeps against `sandbox-for-codex.wikidot.com` (`Rokurolize/wikidot-php-reference#194` through `#198`) and pins offline regression coverage for all five issues. All verification ran 100% offline (`OFFLINE_LOCK=1 WIKIDOT_LIVE_DISABLED=1`) using the saved-page live HTML recorded in issues `#194`–`#198`.

## Summary of fixes

- `#194` (`Parse/Default/{Emphasis,Underline,Strikethrough,Superscript,Subscript,Tt}.php`): Reject matches whose body contains a `List` token with `type === 'explicit_raw_nl'` (matching `Strong` / `Colortext` from REFCORR111), so inline delimiters inside explicit list items (`[[ul]][[li]]...[[/li]][[/ul]]`) do not pair across a nested native list newline.
- `#195` (`Parse/Default/Anchor.php`): Tag `end` tokens emitted by the blank-line-split `[[a ...]]\n\n[[/a]]` branch with `blank_line_split => true`, and skip scored `[[a_]]` preceding `\n{1,2}` stripping when preceded across `\n\n` by a blank-line-split anchor token, preserving `<p><a ...></a></p>` above the standalone scored `<a ...></a>`.
- `#196` (`Parse/Default/Anchor.php`): Add `'^^'` and `',,'` to the inline-closer allowlist (`$closesInline`) so trailing spaces inside `[[a ...]]text [[/a]]` are not hoisted outside `[[/a]]` immediately before closing `^^` or `,,` delimiters.
- `#197` (`Parse/Default/{Strong,Emphasis,Underline,Superscript}.php`): Guard `**`, `//`, `__`, and `^^` immediately after simple-table `Table` `cell_start` tokens with `edge_lead` set using a temporary `\x0B` sentinel during `parse()` (matching `Subscript` REFCORR44 / `Strikethrough` REFCORR54) so they cannot act as closers for spans opened in an earlier cell.
- `#198` (`Parse/Default/Anchor.php`): Allow matched mid-line nested `[[a]]` elements with adjacent `[[/a]]` closers (`$closeCount === $numInner && $consumedText === ''`) to split into sibling `<a>` elements, fixing 3-deep mid-line matched nesting while preserving `refcorr94`'s frozen text-between-closers pin.

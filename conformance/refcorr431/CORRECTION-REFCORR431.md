# REFCORR431

Live saved-page probes for all nine Astra Green `ref-suspect-needs-live-probe` clusters. The PHP reference at snapshot-217 matched every captured saved page byte-for-byte after harness normalization; these are live-proven FTML divergences. C016 was submitted with its exact terminal newline witness; Wikidot savePage trims that newline, so the conformance pin renders the recorded saved source and preserves the submitted witness in `probe_source` / `submitted_source`.

Root cause groups: C002/C008/C011/C016/C021 (TOC boundary placement) and C035/C036/C048/C054 (raw, collapsible, link, and footnote boundary placement).

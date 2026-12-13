# REFCORR337 — Tableadv Scored Inline Container Generalization & Html-Before-Module Live Pin

Live-captured on `https://sandbox-for-codex.wikidot.com` (`oc-probe-20261214-01` and `oc-probe-20261214-08`, `2/2 saved_source_matches=True`, authenticated AMC `list/ListPagesModule` with `separate="yes"` and `%%content%%`).

## Findings & Changes
1. **`Tableadv.php` (`refcorr337-02` / `oc-probe-20261214-08`)**: Generalized scored-container tail-newline suppression from `$erule === 'Span'` to `in_array($erule, array('Span', 'Anchor'), true)` when `$etype === 'end' && !empty($eopts['scored'])`, matching live Wikidot's suppression of `<br />\n` after `[[a_ ...]]sp[[/a]]` before `[[/cell]][[/row]]`.
2. **`Wiki.php` rule order (`refcorr337-01` / `oc-probe-20261214-01`, non-regression pin)**: Live Wikidot renders `<iframe src="/oc-probe-20261214-01/html/fdeefc199af3689e08577f77f0ce79d7e39bfa6b-..."></iframe><br />\n[[/module]]<br />\nafter`, proving `Html` MUST remain before `Module` in `Wiki.php::$rules` (and `renumberModuleFamilyBeforeRaw()` remains required for REFCORR70 token-ID parity).

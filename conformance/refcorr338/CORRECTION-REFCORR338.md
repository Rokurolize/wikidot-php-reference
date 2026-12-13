# REFCORR338 — Math.php Module Suppression & Heading.php Trailing Space Before Empty Inline Directives

Live-captured on `https://sandbox-for-codex.wikidot.com` (`oc-probe2b-20261214-01` and `oc-probe2b-20261214-06`, `2/2 saved_source_matches=True`, verified on both direct `#page-content` HTML and authenticated AMC `list/ListPagesModule` `separate="yes"` `%%content%%`).

## Fixes
1. **`Math.php` (`refcorr338-01` / `oc-probe2b-20261214-01`)**: Extended the `Math` suppression rule set to include `Module`, `Modulepre`, `Module654`, and `Form` alongside `OpaqueBodyInspector::MATH_SUPPRESS_RULES`, so `[[math]]` bodies containing earlier module-family tokens advance the equation counter and emit an empty `<div class="math-equation" id="equation-1"></div>` without leaking raw token placeholders (`\begin{equation} \xFF1\xFF \end{equation}`).
2. **`Heading.php` (`refcorr338-02` / `oc-probe2b-20261214-06`)**: Generalized REFCORR221's trailing-space preservation (previously limited to empty `Raw` tokens `@@@@`) to also cover trailing empty inline directive pairs (`[[span]][[/span]]`, `[[a]][[/a]]`, `[[size ...]][[/size]]`), preserving `<h1 id="toc0"><span>Head </span></h1>` across Stage-2 `libtidy`.

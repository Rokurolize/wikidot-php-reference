# CORRECTION-REFCORR379 — `subarray` math environment

The official `doc-wiki-syntax:math` page lists `subarray` among the supported math environments, while the reference renderer rejected both an explicit `type="subarray"` and a whole-body `\begin{subarray}` form with `Unsupported math environment "subarray"`.

Live evidence: Account A saved `www-doc-fix-ftml-20261222-subarray-math-env` on `sandbox-for-codex.wikidot.com` on 2026-12-22T08:05:31Z (page `1470382885`, revision `0`, revision id `1549186913`, URL `https://sandbox-for-codex.wikidot.com/www-doc-fix-ftml-20261222-subarray-math-env`). The page source contained `[[math type="subarray"]]`, a whole-body `\begin{subarray} x \end{subarray}` block, an `array` control block, and an inline `\begin{subarray}` expression. Two saved-page fetches were byte-identical, the ViewSource read-back matched the submitted source, and the saved `#page-content` rendered equation blocks for both `subarray` forms beside the `array` control and the inline math span.

Fix: add `subarray` to the `_resolveEnvironment()` environment list in `text-wiki/Text/Wiki/Render/Xhtml/Math.php`. The explicit and whole-body forms then render the standard escaped `\begin{subarray} ... \end{subarray}` envelope with equation numbering, matching the saved page.

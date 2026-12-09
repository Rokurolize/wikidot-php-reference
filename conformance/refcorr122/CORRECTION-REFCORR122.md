# REFCORR122 — Opaque-scheme Freelink `class="newpage"` omission (`H11-06`, `H08-14`) and `H12-15` `module654 CSS` boundary

## Provenance

Zero live Wikidot network calls were made in this round (`live_access_in_this_round: false`). All pins are grounded in existing frozen Tier-1 saved-page captures in this repository:

- **`H11-06` & `H08-14` (`LIVE_PIN:wikidot-php-reference:conformance/refcorr90/captures.json:2269-mailto-upper` and sibling G5 `#2269` captures `2269-mailto-label`, `2269-tel-mixed`, `2269-news-upper`, `2269-sms-upper`, `2269-mailto-lower-ctrl`):** `https://sandbox-for-codex.wikidot.com/ftml-g5-links-email-20261208-051440-c3d5e589` (rev `0` / `1548874377`).
- **`H12-15` (`LIVE_PIN:wikidot-php-reference:conformance/module/modulepre/captures.json:known-css-654`):** `muse-probe-r2mod-modulepre-known-css-654` (saved-page capture).

## Corrections and boundary findings

1. **`H11-06` & `H08-14` (`text-wiki/Text/Wiki/Parse/Default/Freelink.php`, `text-wiki/Text/Wiki/Render/Xhtml/Freelink.php`):** REFCORR90 (`#2269`) correctly made non-`://` opaque URL schemes (`feed:`, `blob:`, `dns:`, `mailto:`, `mms:`, `news:`, `nntp:`, `tel:`, `sms:`, `skype:`, `xmpp:`) case-sensitive in `WikidotPageName::isUrl()` so uppercase/mixed-case targets (`MAILTO:a@b.com`, `MAILTO:Boss@Example.com`, `Tel:12345`, `NEWS:comp.lang.rust`, `SMS:+1234567890`) slugify as local `/scheme:slug` links. However, the renderer still emitted `class="newpage"` on those local links, whereas live Wikidot's frozen G5 captures omit `class="newpage"` (previously masked in `refcorr90` via `match_mode: "strip_newpage"`). `Freelink` parse now marks unstarred, non-leading-space uppercase/mixed-case opaque-scheme local targets with `skipNewpage => true`, and `Freelink` Xhtml render omits `class="newpage"` when `skipNewpage` is set. Ordinary nonexistent category links (`[[[foo:bar]]]`), leading-space targets (`[[[ MAILTO:a@b.com]]]`), starred local targets (`[[[*MAILTO:a@b.com]]]`), and lowercase external links (`[[[mailto:a@b.com]]]`) remain unchanged.
2. **`H12-15` (`[[module654 CSS]]` with unclosed `[[code]]` — deliberate serving-layer boundary):** Lowercase `[[module654 CSS]]` is rewritten to `[[module CSS]]` by the upstream-unmodified `Modulepre` prefilter and parsed by `Module` into a single `Module` token (`moduleName => "CSS"`, with the unclosed `[[code]]` and `**ZXQ15**` contained cleanly inside `module_body` with zero leakage). On live Wikidot (`known-css-654`), the serving layer expands `þmodule "CSS" ... þ` into the page `<head>`, leaving `#page-content` empty. As documented in `conformance/R2-MODULE.md` (X6) and `conformance/refcorr64/CORRECTION-REFCORR64.md`, the offline parser harness intentionally preserves the `þmodule "CSS" ... þ` handoff wire (pinned across `refcorr43`, `refcorr44`, `refcorr61`, `refcorr64`, `refcorr84`, and `refcorr85`). No parser/renderer code change is made for `H12-15`; `verify_refcorr122.py` pins the single-token parse and zero-leakage invariant as a control.

## Reconciled older verifiers

- `conformance/refcorr90/verify_refcorr90.py`: added a `REFCORR122` addendum reconciling the 5 `#2269` opaque-scheme pins (`2269-mailto-upper`, `2269-tel-mixed`, `2269-news-upper`, `2269-mailto-label`, `2269-sms-upper`) without modifying frozen `captures.json`, `expected.json`, `before-render.jsonl`, `after-render.jsonl`, or `.before-refcorr90`.

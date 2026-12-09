# L1g — Target #4 (`WDStringUtils`, `ozone-stubs`, `wiki-config`), 71-rule `E_ALL` sweep, and L1d fuzz triage

Offline audit and regression pins for the skipped `L1e` Target #4 surfaces (`wikidot-root/lib/WDStringUtils.php`, `harness/ozone-stubs.php`, `harness/wiki-config.php`), plus a non-breaking `E_ALL` sweep across all 71 active `Text_Wiki` rules (`0` stderr bytes across render, render-raw, and tokens modes).

## Fixed offline-provable defects

- `wikidot-root/lib/WDStringUtils.php`: guarded `toUnixName(null)` against PHP 8.x `E_DEPRECATED` in `trim(null)` and deduplicated 65 identical/shadowed duplicate keys in `$CONVERT_ARRAY` (preserving exact 193-key runtime array identity).
- `harness/ozone-stubs.php`: guarded `null` inputs in `mkdirfull()`, `ref_page_id()`, `RefPage::__construct()`, `DB_PagePeer::selectByName()`, `DB_PagePeer::selectByPrimaryKey()`, `DB_PagePeer::selectBySiteAndName()`, `ModuleManager::canWikiUseModule()`, `Criteria::add()`/`getCondition()`, `WDRenderUtils::renderUser()`, and `FlickrHandler::photos_getInfo()`; aligned `RefSite` and `RefWikiSite` methods (`getUnixName()`, `getLocalFilesPath()`); wired `Criteria::getOrders()` into `DB_FilePeer::lookupFiles()` so `:first`/gallery filename ordering is respected; URL-encoded `FlickrHandler::buildPhotoURL()` path segments.
- `harness/wiki-config.php`: prevented `wikiPageExists()` from emitting `E_WARNING` + `TypeError` when `$GLOBALS['REF_EXISTING_PAGES']` is unset or non-array, and preserved pre-populated `$GLOBALS['REF_EXISTING_PAGES']` on require.

## Run

`timeout 60 python3 conformance/l1g-eall-and-stubs/verify_eall_71_rules.py`

# REFCORR390: an unknown user is an error, not an account

For a name that belongs to nobody live prints `<span class="error-inline"><em>NAME</em> does not match any existing user name</span>`. `Render/Xhtml/User.php` has that branch, but the harness made up an account for every name, so nothing reached it. `DB_OzoneUserPeer::selectOne()` now returns null for a name outside `harness/live-users.json`.

A name can therefore render as unknown because no capture has shown it yet. When a new capture shows a real account, add it to the directory. `refcorr371` confirms the rule on an older capture: its saved page renders `[[*user wikidot]]` as unknown, and the harness-made account pinned there is superseded.

The regression case is saved page `wpr-bh-mq261226-04` (page 1470397255, revision 1549244390, 2026-12-26T02:57:14Z). The verifier renders it under that page name and compares it with the captured HTML. No live access was used in this round.

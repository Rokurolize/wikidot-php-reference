# REFCORR389: users come from a captured directory

`[[user]]` and `[[*user]]` print the account's id, display name and avatar hash. The harness invented all three: a CRC of the name as id, the unix name as display name, and a fixed `timestamp=0` in the avatar URL.

`harness/live-users.json` now holds the accounts seen in captures: the 57 in the fix-queue captures and 30 from the older rounds `refval`, `refcorr45`, `refcorr133` and `refcorr377`. Three details come from the captures:

- The avatar URL ends in `&amp;v=<hash>`. It never carries `timestamp=0`, so that parameter is gone. An account whose hash no capture shows gets no version parameter.
- Display names keep their case and separators (`Anxiety Incorporated`, `XKY`).
- A renamed account answers its old name with the new one. `[[*user TheBoxOfFun]]` renders as `existence_null_01030`. Such entries have a `unix_name`.

A round can still bring its own directory in the case's `users` field. `refcorr103`, `refcorr133` and the table framing round now do so, because their pins are about markup and name handling and use the ids the harness invented.

The regression case is saved page `wpr-bh-mq2-57` (page 1470399434, revision 1549252262, 2026-12-26T13:07:03Z). The verifier renders it under that page name and compares it with the captured HTML. No live access was used in this round.

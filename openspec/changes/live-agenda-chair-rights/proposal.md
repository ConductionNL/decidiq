# The chair changes the live agenda without being an admin

## Why

During a meeting the chair has to follow what happens: add an item that comes up, drop one that is no longer needed, move one forward. REQ-LIV-001 promises this, but only a Nextcloud admin can do it. A non-admin chair gets 403 on PATCH and DELETE of an agenda item someone else created, because the AgendaItem schema allows update and delete only for `decidiq-administrators` and the owner. `PUT /api/agendas/{id}/reorder` answers 500 for the same reason. The live page has no plain add or remove for the chair, and approving or rejecting a proposal saves through the object store, so it fails the same way.

Source: ConductionNL/decidiq#3647, under epic ConductionNL/decidiq#3642. Found in a live test at 8364759. Related: #1374.

## What changes

- Who may change an agenda item comes from the chair and secretary roles of the meeting's body, checked server-side by `AgendaAuthorizationGuard` before every write. Being a Nextcloud admin is no longer needed.
- While the meeting is `opened`, the chair or secretary adds, edits, removes and reorders items through decidiq's agenda routes, and approves or rejects proposals through a guarded route.
- An ordinary member gets 403 from each of these routes and sees no controls.
- The reorder route answers 200 for a non-admin chair, not 500.
- REQ-LIV-001 drops its @e2e exclusion (debt in #1277) for a Playwright test as a non-admin chair.

## Impact

- Capability `agenda-live-management`: REQ-LIV-001 modified, new REQ-LIV-005.
- Routes: `POST /api/agendas/{meetingId}/items` (shared with #3646), `PATCH` and `DELETE /api/agendas/{meetingId}/items/{itemId}`, `PUT /api/agendas/{meetingId}/items/{itemId}/proposal`; `PUT /api/agendas/{meetingId}/reorder` fixed.
- `AgendaBuilder`: direct "Add item" for the chair, remove with `CnDeleteDialog`; accept and reject call the guarded route.
- Board DcLiveMeeting ("Add item", remove) matched.
- The `status` property on AgendaItem comes from `members-add-agenda-items` (#3646); whichever story lands first adds it.
- The chair and secretary roles are read from the body's memberships once `one-place-for-body-members` (#3652) lands; until then from the participant roles the guard reads today.

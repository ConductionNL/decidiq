# An agenda item links to the Nextcloud places it is discussed from

## Why

Many agenda points are discussed from something that already lives in the same Nextcloud. A management team, for example, goes through its incidents every Monday from an incident dashboard, its project hours from a Deck board, its sales and finance from their own dashboards. Today an agenda item cannot point at any of them. The AgendaItem schema has `title`, `description`, durations, `itemType`, `isRecurring`, ordering and the meeting, but no links. Documents and proposals attach as related decidiq objects, not as places in Nextcloud. So members paste URLs into the description, where they are not previewed, not checked, and copied to the public portal along with the rest of the text.

These points are usually standing agenda points. A link that has to be added again to every weekly meeting is a link nobody keeps up.

Source: requirement from Ruben for epic ConductionNL/decidiq#3642 (a body's weekly meeting and written decisions), 31 Dec 2026.

## What changes

- An agenda item carries zero or more links to places in the same Nextcloud: a Launchpad board or dashboard, a Deck board, a Files folder, an app page, an OpenRegister object, any internal page. Each link has a label, which defaults to the title Nextcloud resolves for it.
- Links are picked with Nextcloud's own link picker (the Smart Picker, `NcReferencePickerModal` from `@nextcloud/vue`) or pasted.
- Only links to this Nextcloud are accepted, checked server-side against the instance's own addresses. Links to other sites are refused, with a hint to put them in the description.
- Links render as Nextcloud reference previews where a reference provider knows the target, and as a plain titled link otherwise. They open in the same Nextcloud, in the same tab by default and in a new tab on request.
- Links show on the meeting agenda, on the live meeting view, on the agenda item, and on the agenda and minutes as members read them. A link never reaches a public surface: the portal, the public agenda, the published minutes and the open data API leave links out, label included.
- A link grants nothing. A member who cannot open the target sees the label marked "No access".
- Links on a series' standing agenda items are copied onto every meeting the series generates, together with the item (REQ-MSR-006, ConductionNL/decidiq#3643).
- Whoever may edit the item may add, change and remove its links. There is no separate permission.

## Impact

- New capability `agenda-item-links`: REQ-AIL-001 to REQ-AIL-007.
- Register: `links` on AgendaItem and on the items of AgendaTemplate, in a `register.d` fragment.
- Backend: one validator, `AgendaItemLinks`, used by the agenda item routes and by a pre-save listener on OpenRegister's object events, so no write path skips it. `AgendaItemCopier::KEPT_FIELDS` and `src/utils/agendaCopy.js` gain `links`. Public projections (published agenda payload, publication record, catalogue publication, portal reads, ORI API) drop `links`.
- Frontend: a shared links block in `@conduction/nextcloud-vue` (picker, paste, preview, "No access" state), used on the meeting agenda, the live meeting view, the agenda item page, the members' published agenda and minutes, and the series' standing agenda editor.
- Boards DcMeeting, DcLiveMeeting and DcEditSeries gain the links block; they are drawn separately on identity.conduction.nl/screens.
- Interplay: ConductionNL/decidiq#3643 (standing agenda, PR #3657) needs no change; adding `links` to the copied fields is part of this change. Who may edit an item comes from ConductionNL/decidiq#3646 and #3647.
- Nothing is specific to one body or one kind of meeting: any body's agenda items can carry links.

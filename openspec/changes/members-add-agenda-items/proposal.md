# Members add agenda items until the meeting opens

## Why

A small body, such as a management team with a weekly Monday meeting, wants its members to fill the agenda themselves. Today that works by accident and without limits: a member's item goes straight onto the agenda and can still be added after the chair opened the meeting, because there is no lifecycle check. The proposal flow that should hold items for review is dead: `AgendaBuilder.submitProposal` saves `status: 'voorstel'`, the AgendaItem schema has no `status` property, so OpenRegister drops it and the chair's "Proposed items" inbox never fills. Members also see an "Open meeting" button the server already refuses.

Source: ConductionNL/decidiq#3646, under epic ConductionNL/decidiq#3642. Found in a live test at 8364759.

## What changes

- A body chooses how members put items on the agenda with the setting `agendaSubmission`: `direct` (the item joins the agenda) or `proposal` (the default: the item waits for the chair).
- An active member of the meeting's body adds an item to a meeting in lifecycle `draft` or `scheduled`. The submitter is recorded.
- Adding closes when the meeting opens. The refusal is server-side, for the app and for OpenRegister's object API alike.
- A member withdraws their own item before the meeting opens; the rest is renumbered.
- The AgendaItem gets a `status` property with English values `proposed`, `accepted` and `rejected`. REQ-BLD-006 drops its Dutch values to match.
- Members no longer see the chair's "Open meeting" button.

## Impact

- Capability `agenda-builder`: new REQ-BLD-008, REQ-BLD-006 modified.
- Capability `generic-body-configuration`: new requirement for `agendaSubmission`.
- Register: `status` on AgendaItem and `agendaSubmission` on BodyGovernanceConfiguration, in `register.d` fragments; AgendaItem `create` authorization tightened.
- New routes `POST /api/agendas/{meetingId}/items` and `DELETE /api/agendas/{meetingId}/items/{itemId}`.
- Frontend: the meeting page's agenda tab and `AgendaBuilder.submitProposal` call the new route.
- Board DcMeeting gains the member's "Add agenda item" action and the "agenda closed" state.
- Shared with ConductionNL/decidiq#3647 (`live-agenda-chair-rights`): the same routes serve the chair during the meeting, and whichever story lands first adds the `status` property.
- Nothing is specific to one body: any body sets `agendaSubmission`.

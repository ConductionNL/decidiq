# Design

## Decisions

- **One guarded route, not the object API.** A member adds an item through `POST /api/agendas/{meetingId}/items`. The controller checks, before anything is stored: the caller is signed in, holds an active membership of the meeting's body on the day of the request (the same active-window rule as REQ-PMB-011), and the meeting's lifecycle is `draft` or `scheduled`. Only then does it write. The status comes from the body's `agendaSubmission`, never from the request, and the submitter is the caller, never a request field.
- **The object API cannot bypass the guard.** AgendaItem `create` in OpenRegister's authorization block is no longer open to every authenticated user. It is limited to the administrator and secretariat groups; the route writes with the app's own authority after its guard has passed. Without this, a member could post to `/apps/openregister/api/objects/...` after the meeting opened and the cut-off would only exist in the UI.
- **The cut-off is the lifecycle, not a clock.** Adding closes when the meeting leaves `scheduled` (the chair opened it), not at the start time. A meeting the chair opens late keeps its agenda open until then; one opened early closes early. Refusal text: "The meeting has started; ask the chair to add the item".
- **`agendaSubmission` lives on the body's configuration.** It is a property of BodyGovernanceConfiguration (generic-body-configuration), with values `direct` and `proposal`, default `proposal`. A body without a configuration, or without the property, behaves as `proposal`, which is today's intended behaviour.
- **English status values.** `status` on AgendaItem is an enum `proposed`, `accepted`, `rejected`. An item with no status is an ordinary agenda item. The Dutch values `voorstel` and `afgewezen` in REQ-BLD-006 and in the frontend are replaced; no data migration is needed, because OpenRegister never stored the old values.
- **Withdrawing.** `DELETE /api/agendas/{meetingId}/items/{itemId}` lets the submitter remove their own item while the meeting is `draft` or `scheduled`, and renumbers the remaining items with the existing `AgendaService` renumbering. The chair's removal during the meeting is part of `live-agenda-chair-rights`.
- **Chair controls are hidden, and refused.** The "Open meeting" button shows only to the meeting's chair and secretary. The server already answers 403 to anyone else; hiding it is presentation only.

## Risks

- `live-agenda-chair-rights` (#3647) uses the same routes for the chair while the meeting is `opened`. The guard must branch on role and lifecycle in one place (`AgendaAuthorizationGuard`), not in two controllers.

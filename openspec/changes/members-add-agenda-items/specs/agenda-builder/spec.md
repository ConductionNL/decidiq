## ADDED Requirements

### Requirement: REQ-BLD-008 Members add agenda items until the meeting opens

An active member of a meeting's governance body SHALL be able to add an AgendaItem to that meeting while its lifecycle is `draft` or `scheduled`. The system SHALL record the member as the item's submitter. When the body's `agendaSubmission` is `direct`, the item SHALL join the agenda after the last item. When it is `proposal`, or not set, the item SHALL be stored with status `proposed` and wait for the chair (REQ-BLD-006).

Once the meeting has left `scheduled`, the system SHALL refuse a member's add with 403 and the message "The meeting has started; ask the chair to add the item", and SHALL store nothing. The system SHALL refuse an add from a user without an active membership of the meeting's body with 403 and SHALL store nothing. Both refusals SHALL be made server-side before anything is written, for a request through the app's route and through OpenRegister's object API alike.

A member SHALL be able to withdraw their own item while the meeting is `draft` or `scheduled`; the remaining items SHALL be renumbered. A member who is not chair or secretary of the meeting SHALL NOT be shown the chair's "Open meeting" control.

A member SHALL add an item from the meeting page's agenda with the member dialog of board DcMeeting (title, an optional explanation and a duration in minutes), which SHALL use the guarded route and never the generic object form. Once the meeting has opened, the agenda SHALL show the member that it is closed and SHALL NOT let them add. A proposal SHALL be shown as "Proposed, waiting for the chair" after the agenda items, numbered by its place in that list as board DcMeeting draws it, and never with the stored order number that keeps it off the agenda; a rejected item SHALL NOT be shown on the agenda, numbered or offered for activation in the live meeting. A member SHALL be offered Withdraw on their own item before the meeting opens and SHALL NOT be offered Edit or Delete, which stay with the chair, the secretary and an administrator.

#### Scenario: REQ-BLD-008-S1 A member adds an item directly

- GIVEN the body's setting `agendaSubmission` is `direct` and the Monday 11:00 meeting is scheduled
- WHEN an active member opens the meeting and adds "Office lease renewal"
- THEN the item is on the agenda after the last item, with that member as its submitter

#### Scenario: REQ-BLD-008-S2 A body that reviews proposals keeps the review

- GIVEN a body whose `agendaSubmission` is `proposal` (the default)
- WHEN a member adds an item
- THEN it is stored with status `proposed` and appears in the chair's "Proposed items" inbox (REQ-BLD-006)

#### Scenario: REQ-BLD-008-S3 Adding closes when the meeting opens

- GIVEN the chair opened the meeting at 11:02
- WHEN a member tries to add an item, in the app or through the object API
- THEN the server answers 403 with "The meeting has started; ask the chair to add the item" and nothing is stored

#### Scenario: REQ-BLD-008-S4 Someone outside the body

- GIVEN a Nextcloud user with no active membership of the meeting's body
- WHEN they post an item to the meeting
- THEN the server answers 403 and stores nothing

#### Scenario: REQ-BLD-008-S5 A member withdraws their own item before the meeting

- GIVEN a member's item is on the scheduled meeting
- WHEN they withdraw it
- THEN it is removed and the remaining items are renumbered

#### Scenario: REQ-BLD-008-S7 A member sees where their item stands on the meeting page

- GIVEN a member who is not chair, secretary or administrator, and a scheduled meeting of a body whose `agendaSubmission` is `proposal`
- WHEN they add "Home working allowance 2027" with a duration of 15 minutes from the meeting's agenda
- THEN the item is listed after the agenda items as "Proposed, waiting for the chair" with the next number in the list (never 999), with Withdraw and without Edit or Delete
- AND once the chair opened the meeting, the agenda shows the member that it is closed and "Add agenda item" cannot be used

#### Scenario: REQ-BLD-008-S6 A member does not get the chair's controls

- GIVEN a member who is not chair or secretary
- WHEN they view the scheduled meeting
- THEN the "Open meeting" button is not shown (the server already answers 403 to it)

## MODIFIED Requirements

### Requirement: REQ-BLD-006 Participants can propose agenda items for chair review

A member of the meeting's body SHALL be able to submit an AgendaItem proposal for a meeting in lifecycle `draft` or `scheduled`. A proposal SHALL be stored with `status: proposed` and SHALL be listed in the chair's "Proposed items" inbox, off the agenda. The AgendaItem schema SHALL declare `status` with the values `proposed`, `accepted` and `rejected`, so OpenRegister keeps the value. The chair or secretary of the meeting SHALL be able to accept or reject the proposal. An accepted item SHALL get `status: accepted` and enter the agenda with the next available `orderNumber`. A rejected item SHALL get `status: rejected` and stay off the agenda. The proposer SHALL be notified of either outcome.

#### Scenario: Participant submits a proposal

- **GIVEN** a Meeting with lifecycle `scheduled` of a body whose `agendaSubmission` is `proposal`
- **WHEN** a member clicks "Add agenda item" and fills in the form
- **THEN** an AgendaItem is created with `status: "proposed"` and is visible in the chair's proposal inbox

#### Scenario: Chair approves a proposal

- **WHEN** the chair clicks "Accept" on a proposed AgendaItem
- **THEN** the `status` field is set to `accepted` and the item is assigned the next `orderNumber` in the meeting agenda
- **AND** the proposing member receives a Nextcloud notification

#### Scenario: Chair rejects a proposal

- **WHEN** the chair clicks "Reject" and optionally enters a reason
- **THEN** the AgendaItem `status` is set to `rejected` and the proposing member receives a notification with the reason

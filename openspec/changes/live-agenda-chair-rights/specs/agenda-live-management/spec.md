## MODIFIED Requirements

### Requirement: REQ-LIV-001 Chair can amend the agenda during an open meeting
When a Meeting has lifecycle `opened`, the chair or secretary of the meeting's body SHALL be able to add new AgendaItems, remove items (with confirmation), and reorder items, whether or not they are a Nextcloud admin. Who may amend the agenda SHALL come from the body's chair and secretary roles for that meeting, checked server-side before the change is stored, never only in the UI. All amendments SHALL be saved immediately. Any other user SHALL be refused with 403 by the server and SHALL see the agenda read-only, with the controls hidden. Non-chair participants SHALL see the updated agenda in real time on page refresh or store poll.

#### Scenario: Chair adds an item during the meeting
- **GIVEN** a Meeting with lifecycle `opened` and a chair who is not a Nextcloud admin
- **WHEN** the chair clicks "Add item" in the live agenda view
- **THEN** a `CnFormDialog` opens for a new AgendaItem linked to the meeting
- **AND** on save, the item appears in the agenda with the next available `orderNumber`

#### Scenario: Chair removes an item with confirmation
- **GIVEN** an agenda item created by another user
- **WHEN** the chair clicks remove on it during the open meeting and confirms in the `CnDeleteDialog`
- **THEN** the item is deleted and the remaining items are renumbered, without a 403

#### Scenario: The row and the remove dialog name who submitted the item
@e2e exclude a label read from the body's participants; proven by tests/vitest/agendaBuilderChairAmend.spec.js (the dialog and the row name the participant who submitted the item: a participant owner is named, an owner who is not a participant, no owner and no item show no name, and the remove note drops its first sentence without a name) (vitest)
- **GIVEN** an agenda item whose owner is a participant of the meeting's body, and another whose owner is not
- **WHEN** the chair views the live agenda, or opens the remove dialog for one of them
- **THEN** the row of the first item names its submitter ("by Marleen") and its remove dialog says "The item was submitted by Marleen." before it says the other items are renumbered
- **AND** the row of the second item names no one, and its remove dialog only says the other items are renumbered

#### Scenario: Non-chair cannot amend the agenda during the meeting
- **GIVEN** a Meeting with lifecycle `opened` and a user who is an ordinary member
- **WHEN** the user views the live agenda, or posts an add, edit, remove or reorder to the server
- **THEN** the add, remove and reorder controls are hidden and the agenda is shown read-only
- **AND** the server answers 403 and stores nothing

## ADDED Requirements

### Requirement: REQ-LIV-005 The chair's agenda rights come from the body role, not from ownership or admin

The system SHALL let the chair or secretary of a meeting's body edit, reorder, accept and reject any AgendaItem of that meeting, whoever created it, without being a Nextcloud admin. The check SHALL be made server-side by the agenda authorization guard before the change is stored. AgendaItem update and delete through OpenRegister's object API SHALL NOT be open to an item's owner or to other authenticated users, so the guard cannot be bypassed. An accepted proposal SHALL join the agenda; a rejected one SHALL get status `rejected` and its proposer SHALL be notified.

#### Scenario: Chair reorders the live agenda
- GIVEN a non-admin chair and items created by several users
- WHEN the chair drags an item to another place
- THEN `PUT /api/agendas/{id}/reorder` answers 200 (not 500) and the new order is stored

#### Scenario: Chair edits an item created by someone else
- GIVEN an agenda item created by another user on a meeting of the body
- WHEN a non-admin chair or secretary changes its title
- THEN the change is saved (no 403)

#### Scenario: A non-admin chair approves or rejects a proposal
- GIVEN a proposal waits in the chair's inbox
- WHEN the chair approves it
- THEN it joins the agenda
- AND when the chair rejects another one, its status is `rejected` and the proposer is notified

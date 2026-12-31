---
status: done
---

# discussion-via-talk-leaf Specification

## Purpose
Provides discussion on governance artifacts (meetings, motions, amendments, decisions) through a Nextcloud Talk conversation bound to the artifact's OpenRegister object, rather than an app-local comment store. The Talk leaf is surfaced as a discussion tab via the integration registry and degrades gracefully when the Talk app is absent. Legacy in-app comments are migrated into the bound conversation by a one-shot, idempotent migration that preserves author and timestamp and archives the original comments instead of deleting them.

## Requirements

### Requirement: REQ-DISC-TALK-001 Discussion is a Talk conversation bound to the artifact
The system SHALL provide discussion on a governance artifact (meeting, motion, amendment, decision) via a Nextcloud Talk conversation bound to the artifact's OpenRegister object through the ADR-019 integration registry. The system SHALL NOT store discussion messages in an app-local `Comment` schema.

#### Scenario: Talk leaf surfaced on the meeting detail page

@e2e exclude the meeting page declares the talk widget and the registry draws it and posts the message into Talk, which no test stands up; proven in part by tests/vitest/talkAndEmailLeaves.spec.js (places a talk widget on the meeting page) (vitest) and that the app keeps no Comment schema (vitest)

- **GIVEN** an authenticated participant viewing a meeting detail page
- **AND** the Nextcloud Talk app is installed and the talk leaf is registered in the integration registry
- **WHEN** the participant opens the discussion tab
- **THEN** the registry-driven talk leaf is rendered as a tab/widget bound to the meeting's OpenRegister object
- **THEN** posting a message creates it in the bound Talk conversation, not in an app-local Comment object

#### Scenario: Talk leaf surfaced on the motion detail page

@e2e exclude the motion discussion is the Discussion (Talk) tab of the object sidebar, not a widget on a motion page, and nothing renders it in a test; proven in part by tests/vitest/talkAndEmailLeaves.spec.js (the app keeps no Comment schema) (vitest)

- **GIVEN** an authenticated participant viewing a motion detail page
- **WHEN** they open the discussion tab
- **THEN** the talk leaf bound to the motion's OpenRegister object is rendered through `MeetingIntegrations.vue`

#### Scenario: Talk app not installed degrades gracefully

@e2e exclude the registry hides the tab when Talk is absent and that code is in OpenRegister; no test runs a stack without Talk

- **GIVEN** the Nextcloud Talk app is not installed
- **WHEN** a participant opens a meeting or motion detail page
- **THEN** the discussion tab is hidden or shows an "discussion unavailable" state
- **THEN** no error is raised and the rest of the detail page renders normally

### Requirement: REQ-DISC-TALK-002 Legacy comments migrate into Talk, archived not deleted
The system SHALL provide a one-shot, idempotent migration that, for each governance artifact with existing in-app `Comment` objects, ensures a bound Talk conversation exists and replays each comment into it as a Talk message preserving the original author and timestamp. After replay, each legacy `Comment` object SHALL be set to an archived state via OpenRegister's archival workflow and SHALL NOT be hard-deleted.

#### Scenario: Comments replayed into the bound conversation

@e2e exclude the replay into Talk needs Talk's room and chat managers, which the migration test does not stand up; proven in part by tests/Unit/Migration/MigrateCommentsToTalkLeafTest.php (testRunArchivesCommentWhenTalkAbsent: the comment is stamped migrated and archived and stays queryable) (phpunit); the three replayed messages with author and time are not asserted

- **GIVEN** a motion with three existing in-app `Comment` objects
- **WHEN** the migration runs
- **THEN** the motion's bound Talk conversation contains three messages preserving each comment's author and original timestamp
- **THEN** each of the three `Comment` objects is set to an archived state and remains queryable for audit

#### Scenario: Migration is idempotent
@e2e exclude a repair step with no screen; proven by tests/Unit/Migration/MigrateCommentsToTalkLeafTest.php (testRunSkipsAlreadyMigratedComment: a comment already carried across is skipped, nothing is saved or deleted on the next run) (phpunit)
- **GIVEN** the migration has already run for a given artifact
- **WHEN** the migration runs again
- **THEN** no duplicate Talk messages are created and already-archived `Comment` objects are skipped

### Requirement: REQ-DISC-TALK-003 Participants chat in the meeting's Talk room

A digital or hybrid meeting SHALL give its participants a chat for the duration of the meeting: the Talk room linked to the meeting, with the body's members invited, opened from the meeting page with Join video call. decidiq SHALL NOT keep a chat of its own; the messages live in Talk. An in-person meeting SHALL show no room.

#### Scenario: A member chats during a hybrid meeting

- GIVEN a hybrid committee meeting with a linked Talk room
- WHEN member Sem opens the meeting page and presses Join video call
- THEN the Talk room opens with its chat
- AND the other members invited to the room read his message

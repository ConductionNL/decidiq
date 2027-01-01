---
status: in-progress
openspec-changes:
  - urgent-decision-procedure
---

# decidesk-notifications Specification

## Purpose

## Requirements

### Requirement: Governance schemas MUST declare notifications in the verified engine dialect

`Meeting`, `ActionItem`, `Motion`, `Decision`, `PublicConsultation`, and `BudgetProposal` MUST declare `x-openregister-notifications` using only verified keys: `trigger.type`, `channels[]`, `recipients[]`, and inline `subject{nl,en}`.

#### Scenario: Meeting scheduled and reminder rules

- **GIVEN** the `Meeting` schema
- **WHEN** notifications are declared
- **THEN** a `created`-trigger rule notifies on a newly scheduled meeting
- **AND** a `scheduled`-trigger rule (intervalSec >= 60, filter on lifecycle) sends a reminder
- @e2e exclude configuration-only scenario: it declares `x-openregister-notifications` rules on schemas in `lib/Settings/decidesk_register.json` and has no page of its own. RegisterJsonTest::testNotificationTriggersUseCanonicalVocabulary pins every trigger in that file to OpenRegister's vocabulary, and gate-18 (notification-dialect) rejects the legacy dialect. Whether a rule actually fires is up to OpenRegister's notification engine, which no test in this repo drives.

### Requirement: Recipients for non-uid person fields MUST use object-acl/groups, not field

Because `ActionItem.assignee`, `Motion.proposer`, and `Participant` hold participant names / email strings rather than Nextcloud user IDs, rules for these MUST NOT use `kind:field` on those properties; they MUST route to `kind:object-acl` and `kind:groups`.

#### Scenario: Action item assigned routes to object-acl and a group

- **GIVEN** `ActionItem.assignee` is a participant name, not a uid
- **WHEN** the actionAssigned rule is declared
- **THEN** its `recipients` use `kind:object-acl` (permission manage) and `kind:groups`
- **AND** no `kind:field` recipient references `assignee`
- @e2e exclude configuration-only scenario: it declares `x-openregister-notifications` rules on schemas in `lib/Settings/decidesk_register.json` and has no page of its own. RegisterJsonTest::testNotificationTriggersUseCanonicalVocabulary pins every trigger in that file to OpenRegister's vocabulary, and gate-18 (notification-dialect) rejects the legacy dialect. Whether a rule actually fires is up to OpenRegister's notification engine, which no test in this repo drives.

### Requirement: Status-change rules MUST be approximated and deferrals documented

With no named lifecycle transition actions on the schemas, status-change rules MUST be expressed via `created` (object first appears in target state) or `scheduled` (filtered on lifecycle/status), and the precise lifecycle-entered form MUST be documented as deferred to `notification-updated-field-change-condition`.

#### Scenario: A submitted motion is announced by decisionProposed

- **GIVEN** a motion is a `Decision` object (`decisionType` motion) whose lifecycle starts at `draft` and moves to `proposed` when it is submitted
- **WHEN** the motion's lifecycle becomes `proposed`
- **THEN** the `decisionProposed` rule on `Decision` (`trigger.type: "updated"`, lifecycle equals `proposed`) sends the notice to the object's readers and the `decidesk-members` group
- **AND** no separate `motionSubmitted` rule exists, because a `created` rule would also fire for drafts and for decisions that are not motions
- @e2e exclude configuration-only scenario: the rule is declared in `lib/Settings/decidesk_register.json` and has no page of its own; covered by tests/Unit/Settings/PushNotificationRulesRegisterTest.php testDecisionProposedAnnouncesASubmittedMotion

### Requirement: REQ-ACN-001 Every notice decidiq sends can be shown

The app SHALL register a Nextcloud notifier that prepares every notification sent with app `decidiq`: the agenda subjects `agenda_published`, `agenda_revised`, `agenda_revision_started` and `agenda_changed`, the motion subjects, `proxy_granted` and the generic `decidiq_message`. Each SHALL have a translated sentence and a link to the object it is about. The notifier SHALL refuse any other app and any unknown subject with `UnknownNotificationException`.

#### Scenario: A member sees that the agenda changed
@e2e exclude a notice chain across listener, service and notifier, not a page state; proven by tests/Unit/Listener/AgendaItemChangeListenerTest.php (testCreateAndDeleteReportTheMeeting: adding an item reports its meeting), tests/Unit/Service/AgendaServiceTest.php (testAgendaChangeOnAPublishedMeetingNotifiesAndRecordsAVersion: a published meeting's member gets agenda_changed) and tests/Unit/Notification/NotifierTest.php (testAgendaChangedNamesTheMeetingAndLinksToIt: the bell reads "The agenda of Raadsvergadering 14 oktober changed" and links to the meeting) (phpunit)
- GIVEN the agenda of the council meeting of 14 October was published and council member Pieter takes part
- WHEN the griffier adds the item Motie vreemd aan de orde
- THEN Pieter's notification bell shows "The agenda of Raadsvergadering 14 oktober changed" and clicking it opens that meeting

#### Scenario: Another app's notice is not touched
- GIVEN a notification sent by OpenRegister
- WHEN Nextcloud asks decidiq's notifier to prepare it
- THEN the notifier declines and OpenRegister's own notifier handles it
@e2e exclude no screen: the declining happens between Nextcloud and the notifier; covered by tests/Unit/Notification/NotifierTest.php testAnotherAppIsDeclined

### Requirement: REQ-ACN-002 Preference-aware in-app notices are sent as decidiq

`NotificationPreferenceService::dispatch()` SHALL deliver its in-app channel as a decidiq notification through `OCP\Notification\IManager`, so that every caller of `dispatch()` reaches the bell without depending on a service outside decidiq.

#### Scenario: A vote opening reaches the bell
@e2e exclude partly covered by tests/Unit/Service/VotingOpenedNotifierTest.php::testAnnouncePublishesActivityAndNotifiesActiveParticipants (phpunit: opening a round sends the `votingOpened` notice with its title and link to each active participant of the meeting, and not to one who left); that the bell shows it for a member who chose delivery in the app is the preference service's work and is not driven by a test here
- GIVEN council member Aisha chose delivery in the app
- WHEN a voting round opens on a motion she can vote on
- THEN her bell shows the vote-opened notice

### Requirement: REQ-ACN-003 Agenda notices follow the member's delivery choice

Agenda publication, revision and change notices SHALL be sent through the member's notification preferences under the event type `agendaChanged`: in the bell, by email, or both, and not at all when the member switched agenda changes off. The recipient SHALL be the participant's linked Nextcloud user (`nextcloudUserId`), falling back to `owner`.

#### Scenario: A member who reads email gets the change by email
- GIVEN council member Jan chose delivery by email
- WHEN the griffier moves an item on the published agenda
- THEN Jan receives an email that the agenda changed, with a link to the meeting
@e2e exclude a browser cannot read the member's mailbox; covered by tests/Unit/Service/NotificationPreferenceServiceTest.php testAnEmailReaderGetsTheAgendaChangeWithALink

#### Scenario: A member who switched agenda changes off
- GIVEN council member Els switched agenda changes off in her settings
- WHEN the agenda changes
- THEN Els receives no notice
@e2e exclude proving an absence in another user's bell is the unit test's job; covered by tests/Unit/Service/NotificationPreferenceServiceTest.php testAMemberWhoSwitchedAgendaChangesOffGetsNothing

### Requirement: REQ-ACN-004 A burst of agenda edits sends one notice

The app SHALL send a member at most one agenda change notice per meeting within five minutes, while still recording an agenda version for every change.

#### Scenario: Three quick edits
- GIVEN a published agenda
- WHEN the griffier edits three items within two minutes
- THEN three agenda versions are recorded and each member receives one notice
@e2e exclude the five minute window cannot be waited out in a browser run; covered by tests/Unit/Service/AgendaServiceTest.php testABurstOfEditsSendsOneNotice

### Requirement: REQ-MRD-001 Meeting notices follow the member switches

decidiq SHALL send a notice when a meeting is scheduled and a reminder before it starts, each only to members who left that switch on.

#### Scenario: Pieter is reminded
@e2e exclude a background job's sends, not a page state; proven by tests/Unit/Service/MeetingReminderServiceTest.php (testPieterIsReminded: 24 hours before, Pieter gets one meeting reminder linking the meeting, Anna who switched it off gets none, and a second run sends nothing) (phpunit)


- GIVEN Pieter left Meeting reminder on and a council meeting starts tomorrow at 19:00
- WHEN the reminder job runs 24 hours before
- THEN Pieter gets one reminder linking the meeting, and Anna who switched it off gets none

### Requirement: REQ-MRD-002 A reminder before the submission deadline

decidiq SHALL remind the members of a body once, 48 hours before a meeting's submission deadline.

#### Scenario: The deadline reminder
@e2e exclude a background job's sends, not a page state; proven by tests/Unit/Service/MeetingReminderServiceTest.php (testTheDeadlineReminder: once, inside 48 hours of the deadline, naming the deadline and the meeting) (phpunit)
- GIVEN the submission deadline for motions is Friday 12:00
- WHEN the reminder job runs on Wednesday after 12:00
- THEN members get one reminder naming the deadline and the meeting

### Requirement: A notice sent with nobody signed in runs as the system (REQ-MRD-010)

A notice that writes to a meeting (the agenda change notice, the meeting reminder) SHALL run as the system when no user is signed in, as from cron or `occ`, and SHALL run as the signed-in user otherwise.

#### Scenario: The cron reminder stamps the meeting
- **GIVEN** a scheduled meeting whose reminder is due, and no signed-in user
- **WHEN** the hourly reminder job runs
- **THEN** the member SHALL be reminded and the meeting SHALL be stamped, and no "Anonymous does not have permission" SHALL be logged
- @e2e exclude {background job; covered by MeetingReminderServiceTest}

#### Scenario: An example set writing agenda items from occ
- **GIVEN** a meeting with a published agenda, and `occ` writing agenda items to it with nobody signed in
- **WHEN** each item is written
- **THEN** the agenda change notice SHALL run as the system and record its version
- @e2e exclude {occ path; covered by AgendaItemChangeListenerTest}

#### Scenario: A signed-in user keeps their rights
- **GIVEN** a signed-in user editing an agenda item
- **WHEN** the notice runs
- **THEN** it SHALL NOT be elevated to the system
- @e2e exclude {covered by SystemWhenNobodySignedInTest}

### Requirement: Urgency notification rules in the verified dialect

The `Decision` schema's `x-openregister-notifications` block SHALL gain two rules using only verified keys (`trigger.type`, `channels[]`, `recipients[]`, inline `subject{nl,en}`): (1) `urgentDecisionDeclared` — `trigger.type: "updated"` with condition `isUrgent equals true`, notifying on the urgency declaration; (2) `urgentRatificationDue` — `trigger.type: "scheduled"` (intervalSec ≥ 60) filtered on `awaitingRatification equals true`, reminding while ratification is outstanding. Both rules SHALL route recipients via `kind:object-acl` and `kind:groups` (group `decidesk-members`) — covering members of the deciding and ratifying bodies through object access — and SHALL NOT use `kind:field` on any non-uid property. Subjects SHALL carry `{nl,en}` variants (e.g. nl "Spoedbesluit: {{title}}" / en "Urgent decision: {{title}}", and nl "Bekrachtiging vereist: {{title}}" / en "Ratification due: {{title}}"). A precise per-body-membership recipient form is documented as deferred (same deferral posture as the lifecycle-entered trigger in the base spec).

#### Scenario: Members notified on urgency declaration

- GIVEN the `Decision` schema's notification rules after this change
- WHEN a decision is updated with `isUrgent=true`
- THEN the `urgentDecisionDeclared` rule fires an NC notification to `object-acl` readers and the `decidesk-members` group with the nl/en urgent-decision subject
- @e2e exclude configuration-only scenario: it declares `x-openregister-notifications` rules on schemas in `lib/Settings/decidesk_register.json` and has no page of its own. RegisterJsonTest::testNotificationTriggersUseCanonicalVocabulary pins every trigger in that file to OpenRegister's vocabulary, and gate-18 (notification-dialect) rejects the legacy dialect. Whether a rule actually fires is up to OpenRegister's notification engine, which no test in this repo drives.

#### Scenario: Ratification-due reminder while outstanding

- GIVEN an urgent decision with `awaitingRatification=true`
- WHEN the scheduled `urgentRatificationDue` rule interval elapses
- THEN recipients receive a ratification-due NC notification
- AND once the ratifying stage is decided (`awaitingRatification=false`) the rule no longer matches and no further reminders are sent
- @e2e exclude configuration-only scenario: it declares `x-openregister-notifications` rules on schemas in `lib/Settings/decidesk_register.json` and has no page of its own. RegisterJsonTest::testNotificationTriggersUseCanonicalVocabulary pins every trigger in that file to OpenRegister's vocabulary, and gate-18 (notification-dialect) rejects the legacy dialect. Whether a rule actually fires is up to OpenRegister's notification engine, which no test in this repo drives.

#### Scenario: No field-recipient on non-uid properties

- GIVEN the two new rules
- WHEN their `recipients` are inspected
- THEN no `kind:field` recipient references `urgencyDeclaredBy` or any participant-name property; only `kind:object-acl` and `kind:groups` are used
- @e2e exclude configuration-only scenario: it declares `x-openregister-notifications` rules on schemas in `lib/Settings/decidesk_register.json` and has no page of its own. RegisterJsonTest::testNotificationTriggersUseCanonicalVocabulary pins every trigger in that file to OpenRegister's vocabulary, and gate-18 (notification-dialect) rejects the legacy dialect. Whether a rule actually fires is up to OpenRegister's notification engine, which no test in this repo drives.

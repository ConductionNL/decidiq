---
status: done
---

# email-linking-via-email-leaf Specification

## Purpose
Links emails to a decision dossier or agenda item through the Nextcloud Mail integration leaf bound to the OpenRegister object, surfaced as an email tab and widget instead of an app-local link store. Reverse lookups are served by the registry's object-link index, and the email tab degrades gracefully when the Mail app is absent. Vote-by-email casting stays in the in-app statutory voting path, and legacy email-link objects are relinked to the registry by an idempotent migration that archives the originals rather than deleting them.

## Requirements

### Requirement: REQ-EMAIL-LEAF-001 Email-to-dossier linking via the Email leaf
The system SHALL link emails to a decision dossier or agenda item through the ADR-019 email integration leaf bound to the OpenRegister object, surfaced as a registry tab + widget. The system SHALL NOT store email-to-object links in an app-local `EmailLink` schema.

#### Scenario: Email leaf surfaced on the decision-dossier detail page

@e2e exclude the decision page declares the email widget and the registry draws it, so no test opens the tab or links a mail; proven in part by tests/vitest/talkAndEmailLeaves.spec.js (places an email widget on the decision page and the agenda item page; declares no EmailLink schema) (vitest)

- **GIVEN** an authenticated user viewing a decision-dossier detail page
- **AND** the Nextcloud Mail app is installed and the email leaf is registered
- **WHEN** they open the email tab and link an email
- **THEN** the email is bound to the dossier's OR object through the registry email leaf
- **THEN** no app-local `EmailLink` object is created

#### Scenario: Reverse lookup via the registry

@e2e exclude not built: the app has no reverse lookup of its own, the registry's object-link index answers it in OpenRegister; the app keeps no EmailLink schema, proven by tests/vitest/talkAndEmailLeaves.spec.js (vitest)

- **GIVEN** an email already linked to a dossier through the leaf
- **WHEN** the system needs to find which dossier an email is linked to
- **THEN** the answer is served by the registry's object-link index, not an `EmailLink` object

#### Scenario: Mail app not installed degrades gracefully

@e2e exclude the registry hides the tab when Mail is absent and that code is in OpenRegister; no test runs a stack without Mail

- **GIVEN** the Nextcloud Mail app is not installed
- **WHEN** a user opens a decision-dossier detail page
- **THEN** the email tab is hidden and the page renders normally
- **THEN** no error is raised

### Requirement: REQ-EMAIL-LEAF-002 Vote-by-email stays in the statutory voting path
The system SHALL retain the vote-by-email casting logic (`MailReplyHandler`) in the in-app statutory voting path and SHALL surface the related email thread through the email leaf rather than an app-local `EmailLink` object. Vote casting SHALL NOT move to an integration leaf.

#### Scenario: Email reply casts a statutory vote

@e2e exclude proven in part by tests/Unit/Service/MailVoteReplyProcessorTest.php and tests/Unit/BackgroundJob/MailReplyHandlerTest.php (the reply is cast in-app) (phpunit); the thread shown through the email leaf is drawn by the registry and not tested

- **GIVEN** a voting-notification thread for a motion
- **WHEN** an eligible voter replies with a vote in the body
- **THEN** the vote is cast through the in-app statutory voting path (subject to quorum/eligibility)
- **THEN** the email thread is visible via the email leaf bound to the motion/decision object, not via an `EmailLink` object

### Requirement: REQ-EMAIL-LEAF-003 Migrate legacy EmailLink objects, archived not deleted
The system SHALL provide an idempotent migration that, for each existing `EmailLink` object, creates the equivalent registry email-object link binding the email to the dossier/agenda item, then archives the legacy `EmailLink` object via OpenRegister's archival workflow without hard-deleting it.

#### Scenario: EmailLink relinked and archived

@e2e exclude a repair step with no screen; proven by tests/Unit/Migration/MigrateEmailLinksToRegistryTest.php (testRunRelinksAndArchivesLegacyLink: the target's Email relation carries the mail and the legacy link is archived) (phpunit)

- **GIVEN** an `EmailLink` object mapping an email to a decision
- **WHEN** the migration runs
- **THEN** a registry email-object link binds the email to the decision's OR object
- **THEN** the legacy `EmailLink` object is set to an archived state and remains queryable for audit

#### Scenario: Migration is idempotent
@e2e exclude a repair step with no screen; proven by tests/Unit/Migration/MigrateEmailLinksToRegistryTest.php (testRunSkipsAlreadyMigratedObject: a link already carried across is skipped, nothing is saved or deleted on the next run) (phpunit)
- **GIVEN** the migration has already run
- **WHEN** it runs again
- **THEN** no duplicate registry links are created and already-archived `EmailLink` objects are skipped

### Requirement: A linked email can be read on the decision

The email tab of a decision SHALL let a user link a message from their Nextcloud Mail account, and SHALL list every linked message with its sender, subject and date. Opening a listed message SHALL show its content.

#### Scenario: A user links and reads an email

@e2e exclude links and reads go through the Mail app and the registry's email leaf, which need a Nextcloud with Mail and an inbox; the app only declares the widget, proven in part by tests/vitest/talkAndEmailLeaves.spec.js (vitest); no test links a message


- **GIVEN** a user with a Nextcloud Mail account on the decision "Budget 2027"
- **WHEN** they link a message from their inbox on the decision's email tab
- **THEN** the tab lists that message with its sender, subject and date
- **AND** opening it shows the message content

## MODIFIED Requirements

### Requirement: Hub-wide moderation queue retained
In addition to the per-consultation Reactions tab, the system SHALL retain a hub-wide "Moderation
queue" page listing all `pending` `ConsultationReaction`s across every consultation. The page SHALL
be a manifest index page over `consultation-reaction`, with Approve and Reject row actions that use
the same dialogs and participation endpoints as the per-consultation Reactions tab.

#### Scenario: Cross-consultation pending list
- GIVEN pending reactions on several consultations
- WHEN a staff user opens the Moderation queue
- THEN all pending reactions across consultations are listed as rows and can be approved or rejected
  from the row actions.

#### Scenario: Rejecting needs a reason
- GIVEN a pending reaction in the Moderation queue
- WHEN a staff user chooses Reject on its row
- THEN the reject dialog asks for a reason and the reaction is rejected only once a reason is given.

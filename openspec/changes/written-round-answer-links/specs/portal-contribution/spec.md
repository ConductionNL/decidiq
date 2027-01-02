## RENAMED Requirements

- FROM: `### Requirement: No create or public-browse surfaces this wave (REQ-DKPORT-006)`
- TO: `### Requirement: Declared actions only, and one member action for written rounds (REQ-DKPORT-006)`

## MODIFIED Requirements

### Requirement: Declared actions only, and one member action for written rounds (REQ-DKPORT-006)

The contribution MUST declare no portal action beyond the citizen create actions that portal-citizen-create-actions specifies and exactly two member actions, `readWrittenRound` and `answerWrittenRound` (REQ-DKPORT-007). Its manifest-level `notifications` MUST be empty. No public consultation or participatory-budget browse or results collection ships, because those are non-per-subject public lists the per-subject reader cannot express safely (tracking issue Conduction/decidiq#113). Both MUST be offered only to a portal subject whose session is linked to a Nextcloud account, MUST be checked against a written-round answer token server-side, MUST project only the decision title and text, the body, the deadline, how many of the electorate have answered, the member's own answer state and, once closed, the result, and MUST write its answer to the audit trail with the channel `portal`.

#### Scenario: Citizen manifest is read-only with no create actions

- GIVEN the manifest for the `citizen` audience of a resident without a linked Nextcloud account
- WHEN its `actions`, manifest-level `notifications` and each collection are inspected
- THEN the only actions are the citizen create actions of portal-citizen-create-actions, and `answerWrittenRound` is not among them
- AND `notifications` is empty
- AND no collection targets `public-consultation` or `participatory-budget`

#### Scenario: A member with a linked Nextcloud account gets the answer action

- GIVEN a member signed in on the portal through, or linked to, their own Nextcloud account
- WHEN portaliq aggregates the contribution
- THEN `answerWrittenRound` is offered, and no other action beyond the citizen creates

## ADDED Requirements

### Requirement: A member answers a written round through the portal (REQ-DKPORT-007)

The `answerWrittenRound` action SHALL take a written-round answer token and an answer (for, against, abstain or objection). Before anything is stored, decidiq SHALL verify the token server-side (REQ-WRS-008), SHALL check that the round is open, and SHALL resolve the signed-in portal subject to a Nextcloud account and check that it is the `nextcloudUserId` of the person of the token's membership. Only then SHALL it call the same answer service as the decision page, so the vote is related to that membership. A failed check SHALL answer 403 and store nothing. The action SHALL never accept a Nextcloud user id from the client and SHALL never create a portal or Nextcloud identity.

#### Scenario: The member answers from the portal

- GIVEN Janneke de Bruin is in the electorate of an open written round and is signed in on the portal with her own Nextcloud account
- WHEN she follows her portal link and answers for
- THEN a vote `for` related to her membership is stored
- AND the audit trail records "answered through the portal"

#### Scenario: Someone else uses the link

- GIVEN Janneke's portal link was forwarded to Mark van den Berg, who is signed in on the portal with his own Nextcloud account
- WHEN Mark answers through the link
- THEN decidiq answers 403 and stores nothing

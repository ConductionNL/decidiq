# decision-route delta

## MODIFIED Requirements

### Requirement: Polymorphic decision-maker assignment

Each `DecisionStage` SHALL be assigned to exactly one decision-maker that is either a `Person` (individual) or a `GovernanceBody` (group). The assignment SHALL be modelled with two optional references — `assignedPerson` (the Nextcloud user id of the person, the id the approval runtime writes and compares) and `assignedBody` (→ GovernanceBody) — and a `decisionMakerType` discriminator (`person` or `body`). Exactly one of the two relations SHALL be populated, and it SHALL be the one named by `decisionMakerType`. The assignment SHALL support relational queries in both directions — all stages assigned to a given body, and all stages assigned to a given person.

#### Scenario: Stage assigned to a governance body (group decision-maker)

- **GIVEN** a DecisionStage with `stageType=decisive`
- **WHEN** it is assigned to the GovernanceBody "Gemeenteraad Amsterdam" with `decisionMakerType=body`
- **THEN** `assignedBody` resolves to that body, `assignedPerson` is empty, and the stage appears when querying all stages assigned to that body

#### Scenario: Stage assigned to an individual person

- **GIVEN** a DecisionStage with `stageType=ratifying`
- **WHEN** it is assigned to a Person (e.g. a chair who registers the outcome) with `decisionMakerType=person`
- **THEN** `assignedPerson` holds that person's user id, `assignedBody` is empty, and the stage appears when querying all stages assigned to that person

#### Scenario: A route step that names a person by user id instantiates

- **GIVEN** an ApprovalRoute whose step has `actorType: person` and `actor: annemiek.vos`
- **WHEN** the route is instantiated for a subject
- **THEN** the stage is stored with `assignedPerson: annemiek.vos` and OpenRegister does not refuse it as a malformed uuid

#### Scenario: Discriminator and populated relation must agree

@e2e exclude schema-validation contract — covered by register validation / Newman, not a UI flow

- **GIVEN** a DecisionStage with `decisionMakerType=body` but only `assignedPerson` populated
- **WHEN** the stage is validated
- **THEN** the inconsistency is rejected because the populated relation does not match the discriminator and exactly one assignee is required

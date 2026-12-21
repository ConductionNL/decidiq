# one-consultation-schema Specification

## Purpose
One schema for asking a set of parties their view, and one for their answer, whatever the organisation calls either.

## Requirements

### Requirement: One pair of schemas models being asked and answering

`Consultation` SHALL model an organisation asking a set of parties for their view on something by a deadline. `ConsultationResponse` SHALL model one party's answer and what the asking body did with it.

The app SHALL NOT declare a second pair for the same concept under another organisation's vocabulary.

Both SHALL use qualified slugs, because schema slugs are global on a shared OpenRegister and the bare ones are taken.

#### Scenario: A works council records a constituency poll

@e2e exclude a property of the merged register, not of a page; proven by tests/Unit/Settings/OneConsultationSchemaRegisterTest.php (testAConstituencyPollIsAGenericConsultation) (phpunit)

- **WHEN** a works council asks its constituency a question
- **THEN** it is a consultation, and no council-specific schema is involved

#### Scenario: A board records a formal advice request

@e2e exclude a property of the merged register, not of a page; proven by tests/Unit/Settings/OneConsultationSchemaRegisterTest.php (testAFormalAdviceIsABindingConsultationAndItsResponse) (phpunit)

- **WHEN** a board asks an advisory committee for a formal advice
- **THEN** it is a consultation with `binding` set, and the advice is a response

### Requirement: Binding is a field, not a schema boundary

`Consultation.binding` SHALL record whether the answers bind the asking body or only inform it.

The retired schemas drew that line in prose, which nothing can filter on.

#### Scenario: An operator finds every binding consultation

@e2e exclude a property of the merged register, not of a page; proven by tests/Unit/Settings/OneConsultationSchemaRegisterTest.php (testBindingIsAFilterableBoolean) (phpunit)

- **WHEN** an operator filters consultations by binding
- **THEN** formal instruments are listed and informal polls are not

### Requirement: The subject vocabulary is configuration

`Consultation.subjectType` SHALL be a free string.

The retired round schema fixed seven values from one arrangement, which is a vocabulary the app should not ship.

#### Scenario: An organisation uses its own word

@e2e exclude a property of the merged register, not of a page; proven by tests/Unit/Settings/OneConsultationSchemaRegisterTest.php (testTheSubjectTypeIsAFreeString) (phpunit)

- **WHEN** an organisation consults on something its own vocabulary names
- **THEN** it records that word, without the app declaring it first

### Requirement: Existing consultations are carried across

A repair step SHALL copy every `advice-request`, `zienswijzeronde` and `member-consultation` row onto the consultation schema, and every `advies`, `zienswijze` and `member-consultation-response` row onto the response schema.

It SHALL copy the asks BEFORE the answers, because an answer references its ask.

It SHALL be idempotent, keyed on the SOURCE object's identifier in the declared `migratedFromObject` property, and SHALL NOT edit or delete any source row.

An answer whose ask could not be copied SHALL be skipped rather than bound to nothing.

`no-advice` and `no-view` SHALL both become `none`, because both mean the party declined to give a view.

#### Scenario: Rows survive the fold

@e2e exclude a repair step with no screen; proven by tests/Unit/Migration/MigrateConsultationsToOneSchemaTest.php (testAnAdviceRequestBecomesABindingConsultation and testAMemberPollKeepsItsAudienceAndIsNotBinding: subject, asking body, audience and lifecycle carried onto the consultation) (phpunit)

- **WHEN** the repair step runs on an instance holding advice requests and views
- **THEN** each is a consultation or a response carrying its subject, party, position and status

#### Scenario: Answers point at their ask

@e2e exclude a repair step, not a page; proven by tests/Unit/Migration/MigrateConsultationsToOneSchemaTest.php (testFourViewsAllPointAtTheCopiedRound) (phpunit)

- **WHEN** a round with four views is migrated
- **THEN** all four responses reference the copied consultation

#### Scenario: Running twice changes nothing

@e2e exclude a repair step with no screen; proven by tests/Unit/Migration/MigrateConsultationsToOneSchemaTest.php (testASecondRunCopiesNothing: an already-migrated row is not copied again) (phpunit)

- **WHEN** the repair step runs a second time
- **THEN** no additional consultation or response is created

#### Scenario: Two spellings of no view become one

@e2e exclude a repair step with no screen; proven by tests/Unit/Migration/MigrateConsultationsToOneSchemaTest.php (testBothWaysOfDecliningBecomeOneValue: no-advice and no-view both land as none) (phpunit)

- **WHEN** an advice recorded `no-advice` and a view recorded `no-view`
- **THEN** both are `none` after the fold

### Requirement: Nothing references a retired schema

`ConsultationRequest.constituencyConsultation` SHALL reference the generic consultation.

#### Scenario: The works-council request still resolves

@e2e exclude a property of the merged register, not of a page; proven by tests/Unit/Settings/OneConsultationSchemaRegisterTest.php (testTheWorksCouncilRequestReferencesTheLiveSchema) (phpunit)

- **WHEN** a works-council request naming a constituency consultation is read
- **THEN** its reference resolves to a live schema

### Requirement: The superseded schemas are kept, not deleted

`Adviesaanvraag`, `Advies`, `Zienswijzeronde`, `Zienswijze`, `MemberConsultation` and `MemberConsultationResponse` SHALL remain declared with `active: false` and `hardDelete: false`.

#### Scenario: The old schemas still hold their rows

@e2e exclude a property of the merged register, not of a page; proven by tests/Unit/Settings/OneConsultationSchemaRegisterTest.php (testTheRetiredSchemasAreKeptInactiveAndNeverHardDeleted) (phpunit)

- **WHEN** the change is applied to an instance holding these records
- **THEN** every source row is still readable under its original schema

### Requirement: A joint arrangement collects the views of its participating councils

A joint arrangement (gemeenschappelijke regeling) SHALL be able to ask its participating councils for their view (zienswijze) on a proposal with one `Consultation`: the arrangement's body as `askingBody`, the participating councils as the audience, and a deadline. Each council's view SHALL be one `ConsultationResponse` with that council as `respondentBody`, so the arrangement sees per council whether it answered and what it said.

#### Scenario: A joint arrangement asks three councils for their view on its budget

- GIVEN the joint arrangement Veiligheidsregio Zuid with three participating councils
- WHEN its secretary opens a consultation on the draft budget with a deadline of 15 June
- THEN each of the three councils is listed as asked
- AND when the council of Zuiddrecht submits its view, the consultation shows it against Zuiddrecht and the other two as not yet answered

### Requirement: A decision shows the advice asked of an advisory body and the answer

Staff SHALL be able to record a consultation of an advisory body on a decision, with the body asked, whether its answer binds and a deadline, and to record the body's answer with its position and text. The decision's page SHALL list both the consultations held on it and the answers recorded, so the deciding body sees the advice before it decides.

#### Scenario: The secretary records an advisory body's opinion

- **GIVEN** the decision "Parking policy 2027" before the council
- **WHEN** the secretary records a consultation of the traffic advisory committee on it with a deadline, and later records the committee's answer as in favour with its text
- **THEN** the decision's page lists the consultation with its deadline and status
- **AND** it lists the committee's answer with its position and text

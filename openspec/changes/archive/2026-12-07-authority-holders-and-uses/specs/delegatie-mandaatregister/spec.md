# delegatie-mandaatregister (delta)

## ADDED Requirements

### Requirement: REQ-DMR-011 Another app can list the authorities an account holds

The register MUST list, for an account and a moment, every in-force delegation that names the account in `delegateUser` or through membership of `delegateGroup`, with its id, its `acts`, its `financialCeiling` and its `validTo`. A delegation is in force under the same rules REQ-DMR-009 applies (status `effective`, the moment inside its window, every ondermandaat parent permitting and in force). A delegation with an empty `acts` list is not listed, because it covers no act. An unreadable register answers that it could not be read, never an empty list.

#### Scenario: The account's in-force delegations are listed

- GIVEN an effective delegation naming alice for [sign-fixture-letter] with ceiling 25000, a withdrawn one naming alice, and an effective one naming bob
- WHEN the authorities alice holds are listed
- THEN only the first is listed, with its acts and ceiling

#### Scenario: A group delegation is listed for its members

- GIVEN an effective delegation for the group fixture-signers
- WHEN the authorities of a member and of a non-member are listed
- THEN the member's list holds it and the non-member's does not

#### Scenario: An unreadable register is not an empty list

- GIVEN OpenRegister throws on the read
- WHEN the authorities of any account are listed
- THEN the answer says the register could not be read

### Requirement: REQ-DMR-012 Another app can ask who holds an authority for an act

The register MUST answer, for an act key, an optional amount in euro and a moment, which accounts and which groups hold an in-force delegation that covers the act within its ceiling, and the ids of those delegations, under the rules of REQ-DMR-009. An asking app uses the answer to route an act its requester may not perform to someone who may. A delegation over its ceiling for the amount does not count. An unreadable register answers that it could not be read.

#### Scenario: The holders of an act are named

- GIVEN effective delegations for sign-fixture-letter naming alice (ceiling 1000) and the group fixture-signers (no ceiling), and one naming carol for another act
- WHEN the holders of sign-fixture-letter for 5000 are asked
- THEN the answer names the group fixture-signers and not alice or carol

#### Scenario: A lapsed ondermandaat holds nothing

- GIVEN a delegation for the act whose parent is withdrawn
- WHEN the holders of the act are asked
- THEN the account it names is not among them

### Requirement: REQ-DMR-013 Each use of an authority is recorded, append-only

The register MUST record a use of an authority, by an account for an act on a subject (with an optional amount and the asking app), only when the check of REQ-DMR-009 authorises that account for that act and amount at that moment; the record names the covering delegation and the moment. A use the check does not authorise is not recorded, and the answer carries the check's reason. Recorded uses are never changed or deleted: the `authority-use` schema opens no write on the object API, and only the register writes it. The secretariat and administrators read the log; the register lists the uses per subject and per delegation.

#### Scenario: An authorised use is recorded

- GIVEN alice holds an effective delegation for sign-fixture-letter
- WHEN alice's use of sign-fixture-letter on subject S is recorded
- THEN one `authority-use` row names alice, the act, S and the delegation, and the uses of S list it

#### Scenario: An unauthorised use is not recorded

- GIVEN bob holds no delegation for sign-fixture-letter
- WHEN bob's use is recorded
- THEN nothing is written and the answer is `no-allocation`

#### Scenario: The log is not writable through the object API

- GIVEN the `authority-use` schema
- WHEN its authorization is read
- THEN it grants read to the secretariat and administrators and no create, update or delete

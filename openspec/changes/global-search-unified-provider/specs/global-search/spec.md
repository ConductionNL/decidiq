## MODIFIED Requirements

### Requirement: REQ-SRC-001 Decidiq answers Nextcloud's unified search
The provider SHALL search the decision, meeting and minutes schemas of the Decidiq register for the typed term, each schema once and in that order, and return at most 5 results per schema. It SHALL refuse only an empty term: a term of one or two characters is searched like any other.

#### Scenario: A short term is searched
- **WHEN** a user searches for a term of one or two characters
- **THEN** the provider searches every schema for it, as for a longer term

## REMOVED Requirements

### Requirement: REQ-SRC-004 Search is keyboard accessible
**Reason**: Decidiq draws no search box. The keyboard behaviour is Nextcloud core's unified search; REQ-SRC-005 says so.

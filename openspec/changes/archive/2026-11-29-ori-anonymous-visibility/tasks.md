# Tasks: ori-anonymous-visibility

### Task 1: The meeting and agenda-item visibility rule
- **spec_ref**: `openspec/changes/ori-anonymous-visibility/specs/ori-api/spec.md#requirement-req-ori-008-the-public-ori-api-serves-public-meetings-their-public-agenda-items-and-every-governance-body`
- **files**: `lib/Service/OriMeetingVisibility.php`, `tests/Unit/Service/OriMeetingVisibilityTest.php`
- [x] Implement
- [x] Test

### Task 2: The ORI controller serves events, agenda items and organizations by the rule
- **spec_ref**: `openspec/changes/ori-anonymous-visibility/specs/ori-api/spec.md#requirement-req-ori-008-the-public-ori-api-serves-public-meetings-their-public-agenda-items-and-every-governance-body`
- **files**: `lib/Controller/OriController.php`, `tests/Unit/Controller/OriControllerTest.php`
- **acceptance_criteria**: list and item endpoint use the same predicate; a withheld object answers 404
- [x] Implement
- [x] Test

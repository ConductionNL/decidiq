## ADDED Requirements

### Requirement: The admin page splits into tabs
The decidiq admin page MUST be one `CnAdminSettingsShell` in the board look with the version card first and an underline tab strip General, Meetings and voting, People and rights, Publication, Documents and Accessibility (board DcBeheerSysteem, hydra admin-settings-tabs). It MUST mount only the open tab's sections, MUST keep the open tab in the URL fragment, MUST draw every part of the page in a settings section, and MUST keep every part the page had on one of the tabs: General holds the organisation, the process templates, the organisation defaults, the menu structure and the decision types; Meetings and voting holds email voting, the voting groups, motion forwarding and office papers; People and rights holds member provisioning and the rights per record type; Publication holds the public publication, the ORI endpoint, the citizen participation defaults and the full export; Documents holds the confidential papers, the document accessibility check and the case system; Accessibility holds the accessibility settings.

#### Scenario: An admin opens the Publication tab
@e2e exclude Asserted in tests/vitest/adminSettingsTabs.spec.js; the pixel check against board DcBeheerSysteem covers the drawn page.
- **GIVEN** an administrator on /settings/admin/decidiq
- **WHEN** they open the Publication tab
- **THEN** the address MUST end in `#publication`
- **AND** the page MUST show the public publication, the ORI endpoint, the citizen participation defaults and the full export
- **AND** the sections of the other tabs MUST NOT be mounted

#### Scenario: The ORI connection opens its tab
@e2e exclude Asserted in tests/Unit/Settings/ConnectionsDeclarationTest.php.
- **GIVEN** the ORI connection declared in lib/Settings/connections.json
- **WHEN** an administrator follows its settings link
- **THEN** the link MUST be /settings/admin/decidiq#publication

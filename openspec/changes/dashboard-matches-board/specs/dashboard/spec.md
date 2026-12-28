## MODIFIED Requirements

### Requirement: Default grid layout on first load

The default dashboard layout SHALL draw the blocks of board DcDashboard only. The widgets for governance health, awaiting ratification, the four confidentiality counters, onboarding, offboarding, joining and leaving, and incoming documents SHALL stay declared and addable in edit mode, and SHALL NOT be in the default layout.

#### Scenario: The dashboard shows the board's blocks and no others
- **GIVEN** a reader opens the dashboard for the first time
- **WHEN** it loads
- **THEN** the blocks of DcDashboard are shown
- **AND** governance health, ratification, confidentiality, onboarding counters and incoming documents are not

#### Scenario: The date header follows the user interface language
- **GIVEN** the user interface is set to English
- **WHEN** the dashboard loads
- **THEN** the date in the page header is written in English

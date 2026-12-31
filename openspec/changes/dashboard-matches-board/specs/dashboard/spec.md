## MODIFIED Requirements

### Requirement: Default grid layout on first load

The default dashboard layout SHALL draw the blocks of board DcDashboard only. The widgets for governance health, awaiting ratification, the four confidentiality counters, onboarding, offboarding, joining and leaving, and incoming documents SHALL stay in the default layout as hidden cards: they are not drawn on first load, and a reader shows them again in the Arrange page panel, which the Dashboard page offers.

#### Scenario: The dashboard shows the board's blocks and no others
- **GIVEN** a reader opens the dashboard for the first time
- **WHEN** it loads
- **THEN** the blocks of DcDashboard are shown
- **AND** governance health, ratification, confidentiality, onboarding counters and incoming documents are not

#### Scenario: The date header follows the user interface language
- **GIVEN** the user interface is set to English
- **WHEN** the dashboard loads
- **THEN** the date in the page header is written in English

#### Scenario: A reader shows a hidden block again
- **GIVEN** the dashboard with its default layout
- **WHEN** the reader opens Arrange page
- **THEN** governance health, the ratification and confidentiality counters, the joining and leaving counters and incoming documents are listed as hidden
- **AND** showing one draws it on the dashboard, for that reader only

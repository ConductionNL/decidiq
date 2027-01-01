## MODIFIED Requirements

### Requirement: KPI Cards

The dashboard MUST display its KPI cards as manifest stat widgets whose figures come from OpenRegister's report engine, rendering the template `meeting-kpis` that decidiq ships in its register configuration. The app MUST NOT count these figures in the browser.

#### Scenario: The template gives the same figures

- GIVEN a fixture of objects and the figures the current meeting and integrity KPIs code produces for it
- WHEN the template `meeting-kpis` renders through the engine for the same period and filters
- THEN every figure equals the old output, or this change's design names each deliberate difference

#### Scenario: The screen and the route read the engine

- GIVEN the meeting and integrity KPIs in decidiq
- WHEN a user opens the dashboard, or a caller asks for its figures or an export
- THEN the figures come from the engine (json output, or the engine's csv, xlsx, ods, html and pdf writers), exports and schedules use the engine's, and the user's read rights limit what is counted

#### Scenario: The app's own report code is gone

- GIVEN decidiq main after this change
- WHEN the tree is searched for the six `*KpiWidget.vue` components and the counting helpers only they use
- THEN they no longer exist, and gate-119's count for the app is not higher

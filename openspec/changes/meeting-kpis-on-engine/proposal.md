# Meeting and integrity KPIs on the report engine

## Why

The dashboard's six KPI cards count in the browser. Each one fetches a list of objects (up to 500) and filters it in `widgetLogic.js`, `utils/plannedAgenda.js` or `utils/integrityCompliance.js`. That gives three problems:

- the figure is only as complete as the page the widget fetched;
- an export or a scheduled report cannot reuse it, because the logic lives in Vue;
- every app that counts this way carries its own report code, which the fleet is retiring in favour of OpenRegister's report engine (epic ConductionNL/.github#1208).

Since ConductionNL/openregister#17165 a manifest widget can read one section of an engine template as json (`POST /api/reports/generate`, `format=json`, `section=<key>`). So each card can become a plain stat widget whose number comes from the engine.

## What changes

- A report template `meeting-kpis` ships in decidiq's register configuration. It has one section per card: `active-decisions`, `upcoming-meetings`, `overdue-actions`, `overdue-planned-agenda`, `overdue-reviews` and `pending-votes`.
- The six cards in `src/manifest.json` become stat widgets with an `endpointSource` that reads their section. The dashboard's dates are passed as `from` and `to` where the card is date-scoped.
- The six `*KpiWidget.vue` components and the counting helpers that only they use are removed, together with their tests. Helpers that other screens still use stay.
- A parity test renders the template over a fixture and compares every figure with the old helpers' output on the same fixture.

## Impact

- Capability: `dashboard` (requirement "KPI Cards").
- Code: `src/views/dashboard/widgets/*KpiWidget.vue`, `widgetLogic.js`, `src/utils/plannedAgenda.js`, `src/utils/integrityCompliance.js`, `src/manifest.json`, `lib/Settings/decidesk_register.json` (or a fragment in `lib/Settings/register.d/`).
- Depends on: ConductionNL/openregister#17165 (merged).
- Tracking story: ConductionNL/decidiq#3263.

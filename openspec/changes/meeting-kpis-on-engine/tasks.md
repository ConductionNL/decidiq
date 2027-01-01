# Tasks

- [x] 1. Write this change (proposal, design with the inventory, spec delta, tasks)
- [ ] 2. Define the template `meeting-kpis` in decidiq's register configuration, one section per card (four of six sections done: active decisions, upcoming meetings, overdue actions, overdue reviews)
- [ ] 3. Parity test: the old helpers against the template on one fixture (`tests/vitest/meetingKpisTemplateParity.spec.js` covers the four sections so far; adding a completed status to the overdue-actions filter fails it)
- [ ] 4. Point the six cards in `src/manifest.json` at their sections (stats-block widgets with `endpointSource`; four of six done: active decisions, upcoming meetings, overdue actions and overdue reviews read the template, their slot mappings are gone, and the dashboard e2e finds them by grid cell)
- [ ] 5. Remove the six `*KpiWidget.vue` components, the helpers only they use, and their tests (four removed: active decisions, upcoming meetings, overdue actions and overdue reviews, with their registry entries; their source tests now read the template. The helpers stay while the parity test compares against them)

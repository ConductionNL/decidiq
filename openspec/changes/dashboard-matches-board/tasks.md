## Tasks

- [x] Keep the non-board widgets in the default layout of the Dashboard page as hidden cards, below the drawn ones
- [x] Turn on the Arrange page panel (`layoutPanel`) so a reader can show them again
- [x] Name today in the page header with `headerMeta: "{today}"`, which the library formats in the user's locale
- [x] Update the vitest specs that read the default layout
- [x] Update the dashboard-layout e2e spec
- [x] Rework the governance-health and incoming-documents e2e specs, which expect those widgets on first load, to show the widget first through Arrange page
- [ ] 1440 screenshot next to board DcDashboard in the PR
- [x] Vitest spec for the full dashboard: hidden set, declared widgets, Arrange page panel and the `{today}` header (tests/vitest/dashboardMatchesBoard.spec.js)

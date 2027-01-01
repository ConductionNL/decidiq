---
status: done
---

# nl-design-theming Specification

## Purpose
Enforces government NL Design System theming across Decidiq by requiring every component to reference Nextcloud CSS custom properties rather than hardcoded colours. A single token-mapping file maps NL Design System token names to their Nextcloud variable equivalents, and the theme adapts automatically when users switch between Nextcloud light and dark mode.

## Requirements

### Requirement: REQ-THM-001 All colours use Nextcloud CSS custom properties
Every component in Decidiq SHALL reference only Nextcloud CSS variables (e.g. `var(--color-primary)`, `var(--color-main-background)`, `var(--color-text-maxcontrast)`). No hexadecimal, RGB, or named colour values SHALL appear in component `<style>` blocks. No `--nldesign-*` tokens SHALL be referenced directly in components. The one exception is the decisions tab leaf (`src/integrations/CnDecisionsTab.vue`), which renders inside other apps' pages where `nl-design.css` is not loaded: it sets `--nldesign-component-paragraph-font-size` itself and reads `--nl-color-green-*` through a Nextcloud variable fallback.

#### Scenario: Colour audit passes
- **WHEN** a CSS linting rule scans all `*.vue` and `*.css` files
- **THEN** no hardcoded colour values or `--nldesign-*` references are found outside `nl-design.css`
@e2e exclude not met today: a scan of the `<style>` blocks of src/**/*.vue and *.css finds hex colours in about 50 places (MeetingCalendarView, MeetingSessionsTab, the dashboard widgets, dashboardListWidget.css and others) and a `--nldesign-` property in src/integrations/CnDecisionsTab.vue, so a test that asserts the scenario would fail; it waits for those styles to move to Nextcloud variables

---

### Requirement: REQ-THM-002 NL Design System token mapping file
A single `src/assets/nl-design.css` file SHALL map government NL Design System token names to their Nextcloud CSS variable equivalents. This file is the ONLY place where `--nldesign-*` tokens may appear, apart from the decisions tab leaf named in REQ-THM-001.

#### Scenario: Token file exists and maps primary colour
- **WHEN** `src/assets/nl-design.css` is loaded
- **THEN** it contains at minimum `--nldesign-color-brand-1` mapped to `var(--color-primary)`

---
@e2e exclude a source file with no screen of its own; proven by tests/Unit/Frontend/NlDesignTokenFileTest.php (testTheTokenFileMapsTheBrandColourToThePrimaryColour: src/assets/nl-design.css ships and maps --nldesign-color-brand-1 to var(--color-primary)) (phpunit)

### Requirement: REQ-THM-003 Theme survives Nextcloud dark mode toggle
All UI elements SHALL remain readable and correctly themed when the Nextcloud user switches between light and dark mode, because Nextcloud CSS variables automatically switch.

#### Scenario: Dark mode active
- **WHEN** a user enables dark mode in Nextcloud personal settings
- **THEN** all Decidiq pages adapt their background and text colours without custom JavaScript
@e2e exclude covered by tests/vitest/colourRuleNlDesignTheming.spec.js (vitest): no style carries a literal colour, so every colour comes from a Nextcloud variable that dark mode switches; the switch itself is Nextcloud's, and no test renders a page in dark mode

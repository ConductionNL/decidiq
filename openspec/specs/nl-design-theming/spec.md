---
status: done
---

# nl-design-theming Specification

## Purpose
Enforces government NL Design System theming across Decidiq by requiring every component to reference Nextcloud CSS custom properties rather than hardcoded colours. A single token-mapping file maps NL Design System token names to their Nextcloud variable equivalents, and the theme adapts automatically when users switch between Nextcloud light and dark mode.

## Requirements

### Requirement: REQ-THM-001 All colours use Nextcloud CSS custom properties
Every component in Decidiq SHALL reference only Nextcloud CSS variables (e.g. `var(--color-primary)`, `var(--color-main-background)`, `var(--color-text-maxcontrast)`). No hexadecimal, RGB, or named colour values SHALL appear in component `<style>` blocks. No `--nldesign-*` tokens SHALL be referenced directly in components.

#### Scenario: Colour audit passes
- **WHEN** a CSS linting rule scans all `*.vue` and `*.css` files
- **THEN** no hardcoded colour values or `--nldesign-*` references are found outside `nl-design.css`
@e2e exclude covered by tests/vitest/colourAudit.spec.js 'finds no hex, rgb(), hsl() value or --nldesign-* reference outside nl-design.css' (vitest): it scans the `<style>` blocks of src/**/*.vue and the *.css files and fails on a new hardcoded colour; the one exempt line is `--nldesign-component-paragraph-font-size` in src/integrations/CnDecisionsTab.vue, which stays because that tab is mounted on other apps' pages that never load nl-design.css

---

### Requirement: REQ-THM-002 NL Design System token mapping file
A single `src/assets/nl-design.css` file SHALL map government NL Design System token names to their Nextcloud CSS variable equivalents. This file is the ONLY place where `--nldesign-*` tokens may appear.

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
@e2e exclude the colours switch in the browser with Nextcloud's own variables, so only a rendered page in dark mode shows it; no test renders one, and the hardcoded colours named under the colour audit scenario would not switch

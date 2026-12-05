/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ARIA structure the WCAG audit scan found broken (platform-accessibility-audit-report,
 * task 7 live pass): the meetings calendar grid had header and day cells
 * without rows (aria-required-children / aria-required-parent), and the
 * dashboard list widgets put role="button" on the list items themselves, so
 * the lists had no list items (axe `list`). This repo's vitest cannot mount a
 * `.vue` file, so the templates are asserted against the sources; the live
 * scan (`npm run a11y:scan`) is the end-to-end proof.
 *
 * @spec openspec/changes/platform-accessibility-audit-report/specs/accessibility-baseline/spec.md#requirement-req-aar-002-axe-core-scans-every-sampled-page-and-attributes-each-finding
 */

import { readFileSync } from 'node:fs'
import { fileURLToPath } from 'node:url'
import { describe, expect, it } from 'vitest'

function source(path) {
	return readFileSync(
		fileURLToPath(new URL(`../../${path}`, import.meta.url)),
		'utf8',
	)
}

function template(path) {
	const text = source(path)
	return text.slice(text.indexOf('<template>'), text.lastIndexOf('</template>'))
}

describe('meetings calendar grid', () => {
	const tpl = template('src/views/meetings/MeetingCalendarView.vue')

	it('puts the weekday headers in a row', () => {
		expect(tpl).toMatch(
			/role="row">\s*<div\s+v-for="name in weekdayNames"[^>]*role="columnheader"/s,
		)
	})

	it('puts each week of day cells in its own row', () => {
		expect(tpl).toMatch(
			/v-for="\(week, index\) in weeks"[^>]*role="row">\s*<div\s+v-for="cell in week"/s,
		)
		expect(tpl).not.toContain('v-for="cell in cells"')
	})
})

describe('dashboard list widgets', () => {
	const widgets = [
		'MyActionItemsWidget',
		'UpcomingMeetingsListWidget',
		'PendingVotesListWidget',
		'RecentDecisionsWidget',
		'RunningProcessesWidget',
	]

	it.each(widgets)(
		'%s keeps its list items list items and puts the button inside',
		(name) => {
			const tpl = template(`src/views/dashboard/widgets/${name}.vue`)
			const items = [...tpl.matchAll(/<li\b[^>]*>/gs)].map((m) => m[0])

			expect(items.length).toBeGreaterThan(0)
			for (const item of items) {
				expect(item).not.toContain('role=')
			}
			expect(tpl).toMatch(/<li\b[^>]*>\s*<div\b[^>]*role="button"/s)
		},
	)
})

describe('fields for the user own details', () => {
	it('ask the browser to fill in the governance email and the urgent phone (WCAG 1.3.5)', () => {
		const tpl = template('src/components/userSettings/CommunicationSection.vue')

		expect(tpl).toMatch(
			/autocomplete="email"\s+data-testid="communication-email"/,
		)
		expect(tpl).toMatch(/autocomplete="tel"\s+data-testid="communication-phone"/)
	})
})

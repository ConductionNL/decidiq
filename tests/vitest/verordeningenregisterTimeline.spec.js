/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The version timeline of a register detail page (verordeningenregister
 * REQ-VOR-009): the regulation's versions are listed by effective date, and
 * every entry links to the page of its amending Decision. The regulation
 * register was folded into the governing-documents register, so the page that
 * carries the timeline today is GoverningDocumentDetail.
 *
 * @spec openspec/specs/verordeningenregister/spec.md#req-vor-009-version-timeline-widget-on-regelingdetail
 */

import { readFileSync } from 'node:fs'
import { describe, expect, it } from 'vitest'
import { sortVersionsByEffectiveDate } from '../../src/components/widgets/registerDetailWidgets.js'

const root = new URL('../../', import.meta.url)
const read = (path) => JSON.parse(readFileSync(new URL(path, root), 'utf8'))

const fragment = read('src/manifest.d/governing-documents-register.json')
const manifest = read('src/manifest.json')

function timelineWidgets() {
	const found = []
	const walk = (node) => {
		if (Array.isArray(node)) {
			node.forEach(walk)
		} else if (node && typeof node === 'object') {
			if (node.type === 'version-timeline') {
				found.push(node)
			}
			Object.values(node).forEach(walk)
		}
	}
	walk(fragment)
	return found
}

describe('verordeningenregister version timeline (REQ-VOR-009)', () => {
	it('lists three versions in ascending order of their effective date', () => {
		const versions = [
			{ id: 'v-2025', effectiveDate: '2025-01-01' },
			{ id: 'v-2024-jan', effectiveDate: '2024-01-01' },
			{ id: 'v-2024-jun', effectiveDate: '2024-06-01' },
		]

		const ordered = sortVersionsByEffectiveDate(versions, 'effectiveDate')

		expect(ordered.map((v) => v.id)).toEqual([
			'v-2024-jan',
			'v-2024-jun',
			'v-2025',
		])
	})

	it('reads the effective-date field the manifest names for its versions', () => {
		const [widget] = timelineWidgets()
		const field = widget.content.effectiveDateField
		const versions = [
			{ id: 'later', [field]: '2025-01-01' },
			{ id: 'earlier', [field]: '2024-01-01' },
		]

		const ordered = sortVersionsByEffectiveDate(versions, field)

		expect(ordered.map((v) => v.id)).toEqual(['earlier', 'later'])
	})

	it('shows status, lapse date and the amending Decision for each entry', () => {
		const { content } = timelineWidgets()[0]

		expect(content.statusField).toBe('status')
		expect(content.lapseDateField).toBe('expiryDate')
		expect(content.decisionRefField).toBe('determinedBy')
	})

	it('links an entry to the Decision page, which the app really has', () => {
		const { content } = timelineWidgets()[0]
		const pageIds = manifest.pages.map((page) => page.id)

		expect(content.decisionRoute).toBe('DecisionDetail')
		expect(pageIds).toContain(content.decisionRoute)
	})
})

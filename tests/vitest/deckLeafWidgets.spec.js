/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Deck board of a meeting's and a decision's action items is the Deck
 * leaf of the integration registry, placed by the manifest; the decision page
 * keeps its own action item surface for when Deck is absent.
 *
 * @spec openspec/specs/action-item-board-via-deck-leaf/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '../..')
const manifest = JSON.parse(
	fs.readFileSync(path.join(ROOT, 'src', 'manifest.json'), 'utf8'),
)
const page = (id) => manifest.pages.find((candidate) => candidate.id === id)
function widget(pageId, widgetId) {
	return page(pageId).config.widgets.find((candidate) => candidate.id === widgetId)
}
function placed(pageId, widgetId) {
	return page(pageId).config.layout.some((cell) => cell.widgetId === widgetId)
}

describe('the Deck board is the registry leaf on a meeting and a decision', () => {
	it.each([
		['MeetingIntegrations', 'mi-deck'],
		['DecisionIntegrations', 'di-deck'],
	])('%s places the deck leaf widget %s', (pageId, widgetId) => {
		expect(widget(pageId, widgetId)?.type).toBe('integration')
		expect(widget(pageId, widgetId)?.integrationId).toBe('deck')
		expect(placed(pageId, widgetId)).toBe(true)
	})
})

describe('the decision page keeps an action item surface of its own', () => {
	it('places the action items surface, which the registry loads', () => {
		expect(widget('DecisionDetail', 'decision-actions')?.component).toBe(
			'ActionItemsSurface',
		)
		expect(placed('DecisionDetail', 'decision-actions')).toBe(true)
		expect(
			fs.readFileSync(path.join(ROOT, 'src', 'registry.js'), 'utf8'),
		).toMatch(/ActionItemsSurface/)
	})
})

describe('the action item lists read the action-item schema', () => {
	it("lists the user's open action items from the action-item schema", () => {
		const list = widget('MyActions', 'my-action-items')

		expect(list.content.register).toBe('decidiq')
		expect(list.content.schema).toBe('action-item')
		expect(list.content.filter.assignee).toBe('@me')
		expect(list.content.filter.taskStatus).toEqual([
			'open',
			'in-progress',
			'overdue',
		])
	})

	it("counts a meeting's action items from the action-item schema", () => {
		const entry = widget('MeetingDetail', 'meeting-stats-action-items').content
			.entries[0]

		expect(entry.schema).toBe('action-item')
		expect(entry.metric).toBe('count')
	})
})

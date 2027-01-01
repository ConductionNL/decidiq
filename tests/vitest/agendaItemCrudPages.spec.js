/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * agenda-item-crud: the agenda items list, its filter, the create form and the
 * detail page are manifest and register configuration, so the scenarios are
 * proven against the shipped files. This repo's vitest cannot mount a page.
 *
 * @spec openspec/specs/agenda-item-crud/spec.md
 */

import { readFileSync } from 'node:fs'
import { fileURLToPath } from 'node:url'
import { describe, expect, it } from 'vitest'

function readJson(path) {
	return JSON.parse(
		readFileSync(fileURLToPath(new URL(path, import.meta.url)), 'utf8'),
	)
}

const manifest = readJson('../../src/manifest.json')
const register = readJson('../../lib/Settings/decidesk_register.json')
const filterFragment = readJson(
	'../../lib/Settings/register.d/999-agenda-item-list-filters.json',
)

const page = (id) => manifest.pages.find((p) => p.id === id)
const schema = register.components.schemas.AgendaItem

describe('agenda-item-crud list page', () => {
	/** @spec openspec/specs/agenda-item-crud/spec.md#scenario-user-views-agenda-item-list */
	it('lists agenda items at /agenda-items with the five named columns', () => {
		const list = page('AgendaItems')
		expect(list.route).toBe('/agenda-items')
		expect(list.type).toBe('index')
		expect(list.config.schema).toBe('agenda-item')
		expect(list.config.columns).toEqual([
			'orderNumber',
			'title',
			'itemType',
			'estimatedDuration',
			'isRecurring',
		])
		for (const column of list.config.columns) {
			expect(schema.properties).toHaveProperty(column)
		}
	})

	/** @spec openspec/specs/agenda-item-crud/spec.md#scenario-agenda-items-sorted-by-order-number-by-default */
	it('sorts ascending by orderNumber until the user picks another sort', () => {
		const { sortKey, sortOrder } = page('AgendaItems').config
		expect(sortKey).toBe('orderNumber')
		expect(sortOrder).toBe('asc')
		expect(schema.properties.orderNumber.type).toBe('integer')
	})

	/** @spec openspec/specs/agenda-item-crud/spec.md#scenario-user-filters-by-item-type */
	it('offers itemType as a facet with exactly the three types', () => {
		const itemType = schema.properties.itemType
		expect(itemType.enum).toEqual(['informational', 'discussion', 'decision'])
		const fragment = filterFragment.components.schemas.AgendaItem
		expect(fragment.slug).toBe('agenda-item')
		expect(fragment.properties.itemType.facetable).toBe(true)
	})

	/** @spec openspec/specs/agenda-item-crud/spec.md#scenario-user-opens-an-agenda-item-detail-page */
	it('opens a row on the detail page at /agenda-items/:id', () => {
		expect(page('AgendaItems').config.rowRoute).toBe('AgendaItemDetail')
		const detail = page('AgendaItemDetail')
		expect(detail.route).toBe('/agenda-items/:id')
		expect(detail.type).toBe('detail')
		expect(detail.config.schema).toBe('agenda-item')
	})
})

describe('agenda-item-crud create form', () => {
	/** @spec openspec/specs/agenda-item-crud/spec.md#scenario-validation-prevents-save-without-required-fields */
	it('requires title, itemType and orderNumber and nothing else', () => {
		expect([...schema.required].sort()).toEqual([
			'itemType',
			'orderNumber',
			'title',
		])
	})

	/** @spec openspec/specs/agenda-item-crud/spec.md#scenario-user-opens-create-dialog */
	it('has a field for each property the dialog names and does not hide any of them', () => {
		const named = [
			'title',
			'itemType',
			'orderNumber',
			'estimatedDuration',
			'actualDuration',
			'description',
			'isRecurring',
		]
		for (const field of named) {
			expect(schema.properties, field).toHaveProperty(field)
		}
		const excluded = page('AgendaItems').config.excludeFields ?? []
		expect(excluded.filter((field) => named.includes(field))).toEqual([])
	})
})

describe('agenda-item-crud detail page', () => {
	/** @spec openspec/specs/agenda-item-crud/spec.md#scenario-linked-meeting-shown-in-detail */
	it('shows the linked meeting as a reference field in the data card', () => {
		expect(schema.properties.meeting.$ref).toBe('Meeting')
		const data = page('AgendaItemDetail').config.widgets.find(
			(w) => w.id === 'agenda-data',
		)
		expect(data.type).toBe('data')
	})

	/** @spec openspec/specs/agenda-item-crud/spec.md#scenario-cnobjectsidebar-is-available */
	it('opens the sidebar with a History tab that holds the audit trail', () => {
		const { sidebar } = page('AgendaItemDetail').config
		expect(sidebar.enabled).toBe(true)
		const history = sidebar.tabs.find((tab) => tab.label === 'History')
		expect(history.widgets).toEqual([{ type: 'audit' }])
	})

	/** @spec openspec/specs/agenda-item-crud/spec.md#scenario-cnobjectsidebar-is-available */
	it("links emails, files and tasks on the item's Integrations page, not in the sidebar", () => {
		const integrations = page('AgendaItemIntegrations')
		expect(integrations.route).toBe('/agenda-items/:id/integrations')
		expect(integrations.config.widgets.map((w) => w.integrationId)).toEqual([
			'email',
			'files',
			'tasks',
		])
		const sidebarTabs = page('AgendaItemDetail').config.sidebar.tabs.map(
			(tab) => tab.id,
		)
		expect(sidebarTabs).toEqual(['audit'])
	})
})

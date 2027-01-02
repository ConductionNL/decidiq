// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * governance-body-crud, "View governance body detail": the facet widgets on the
 * body detail page (meetings, other positions, gifts, shared-body
 * participations, factions) list only the objects scoped to this body, show an
 * empty state when there are none, and open the object's own detail page.
 *
 * @spec openspec/specs/governance-body-crud/spec.md#requirement-view-governance-body-detail
 */
import { readdirSync, readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import { describe, expect, it } from 'vitest'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const manifest = JSON.parse(readFileSync(resolve(root, 'src/manifest.json'), 'utf8'))
const page = manifest.pages.find((p) => p.id === 'GovernanceBodyDetail')
// The shell merges the fragments of src/manifest.d on top of the base manifest.
const fragmentDir = resolve(root, 'src/manifest.d')
const fragmentPages = readdirSync(fragmentDir)
	.filter((name) => name.endsWith('.json'))
	.flatMap(
		(name) =>
			JSON.parse(readFileSync(resolve(fragmentDir, name), 'utf8')).pages ?? [],
	)
const pageIds = [...manifest.pages, ...fragmentPages].map((p) => p.id)

const widget = (id) => page.config.widgets.find((w) => w.id === id)

/** Facet widget id -> the filter field that scopes it to this body. */
const FACETS = {
	'body-meetings': 'governanceBody',
	'body-ancillary-positions': 'governanceBody',
	'body-gifts': 'governanceBody',
	'body-shared-participations': 'participant',
	'body-factions': 'parentBody',
}

describe('governance body detail page facets', () => {
	it('is the detail page at /governance-bodies/:id', () => {
		expect(page.route).toBe('/governance-bodies/:id')
		expect(page.type).toBe('detail')
	})

	it.each(Object.entries(FACETS))(
		'%s lists only objects scoped to this body',
		(id, field) => {
			const w = widget(id)
			expect(w.type).toBe('object-list')
			expect(w.content.filter[field]).toBe('@objectId')
		},
	)

	it.each(Object.keys(FACETS))(
		'%s shows its own empty text and is placed on the page',
		(id) => {
			expect(widget(id).content.emptyText.length).toBeGreaterThan(0)
			expect(page.config.layout.some((l) => l.widgetId === id)).toBe(true)
		},
	)

	it('opens a row on the detail page of that object', () => {
		for (const id of [
			'body-meetings',
			'body-ancillary-positions',
			'body-gifts',
			'body-factions',
		]) {
			expect(pageIds).toContain(widget(id).content.rowRoute)
		}
	})

	it('lists the factions of this body only, each opening its own body detail page', () => {
		const factions = widget('body-factions').content
		expect(factions.schema).toBe('governance-body')
		expect(factions.filter.bodyType).toBe('faction')
		expect(factions.rowRoute).toBe('GovernanceBodyDetail')
	})
})

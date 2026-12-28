/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The confidentiality page in the simple structure (board DcConfidentiality): the board's tabs in the
 * board's order, and the facts beside them where the board draws them. Every name the overlay uses is checked
 * against what it names: the declared widgets, the schema, the registry and
 * the Dutch catalogue.
 */

import { buildManifest } from '@conduction/nextcloud-vue/src/utils/buildManifest.js'
import { LIBRARY_WIDGET_KEYS } from '@conduction/nextcloud-vue/src/utils/libraryWidgetKeys.js'
import { validateManifest } from '@conduction/nextcloud-vue/src/utils/validateManifest.js'
import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'
import { buildProfiledManifest } from '../../src/utils/structureProfile.js'
import { layoutOf, widgetsOf } from './helpers/pageWidgets.js'

const PAGE = 'ConfidentialityRestrictionDetail'
const SCHEMA = 'confidentiality-restriction'
const STRIP = 'geheimhouding-panels'
const VISIBLE = ['Overview', 'Related', 'History']
const VISIBLE_NL = ['Overzicht', 'Gerelateerd', 'Historie']
const OVERFLOW = ['Who opened the papers']
const SIDE = ['geheimhouding-side-facts']
const FACTS_LEAD = 'lifecycle'

const ROOT = path.resolve(__dirname, '../..')
const read = (...parts) => fs.readFileSync(path.join(ROOT, ...parts), 'utf8')
const readJson = (...parts) => JSON.parse(read(...parts))

const fragments = fs
	.readdirSync(path.join(ROOT, 'src', 'manifest.d'))
	.filter((name) => name.endsWith('.json'))
	.sort()
	.map((name) => readJson('src', 'manifest.d', name))

/**
 * Build one structure from the manifest, the fragments and a profile file.
 *
 * @param {string} file The profile file under src/.
 * @return {object} The built manifest.
 */
function build(file) {
	return buildProfiledManifest(
		buildManifest,
		readJson('src', 'manifest.json'),
		fragments,
		readJson('src', file),
	)
}

/**
 * The schema's properties as an instance gets them: the base register plus
 * every fragment that adds to the schema with this slug.
 *
 * @param {string} slug The schema slug.
 * @return {object} The merged properties.
 */
function schemaProperties(slug) {
	const properties = {}
	const files = [path.join('lib', 'Settings', 'decidesk_register.json')]
	const dir = path.join(ROOT, 'lib', 'Settings', 'register.d')
	for (const name of fs.readdirSync(dir).sort()) {
		if (name.endsWith('.json'))
			files.push(path.join('lib', 'Settings', 'register.d', name))
	}
	for (const file of files) {
		const schemas = readJson(file).components?.schemas ?? {}
		for (const [key, schema] of Object.entries(schemas)) {
			const keySlug = key.replace(/([a-z])([A-Z])/g, '$1-$2').toLowerCase()
			if (schema?.slug === slug || (!schema?.slug && keySlug === slug)) {
				Object.assign(properties, schema.properties ?? {})
			}
		}
	}
	return properties
}

const simple = build('menu-layout.simple.json')
const full = build('menu-layout.json')
const pageOf = (built, id) => built.pages.find((page) => page.id === id)
const registrySource = read('src', 'registry.js')
const detailWidgetsSource = read(
	'src',
	'components',
	'widgets',
	'registerDetailWidgets.js',
)
const dutch = readJson('l10n', 'source', 'nl.json').translations
const properties = schemaProperties(SCHEMA)

const configPage = pageOf(simple, PAGE)
const config = configPage.config
const widgets = new Map(widgetsOf(configPage).map((widget) => [widget.id, widget]))
const strip = widgets.get(STRIP)
const tabs = strip?.content?.tabs ?? []

/**
 * The blocks a tab shows: the panel itself, or each block of a sections panel.
 *
 * @param {object} tab A tab entry.
 * @return {Array<object>} The widgets.
 */
function blocksOf(tab) {
	const panel = widgets.get(tab.widgetId)
	return panel?.type === 'detail-sections'
		? panel.content.sections.map((section) => section.widget)
		: [panel]
}

/**
 * The side column's widgets, an id resolved to the page's own widget.
 *
 * @return {Array<object>} The widgets.
 */
function sideWidgets() {
	return (config.sideColumn ?? []).map((entry) =>
		typeof entry === 'string' ? widgets.get(entry) : entry,
	)
}

describe(`${PAGE} in the simple structure`, () => {
	it('lays out one tab strip and nothing else in the body', () => {
		expect(strip?.type).toBe('tabs')
		expect(layoutOf(configPage).map((item) => item.widgetId)).toEqual([STRIP])
		expect(layoutOf(configPage)[0].gridWidth).toBe(12)
	})

	it('shows the board tabs in the board order', () => {
		const visible = tabs.filter((tab) => !tab.overflow)
		expect(visible.map((tab) => tab.label)).toEqual(VISIBLE)
		expect(visible.map((tab) => dutch[tab.label])).toEqual(VISIBLE_NL)
		expect(tabs.filter((tab) => tab.overflow).map((tab) => tab.label)).toEqual(
			OVERFLOW,
		)
	})

	it.runIf(VISIBLE.includes('History'))(
		'shows the record history in the History tab',
		() => {
			const history = tabs.find((tab) => tab.label === 'History')
			expect(widgets.get(history.widgetId).type).toBe('audit-trail')
			expect(LIBRARY_WIDGET_KEYS).toContain('audit-trail')
		},
	)

	it('loses no block, and shows none twice', () => {
		// The header widget renders in the header row, not in a tab.
		const header = pageOf(full, PAGE).config.headerWidget
		expect(pageOf(simple, PAGE).config.headerWidget).toBe(header)
		const declared = pageOf(full, PAGE)
			.config.widgets.map((widget) => widget.id)
			.filter((id) => id !== header)
		const shown = [
			...tabs.flatMap((tab) => blocksOf(tab).map((widget) => widget.id)),
			...sideWidgets().map((widget) => widget.id),
		]
		expect(declared.filter((id) => !shown.includes(id))).toEqual([])
		expect(new Set(shown).size).toBe(shown.length)
	})

	it('gives every block in a tab or the side column a type that resolves', () => {
		const placed = [
			...tabs.map((tab) => widgets.get(tab.widgetId)),
			...tabs.flatMap(blocksOf),
			...sideWidgets(),
		]
		for (const widget of placed) {
			expect(widget, 'a placed widget exists').toBeDefined()
			expect(widget.type, widget.id).not.toBe('custom')
			const resolves =
				LIBRARY_WIDGET_KEYS.includes(widget.type)
				|| new RegExp(`\\n\\t${widget.type}: page\\(`).test(registrySource)
				|| detailWidgetsSource.includes(
					`registerDashboardWidget('${widget.type}', {`,
				)
			expect(resolves, `${widget.id}: ${widget.type}`).toBe(true)
		}
		// A custom block is named by the component the full structure's slot
		// map gives it, so both structures render the same component.
		const slots = pageOf(full, PAGE).slots ?? {}
		for (const widget of widgetsOf(pageOf(full, PAGE))) {
			if (widget.type === 'custom') {
				expect(widgets.get(widget.id).type, widget.id).toBe(
					slots[`widget-${widget.id}`] ?? widget.component,
				)
			}
		}
	})

	it.runIf(SIDE.length > 0)(
		'puts the key facts beside the tabs, read off real fields',
		() => {
			const side = sideWidgets()
			expect(side.map((widget) => widget.id)).toEqual(SIDE)
			const facts = side[0]
			expect(facts.type).toBe('data')
			expect(facts.content.editable).toBe(false)
			expect(dutch[facts.title]).toBe('Kerngegevens')
			// It leads with a field every record has, so it is never an empty card.
			expect(facts.content.include[0]).toBe(FACTS_LEAD)
			for (const field of facts.content.include) {
				expect(properties[field], field).toBeDefined()
			}
		},
	)

	it('reads every text in Dutch', () => {
		const texts = [
			strip.content.ariaLabel,
			strip.content.moreLabel,
			...tabs.map((tab) => tab.label),
			...widgetsOf(configPage)
				.filter((widget) => widget.type === 'detail-sections')
				.flatMap((panel) =>
					panel.content.sections.map((section) => section.label),
				),
		].filter(Boolean)
		for (const text of texts) {
			expect(dutch[text], text).toBeTruthy()
		}
	})

	it('leaves the full structure as the manifest declares it', () => {
		const declared = [
			...readJson('src', 'manifest.json').pages,
			...fragments.flatMap((fragment) => fragment.pages ?? []),
		].find((page) => page.id === PAGE)
		expect(widgetsOf(pageOf(full, PAGE))).toEqual(widgetsOf(declared))
	})

	it('builds into a manifest the library accepts', () => {
		const result = validateManifest(JSON.parse(JSON.stringify(simple)))
		expect(result.errors).toEqual([])
	})
})

/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Discussion is a Talk conversation and email links are the Email leaf, both
 * bound to the governance object through the integration registry. The pages
 * declare the leaf widgets, and the app keeps no Comment or EmailLink schema.
 *
 * @spec openspec/specs/discussion-via-talk-leaf/spec.md
 * @spec openspec/specs/email-linking-via-email-leaf/spec.md
 */

import { readFileSync, readdirSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import { describe, expect, it } from 'vitest'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..')
const read = (file) => readFileSync(resolve(root, file), 'utf8')
const manifest = JSON.parse(read('src/manifest.json'))

/**
 * The integration widgets of a page, with whether the layout places each.
 *
 * @param {string} pageId The manifest page id
 * @return {Array<{id: string, integrationId: string, placed: boolean}>}
 */
function leafWidgets(pageId) {
	const page = manifest.pages.find((candidate) => candidate.id === pageId)
	return page.config.widgets
		.filter((widget) => widget.type === 'integration')
		.map((widget) => ({
			id: widget.id,
			integrationId: widget.integrationId,
			placed: page.config.layout.some((cell) => cell.widgetId === widget.id),
		}))
}

describe('the Talk leaf carries the discussion on a meeting', () => {
	it('places a talk widget on the meeting page', () => {
		expect(leafWidgets('MeetingIntegrations')).toContainEqual({
			id: 'mi-talk',
			integrationId: 'talk',
			placed: true,
		})
	})
})

describe('the Email leaf carries email links on a decision and an agenda item', () => {
	it('places an email widget on the decision page and the agenda item page', () => {
		expect(leafWidgets('DecisionIntegrations')).toContainEqual({
			id: 'di-email',
			integrationId: 'email',
			placed: true,
		})
		expect(leafWidgets('AgendaItemIntegrations')).toContainEqual({
			id: 'ai-email',
			integrationId: 'email',
			placed: true,
		})
	})
})

describe('the app stores neither messages nor email links itself', () => {
	it('declares no Comment or EmailLink schema in the register or its fragments', () => {
		const dir = resolve(root, 'lib/Settings/register.d')
		const sources = [
			read('lib/Settings/decidesk_register.json'),
			...readdirSync(dir)
				.filter((name) => name.endsWith('.json'))
				.map((name) => read(`lib/Settings/register.d/${name}`)),
		]

		for (const source of sources) {
			expect(source).not.toMatch(/"slug"\s*:\s*"(comment|email-link)"/i)
			expect(source).not.toMatch(/"(Comment|EmailLink)"\s*:\s*\{/)
		}
	})
})

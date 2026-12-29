/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * The moderation queue is a manifest index page over consultation-reaction
 * whose Approve and Reject row actions open the existing dialogs.
 *
 * @spec openspec/specs/citizen-participation/spec.md#requirement-reaction-moderation-queue
 */

import { readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import { describe, expect, it } from 'vitest'
import { createReactionModerationHandlers } from '../../src/utils/reactionModeration.js'

const here = dirname(fileURLToPath(import.meta.url))
const fragment = JSON.parse(
	readFileSync(
		resolve(here, '../../src/manifest.d/citizen-participation.json'),
		'utf8',
	),
)
const page = fragment.pages.find((p) => p.id === 'ModerationQueue')

describe('moderation queue page', () => {
	it('is an index of pending reactions, not a custom page', () => {
		expect(page.type).toBe('index')
		expect(page.component).toBeUndefined()
		expect(page.config.schema).toBe('consultation-reaction')
		expect(page.config.defaultFilters).toEqual({ moderationStatus: 'pending' })
		expect(page.config.heldDefaultFilters).toEqual(['moderationStatus'])
	})

	it('offers approve and reject as row actions with named handlers', () => {
		const actions = page.config.actions.map((a) => [a.id, a.handler])
		expect(actions).toEqual([
			['approve', 'approveReaction'],
			['reject', 'rejectReaction'],
		])
	})

	it('keeps the Moderation tab of the consultations hub pointing at it', () => {
		const tabs = page.config.pageTabs.map((tab) => tab.route)
		expect(tabs).toContain('ModerationQueue')
	})
})

describe('reaction moderation handlers', () => {
	it('open the approve dialog for the clicked row', () => {
		const state = { kind: null, reaction: null }
		const handlers = createReactionModerationHandlers(state)
		handlers.approveReaction({ actionId: 'approve', item: { id: 'r1' } })
		expect(state).toEqual({ kind: 'approve', reaction: { id: 'r1' } })
	})

	it('open the reject dialog for the clicked row', () => {
		const state = { kind: null, reaction: null }
		const handlers = createReactionModerationHandlers(state)
		handlers.rejectReaction({ actionId: 'reject', item: { id: 'r2' } })
		expect(state).toEqual({ kind: 'reject', reaction: { id: 'r2' } })
	})

	it('ignore a click that carries no row', () => {
		const state = { kind: null, reaction: null }
		const handlers = createReactionModerationHandlers(state)
		handlers.approveReaction({})
		handlers.rejectReaction()
		expect(state).toEqual({ kind: null, reaction: null })
	})
})

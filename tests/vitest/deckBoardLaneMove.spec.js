/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Scenarios of action-item-board-via-deck-leaf on the board's lanes: moving a
 * card writes the action item's status through /api/action-items and nothing
 * else, optimistically, and a failed write puts the card back.
 *
 * @spec openspec/specs/action-item-board-via-deck-leaf/spec.md
 */

import * as path from 'path'
import { describe, expect, it, vi } from 'vitest'
import * as relationRows from '../../src/components/tabs/relationRows.js'
import { statusToLane } from '../../src/services/deckProjection.js'
import { instanceOf, loadSfcScript } from './helpers/sfcScript.js'

globalThis.t = (_app, text) => text

vi.mock('@nextcloud/axios', () => ({ default: { get: vi.fn() } }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (u) => u }))

const writes = []
vi.mock('../../src/components/tabs/useRelationStore.js', () => ({
	ensureRelationType: () => ({
		saveObject: async (schema, object) => {
			writes.push({ fn: 'saveObject', schema, object })
			return object
		},
	}),
}))

/**
 * The board over an action-item API that answers or fails.
 *
 * @param {boolean} fail Whether the write fails.
 * @return {object} The board instance.
 */
function board(fail) {
	const component = loadSfcScript(
		path.resolve(__dirname, '../../src/components/tabs/ActionItemDeckBoard.vue'),
		{
			'@conduction/nextcloud-vue': {
				CnDeleteDialog: {},
				CnFormDialog: {},
				CnNoteCard: {},
			},
			'@nextcloud/vue': { NcButton: {}, NcLoadingIcon: {}, NcSelect: {} },
			'@nextcloud/router': { generateUrl: (u) => u },
			'vue-material-design-icons/Plus.vue': { default: {} },
			'vue-material-design-icons/TrashCanOutline.vue': { default: {} },
			'vue-material-design-icons/ViewColumnOutline.vue': { default: {} },
			'../../store/store.js': {
				useSettingsStore: () => ({ getSettings: {} }),
			},
			'./relationRows.js': relationRows,
			'../../services/actionItemApi.js': {
				createActionItem: async () => null,
				deleteActionItem: async () => true,
				updateActionItem: async (uid, data) => {
					writes.push({ fn: 'updateActionItem', uid, data })
					if (fail) throw new Error('VTODO write refused')
					return data
				},
			},
			'../../services/deckProjection.js': {
				itemUid: (item) => item.uuid,
				LANES: ['open', 'in-progress', 'done'],
				projectActionItems: async () => ({}),
				statusToLane,
			},
		},
	)
	return instanceOf(component, { objectId: 'meeting-1' })
}

describe('action-item-board-via-deck-leaf: moving a card', () => {
	it('scenario: drag to a lane updates the VTODO, and a failure returns the card to open', async () => {
		writes.length = 0
		const card = { uuid: 'vtodo-1', taskStatus: 'open' }

		await board(false).moveTo(card, { id: 'in-progress' })
		expect(card.taskStatus).toBe('in-progress')
		expect(writes).toEqual([
			{
				fn: 'updateActionItem',
				uid: 'vtodo-1',
				data: { taskStatus: 'in-progress' },
			},
		])

		const other = { uuid: 'vtodo-2', taskStatus: 'open' }
		await board(true).moveTo(other, { id: 'in-progress' })
		expect(other.taskStatus).toBe('open')
	})

	it('scenario: no second write store, the move writes only the action item', async () => {
		writes.length = 0
		await board(false).moveTo(
			{ uuid: 'vtodo-3', taskStatus: 'in_progress' },
			{ id: 'done' },
		)
		// A card already in its lane writes nothing at all.
		await board(false).moveTo(
			{ uuid: 'vtodo-4', taskStatus: 'done' },
			{ id: 'done' },
		)

		expect(writes.map((w) => w.fn)).toEqual(['updateActionItem'])
		expect(writes.some((w) => w.fn === 'saveObject')).toBe(false)
	})
})

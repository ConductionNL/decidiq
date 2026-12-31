/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The agenda's Type column names a configured kind, and falls back to the
 * coarse `itemType` when an item has no configured type.
 *
 * @spec openspec/specs/questions-as-agenda-items/spec.md#scenario-the-kind-is-named-in-the-agenda
 */

import { describe, expect, it } from 'vitest'
import {
	agendaKindDisplay,
	itemTypeNameIndex,
} from '../../src/utils/agendaItemTypeFields.js'

const types = [
	{
		id: 'uuid-1',
		name: 'Vraag aan de bestuurder',
		'@self': { slug: 'vraag-aan-de-bestuurder' },
	},
	{ id: 'uuid-2', name: 'Interpellatieverzoek' },
	{ id: 'uuid-3', '@self': { slug: 'nameless' } },
]

describe('itemTypeNameIndex', () => {
	it('names a type by its id and by its slug', () => {
		const names = itemTypeNameIndex(types)
		expect(names['uuid-1']).toBe('Vraag aan de bestuurder')
		expect(names['vraag-aan-de-bestuurder']).toBe('Vraag aan de bestuurder')
		expect(names['uuid-2']).toBe('Interpellatieverzoek')
	})

	it('leaves out a type that has no name', () => {
		expect(itemTypeNameIndex(types)).not.toHaveProperty('uuid-3')
		expect(itemTypeNameIndex(types)).not.toHaveProperty('nameless')
	})

	it('is empty when no kinds are configured', () => {
		expect(itemTypeNameIndex(null)).toEqual({})
		expect(itemTypeNameIndex([])).toEqual({})
	})
})

describe('agendaKindDisplay', () => {
	const names = itemTypeNameIndex(types)

	it('shows the name of the configured type, whether the item holds its id or its slug', () => {
		expect(
			agendaKindDisplay(names, { type: 'uuid-1', itemType: 'discussion' }),
		).toBe('Vraag aan de bestuurder')
		expect(
			agendaKindDisplay(names, {
				type: 'vraag-aan-de-bestuurder',
				itemType: 'discussion',
			}),
		).toBe('Vraag aan de bestuurder')
	})

	it('falls back to the coarse itemType when the item has no type', () => {
		expect(agendaKindDisplay(names, { itemType: 'discussion' })).toBe(
			'discussion',
		)
	})

	it('falls back to the coarse itemType on an instance with no configured kinds', () => {
		expect(agendaKindDisplay({}, { type: 'uuid-1', itemType: 'decision' })).toBe(
			'decision',
		)
		expect(
			agendaKindDisplay(itemTypeNameIndex(null), { itemType: 'decision' }),
		).toBe('decision')
	})
})

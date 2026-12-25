/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Registering a leaf on the shared integration registry, whichever of decidiq
 * and OpenRegister loads first.
 *
 * @spec openspec/specs/leaf-integrations/spec.md
 */

import { afterEach, describe, expect, it, vi } from 'vitest'
import { registerLeaf } from '../../src/integrations/leafRegistration.js'

/**
 * A leaf that records the registry it was asked to register on.
 *
 * @param {Function} [onRegister] What the leaf does with the registry.
 * @return {object} The leaf.
 */
function leaf(onRegister = (registry) => registry.register({ id: 'decisions' })) {
	return { name: 'decisions', register: vi.fn(onRegister) }
}

afterEach(() => {
	vi.restoreAllMocks()
})

describe('registerLeaf', () => {
	it('registers live when OpenRegister has installed the registry', () => {
		const registered = []
		const registry = { register: (entry) => registered.push(entry) }
		const target = { OCA: { OpenRegister: { integrations: registry } } }

		registerLeaf(target, leaf())

		expect(registered).toEqual([{ id: 'decisions' }])
	})

	it('queues on a stub when OpenRegister has not loaded yet, creating the namespace', () => {
		const target = {}

		registerLeaf(target, leaf())

		expect(target.OCA.OpenRegister.integrations._queue).toEqual([
			{ id: 'decisions' },
		])
	})

	it('adds to a queue stub that is already there, whoever made it', () => {
		const stub = {
			_queue: [{ id: 'first' }],
			register(entry) {
				this._queue.push(entry)
			},
		}
		const target = { OCA: { OpenRegister: { integrations: stub } } }

		registerLeaf(target, leaf())

		expect(stub._queue).toEqual([{ id: 'first' }, { id: 'decisions' }])
	})

	it('warns, and does not throw, when the live registry refuses a duplicate id', () => {
		const warn = vi.spyOn(console, 'warn').mockImplementation(() => {})
		const registry = {
			register() {
				throw new Error('duplicate id')
			},
		}
		const target = { OCA: { OpenRegister: { integrations: registry } } }

		expect(() =>
			registerLeaf(
				target,
				leaf((r) => r.register({})),
			),
		).not.toThrow()
		expect(warn).toHaveBeenCalledWith(
			'[decidiq] decisions leaf already registered',
			expect.any(Error),
		)
	})
})

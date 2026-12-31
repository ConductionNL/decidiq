/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The objectId prop and watcher the detail tabs share.
 *
 * @spec exclude test of a shared mixin, no behaviour of its own
 */

import { describe, expect, it, vi } from 'vitest'
import { objectIdMixin } from '../../src/components/tabs/objectIdMixin.js'

describe('objectIdMixin', () => {
	it('declares an objectId prop that takes a string or a number and defaults to empty', () => {
		const { props } = objectIdMixin('load')

		expect(props.objectId.type).toEqual([String, Number])
		expect(props.objectId.default).toBe('')
	})

	it('calls the named method at once and whenever the page hands over another object', () => {
		const { watch } = objectIdMixin('refresh')
		const tab = { refresh: vi.fn(), load: vi.fn() }

		expect(watch.objectId.immediate).toBe(true)
		watch.objectId.handler.call(tab)
		watch.objectId.handler.call(tab)

		expect(tab.refresh).toHaveBeenCalledTimes(2)
		expect(tab.load).not.toHaveBeenCalled()
	})
})

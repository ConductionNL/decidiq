/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What both change-recommendation widgets of the motion page read: the motion
 * and whether the signed-in user may decide. The server's answer decides; the
 * page never works out a role itself, and any failure hides the controls.
 *
 * @spec openspec/specs/motion-amendment/spec.md
 */

import axios from '@nextcloud/axios'
import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/axios', () => ({ default: { get: vi.fn() } }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (url) => url }))

const fetchObject = vi.fn()
vi.mock('../../src/components/tabs/useRelationStore.js', () => ({
	ensureRelationType: () => ({ fetchObject }),
}))

import { motionRecommendationContext } from '../../src/components/tabs/motionRecommendationContext.js'

/**
 * A stand-in for a component using the mixin.
 *
 * @param {object} props The props and route the component has.
 * @return {object} The instance.
 */
function instance(props = {}) {
	const vm = { ...motionRecommendationContext.data(), ...props }
	Object.defineProperty(vm, 'motionId', {
		get: () => motionRecommendationContext.computed.motionId.call(vm),
	})
	Object.defineProperty(vm, 'motionText', {
		get: () => motionRecommendationContext.computed.motionText.call(vm),
	})
	vm.loadMotionContext =
		motionRecommendationContext.methods.loadMotionContext.bind(vm)
	return vm
}

beforeEach(() => {
	axios.get.mockReset()
	fetchObject.mockReset()
})

describe('motionRecommendationContext', () => {
	it('takes the motion id from the prop, else from the route, else nothing', () => {
		expect(instance({ objectId: 42 }).motionId).toBe('42')
		expect(
			instance({ objectId: '', $route: { params: { id: 'm-9' } } }).motionId,
		).toBe('m-9')
		expect(instance({ objectId: '' }).motionId).toBe('')
	})

	it('reads the motion text as a string, empty without a motion', () => {
		const vm = instance({ objectId: 'm-1' })
		expect(vm.motionText).toBe('')

		vm.motion = { text: 'Line one' }
		expect(vm.motionText).toBe('Line one')
	})

	it('reads nothing and hides the controls without a motion id', async () => {
		const vm = instance({ objectId: '' })
		vm.canDecide = true

		await vm.loadMotionContext()

		expect(vm.canDecide).toBe(false)
		expect(fetchObject).not.toHaveBeenCalled()
		expect(axios.get).not.toHaveBeenCalled()
	})

	it("lets the chair or secretary decide when the server of the motion's meeting says so", async () => {
		fetchObject.mockResolvedValue({ id: 'm-1', meeting: 'meet-1' })
		axios.get.mockResolvedValue({ data: { canOpen: true } })
		const vm = instance({ objectId: 'm-1' })

		await vm.loadMotionContext()

		expect(fetchObject).toHaveBeenCalledWith('motion', 'm-1')
		expect(axios.get).toHaveBeenCalledWith(
			'/apps/decidiq/api/meetings/meet-1/voting-permissions',
		)
		expect(vm.motion.id).toBe('m-1')
		expect(vm.canDecide).toBe(true)
	})

	it('keeps the controls hidden when the answer is not a literal true or the read fails', async () => {
		fetchObject.mockResolvedValue({ id: 'm-1', meeting: 'meet-1' })
		const vm = instance({ objectId: 'm-1' })

		axios.get.mockResolvedValueOnce({ data: { canOpen: 'yes' } })
		await vm.loadMotionContext()
		expect(vm.canDecide).toBe(false)

		axios.get.mockResolvedValueOnce({ data: { canOpen: true } })
		await vm.loadMotionContext()
		expect(vm.canDecide).toBe(true)

		axios.get.mockRejectedValueOnce(new Error('403'))
		await vm.loadMotionContext()
		expect(vm.canDecide).toBe(false)
	})
})

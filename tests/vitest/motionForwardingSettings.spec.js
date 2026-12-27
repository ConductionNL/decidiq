/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The admin section Forward motions (board DcAdmin, Moties doorsturen): the
 * switch that makes a forwarded motion wait for the chair of the receiving
 * body, read from and written to the app settings.
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'
import {
	forwardingPanelPath,
	forwardingPayload,
	forwardingRoles,
	forwardingRolesPayload,
	forwardingSetting,
	forwardPath,
	motionRoute,
	readForwardingAnswer,
} from '../../src/utils/motionForwarding.js'

const ROOT = path.resolve(__dirname, '../..')
const read = (...parts) => fs.readFileSync(path.join(ROOT, ...parts), 'utf8')

describe('the Forward motions setting', () => {
	it('is off until the setting says otherwise', () => {
		expect(forwardingSetting({})).toEqual({ requiresApproval: false })
		expect(
			forwardingSetting({ motion_forwarding_requires_approval: 'false' }),
		).toEqual({ requiresApproval: false })
		expect(
			forwardingSetting({ motion_forwarding_requires_approval: 'true' }),
		).toEqual({ requiresApproval: true })
		expect(
			forwardingSetting({ motion_forwarding_requires_approval: '1' }),
		).toEqual({ requiresApproval: true })
	})

	it('writes the switch as the string the server reads', () => {
		expect(forwardingPayload(true)).toEqual({
			motion_forwarding_requires_approval: 'true',
		})
		expect(forwardingPayload(false)).toEqual({
			motion_forwarding_requires_approval: 'false',
		})
		expect(read('lib', 'Service', 'SettingsService.php')).toContain(
			"'motion_forwarding_requires_approval',",
		)
	})

	it('is a section of the admin page, after the organisation settings', () => {
		const root = read('src', 'views', 'settings', 'AdminRoot.vue')
		expect(root.indexOf('<Settings v-if')).toBeLessThan(
			root.indexOf('<MotionForwardingSettings'),
		)
	})
})

// @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-001-admin-can-configure-which-roles-may-forward-a-motion-to-another-governancebody
describe('who may forward a motion', () => {
	it('is the chair and the secretary until the setting says otherwise', () => {
		expect(forwardingRoles({})).toEqual(['chair', 'secretary'])
		expect(forwardingRoles({ motion_forwarding_roles: '' })).toEqual([
			'chair',
			'secretary',
		])
		expect(
			forwardingRoles({ motion_forwarding_roles: '["member","chair"]' }),
		).toEqual(['chair', 'member'])
		expect(forwardingRoles({ motion_forwarding_roles: '[]' })).toEqual([])
	})

	it('shows nobody for a stored value the server would refuse', () => {
		expect(forwardingRoles({ motion_forwarding_roles: 'chair' })).toEqual([])
		expect(
			forwardingRoles({ motion_forwarding_roles: '["chair","admin"]' }),
		).toEqual([])
		expect(forwardingRoles({ motion_forwarding_roles: '{"chair":1}' })).toEqual(
			[],
		)
	})

	// Scenario: Admin restricts motion forwarding to chair and secretary
	it('stores chair and secretary when the member is unchecked', () => {
		expect(
			forwardingRolesPayload(
				['chair', 'secretary', 'member'],
				'member',
				false,
			),
		).toEqual({ motion_forwarding_roles: '["chair","secretary"]' })
	})

	// Scenario: Admin permits all members to forward motions
	it('stores all three when the member is checked', () => {
		expect(
			forwardingRolesPayload(['chair', 'secretary'], 'member', true),
		).toEqual({ motion_forwarding_roles: '["chair","secretary","member"]' })
	})

	it('is a list of checkboxes in the Forward motions section', () => {
		const section = read(
			'src',
			'views',
			'settings',
			'MotionForwardingSettings.vue',
		)
		expect(section).toContain('motion-forwarding-settings-roles')
		expect(section).toContain("t('decidiq', 'Who may forward a motion')")
		expect(read('lib', 'Service', 'SettingsService.php')).toContain(
			'MotionForwardingRoles::CONFIG_KEY,',
		)
	})
})

// @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-004-forwarded-motions-are-linked-to-their-source-and-marked-as-forwarded
describe('the forwarding panel on the motion page', () => {
	const answer = {
		canForward: true,
		forwardedTo: [
			{
				bodyId: 'body-2',
				bodyName: 'Commissie Wonen',
				motionId: 'm-2',
				forwardedAt: '2026-12-01T10:00:00+00:00',
			},
			{ bodyId: 'body-3', bodyName: 'Broken', motionId: '' },
		],
		forwardedFrom: null,
		targets: [{ id: 'body-2', name: 'Commissie Wonen' }],
	}

	it('offers the Forward action only when the server grants it', () => {
		expect(readForwardingAnswer(answer).canForward).toBe(true)
		expect(
			readForwardingAnswer({ ...answer, canForward: 'yes' }).canForward,
		).toBe(false)
		expect(readForwardingAnswer(null)).toEqual({
			canForward: false,
			forwardedTo: [],
			forwardedFrom: null,
			targets: [],
		})
	})

	it('drops the targets when the caller may not forward', () => {
		expect(
			readForwardingAnswer({ ...answer, canForward: false }).targets,
		).toEqual([])
	})

	// Scenario: Source motion shows forwarding information
	it('lists where the motion went, skipping entries without a motion', () => {
		expect(readForwardingAnswer(answer).forwardedTo).toEqual([
			answer.forwardedTo[0],
		])
		expect(motionRoute('m-2')).toBe('/motions/m-2')
	})

	// Scenario: Forwarded motion shows its source
	it('names where the motion came from', () => {
		const from = { motionId: 'm-1', bodyId: 'body-1', bodyName: 'Gemeenteraad' }
		expect(readForwardingAnswer({ forwardedFrom: from }).forwardedFrom).toEqual(
			from,
		)
		expect(
			readForwardingAnswer({ forwardedFrom: { bodyId: 'x' } }).forwardedFrom,
		).toBeNull()
	})

	it('reads and writes through the motion routes', () => {
		expect(forwardingPanelPath('m-1')).toBe(
			'/apps/decidiq/api/motions/m-1/forwarding',
		)
		expect(forwardPath('m-1')).toBe('/apps/decidiq/api/motions/m-1/forward')
		const widget = read('src', 'components', 'tabs', 'MotionForwardingTab.vue')
		expect(widget).toContain('v-if="panel.canForward && !formOpen"')
		expect(read('src', 'manifest.json')).toContain(
			'"component": "MotionForwardingTab"',
		)
	})
})

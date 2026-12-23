/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Two scenarios of the decisions leaf other apps mount (DqCaseDecisions):
 * the drafter by display name, and a template's kind deciding the bucket of
 * an admin-added decision type.
 *
 * @spec openspec/specs/decidesk-contract-decision-hub/spec.md
 */

import { describe, expect, it, vi } from 'vitest'
vi.mock('@nextcloud/axios', () => ({ default: { get: vi.fn() } }))
vi.mock('@nextcloud/router', () => ({
	generateUrl: (url) => url,
	generateOcsUrl: (url) => url,
}))

import {
	decisionMetaLine,
	drafterName,
	initialsOf,
} from '../../src/integrations/decisionCard.js'
import { decisionBucket } from '../../src/integrations/decisionLink.js'

describe('decidesk-contract-decision-hub: the decisions leaf', () => {
	it('scenario: DqCaseDecisions names the drafter (no proposer, owned by pieter)', () => {
		const decision = { title: 'Woo-besluit', '@self': { owner: 'pieter' } }
		const drafter = drafterName(decision, { pieter: 'Pieter Jansen' })

		expect(drafter).toBe('Pieter Jansen')
		expect(initialsOf(drafter)).toBe('PJ')
		expect(
			decisionMetaLine(
				{ state: 'Concept', drafter, date: '7 okt' },
				(who, when) => `opgesteld door ${who} op ${when}`,
			),
		).toBe('Concept · opgesteld door Pieter Jansen op 7 okt')
	})

	it('scenario: an added type is grouped by its template (zienswijze, kind advice, lands under Adviezen)', () => {
		const decision = {
			decisionType: 'zienswijze',
			type: 'tpl-zienswijze-aan-de-raad',
		}

		expect(
			decisionBucket(decision, { 'tpl-zienswijze-aan-de-raad': 'advice' }),
		).toBe('advice')
		// Without its template's kind the unknown type would fall to Besluiten.
		expect(decisionBucket(decision, {})).toBe('decisions')
	})
})

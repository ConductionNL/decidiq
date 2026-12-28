/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The amendment-diff scenarios that the word diff itself answers: the motion
 * text from the spec compared with its amendment, a reordered list, and a
 * short text. The diff view renders these segments as they are.
 *
 * @spec openspec/specs/amendment-diff/spec.md
 */

import { describe, expect, it } from 'vitest'
import { diffWords } from '../../src/utils/textDiff.js'

function only (segments, type) {
  return segments.filter((segment) => segment.type === type).map((s) => s.text)
}

describe('amendment diff: the date change from the spec', () => {
	const original =
		'De raad verzoekt het college vóór 1 oktober 2025 te rapporteren'
	const proposed =
		'De raad verzoekt het college vóór 1 juli 2025 te rapporteren'

	it('marks the changed month as removed and added, and nothing else', () => {
		const segments = diffWords(original, proposed)

		expect(only(segments, 'removed')).toEqual(['oktober'])
		expect(only(segments, 'added')).toEqual(['juli'])
		expect(segments[0]).toEqual({
			type: 'equal',
			text: 'De raad verzoekt het college vóór 1',
		})
		expect(segments[segments.length - 1]).toEqual({
			type: 'equal',
			text: '2025 te rapporteren',
		})
	})

	it('keeps both texts recoverable from the segments', () => {
		const segments = diffWords(original, proposed)
		const join = (types) =>
			segments
				.filter((segment) => types.includes(segment.type))
				.map((segment) => segment.text)
				.join(' ')

		expect(join(['equal', 'removed'])).toBe(original)
		expect(join(['equal', 'added'])).toBe(proposed)
	})
})

describe('amendment diff: a reordered list', () => {
	it('moves A as a removal and an insertion and leaves C unchanged', () => {
		const segments = diffWords('A, B, C', 'B, A, C')

		expect(only(segments, 'removed')).toEqual(['A,'])
		expect(only(segments, 'added')).toEqual(['A,'])
		expect(segments[segments.length - 1]).toEqual({
			type: 'equal',
			text: 'C',
		})
		expect(segments.map((segment) => segment.type)).toEqual([
			'removed',
			'equal',
			'added',
			'equal',
		])
	})

	it('does not mark the whole list as changed', () => {
		const segments = diffWords('A, B, C', 'B, A, C')

		expect(only(segments, 'equal')).toEqual(['B,', 'C'])
	})
})

describe('amendment diff: a short text', () => {
	it('returns its segments in one synchronous call', () => {
		const text = 'De raad besluit het budget te verlagen. '.repeat(5).trim()
		const segments = diffWords(text, text.replace('verlagen', 'verhogen'))

		expect(Array.isArray(segments)).toBe(true)
		expect(only(segments, 'removed')).toEqual(['verlagen.'])
		expect(only(segments, 'added')).toEqual(['verhogen.'])
	})
})

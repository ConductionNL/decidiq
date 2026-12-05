// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The Dexie singleton guard reads the version a built chunk embeds, in both
 * shapes Dexie has shipped: the `semVer:"x.y.z"` literal of the production
 * wrapper (<= 4.4.6) and the `semVer:<identifier>` of the 4.4.7 wrapper.
 */
import { createRequire } from 'node:module'
import { describe, expect, it } from 'vitest'

const require = createRequire(import.meta.url)
const { versionsIn } = require('../../scripts/check-single-dexie.js')

describe('check-single-dexie versionsIn', () => {
	it('reads a semVer string literal', () => {
		expect([
			...versionsIn('o={semVer:"4.4.6",version:"4.4.6".split(".")}'),
		]).toEqual(['4.4.6'])
	})

	it('resolves a semVer identifier to its string literal in the chunk', () => {
		const chunk =
			'var bn="4.4.7",gn=String.fromCharCode(65535);r={semVer:bn,version:bn.split(".")}'
		expect([...versionsIn(chunk)]).toEqual(['4.4.7'])
	})

	it('does not take a property assignment of the same name for the variable', () => {
		expect([...versionsIn('x.bn="9.9.9";r={semVer:bn}')]).toEqual([])
	})

	it('reports two different versions when both shapes disagree', () => {
		const chunk = 'a={semVer:"4.4.6"};var q="4.4.7";b={semVer:q}'
		expect([...versionsIn(chunk)].sort()).toEqual(['4.4.6', '4.4.7'])
	})

	it('finds nothing in a chunk without a marker', () => {
		expect(versionsIn('no dexie here').size).toBe(0)
	})
})

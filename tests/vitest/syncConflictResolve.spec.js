// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

import fs from 'node:fs'
import path from 'node:path'
/**
 * The resolve panel's choices: the URL, the body per choice, whether a
 * conflict can still be resolved, and how values are shown.
 *
 * @spec openspec/changes/archive/2026-11-29-notubiz-ibabs-griffie-koppeling/specs/notubiz-ibabs-griffie-koppeling/spec.md#requirement-req-nik-004-conflict-detection-for-simultaneous-edits
 */
import { describe, expect, it } from 'vitest'
import {
	isOpen,
	RESOLUTIONS,
	resolveBody,
	resolveUrl,
	shownValue,
} from '../../src/utils/syncConflictResolve.js'

describe('sync conflict resolution', () => {
	it('posts to the conflict resolve endpoint', () => {
		expect(resolveUrl('c 1')).toBe(
			'/apps/decidiq/api/sync-conflicts/c%201/resolve',
		)
	})

	it('offers exactly the three choices the server takes', () => {
		expect(RESOLUTIONS).toEqual(['local', 'external', 'merged'])
	})

	it('sends local and external without a value, with an optional note', () => {
		expect(resolveBody('local')).toEqual({ resolution: 'local' })
		expect(resolveBody('external', 'ignored', '  Griffie leidend ')).toEqual({
			resolution: 'external',
			note: 'Griffie leidend',
		})
	})

	it('needs a value for a merge', () => {
		expect(resolveBody('merged', '   ')).toBeNull()
		expect(resolveBody('merged', ' Raadszaal ')).toEqual({
			resolution: 'merged',
			mergedValue: 'Raadszaal',
		})
	})

	it('refuses another choice', () => {
		expect(resolveBody('both', 'x')).toBeNull()
	})

	it('is open until resolved', () => {
		expect(isOpen({ status: 'open' })).toBe(true)
		expect(isOpen({})).toBe(true)
		expect(isOpen({ status: 'resolved-external' })).toBe(false)
	})

	it('shows text as is, structures as JSON and empty as a dash', () => {
		expect(shownValue('Burgerzaal')).toBe('Burgerzaal')
		expect(shownValue({ a: 1 })).toBe('{"a":1}')
		expect(shownValue(null)).toBe('–')
		expect(shownValue('')).toBe('–')
	})

	it('wires the panel into the registry and the detail page', () => {
		const root = path.resolve(__dirname, '../..')
		const registry = fs.readFileSync(path.join(root, 'src/registry.js'), 'utf8')
		expect(registry).toContain(
			'SyncConflictResolvePanel: page(SyncConflictResolvePanel)',
		)
		const fragment = JSON.parse(
			fs.readFileSync(
				path.join(root, 'src/manifest.d/sync-conflicts.json'),
				'utf8',
			),
		)
		const detail = fragment.pages.find(
			(page) => page.id === 'SyncConflictDetail',
		)
		expect(detail.route).toBe('/sync-conflicts/:id')
		expect(detail.slots['widget-sync-conflict-resolve']).toBe(
			'SyncConflictResolvePanel',
		)
		const index = fragment.pages.find((page) => page.id === 'SyncConflicts')
		expect(
			index.config.quickFilters.find((filter) => filter.default).filter,
		).toEqual({ status: 'open' })
	})
})

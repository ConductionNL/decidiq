/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A status renders as a word on the Integrations page (admin-settings,
 * REQ-ADM-CONN-003): a connection row whose status is `limited` reads
 * "Limited". The page names the `connectionStatus` formatter for its status
 * column; the formatter is the nextcloud-vue built-in, with decidiq's own
 * formatters laid over it.
 *
 * @spec openspec/specs/admin-settings/spec.md#scenario-a-status-renders-as-a-word
 */

import { BUILT_IN_FORMATTERS } from '@conduction/nextcloud-vue/src/utils/builtInFormatters.js'
import * as fs from 'fs'
import * as path from 'path'
import { describe, expect, it, vi } from 'vitest'
import cellFormatters from '../../src/utils/cellFormatters.js'

// The built-in formatters pull in the library's user autocomplete, whose
// @nextcloud/axios import reads browser storage on load; no request is made.
vi.mock('@nextcloud/axios', () => ({ default: { get: vi.fn() } }))

const fragment = JSON.parse(
	fs.readFileSync(
		path.resolve(__dirname, '../../src/manifest.d/connection-registry.json'),
		'utf8',
	),
)
const page = fragment.pages.find((entry) => entry.id === 'ConnectionRegistry')
const registry = { ...BUILT_IN_FORMATTERS, ...cellFormatters }

describe('a connection status on the Integrations page', () => {
	it('is drawn by the connectionStatus formatter, which reads limited as a word', () => {
		const status = page.config.columns.find((column) => column.key === 'status')
		expect(status.formatter).toBe('connectionStatus')

		expect(registry.connectionStatus('limited')).toBe('Limited')
	})
})

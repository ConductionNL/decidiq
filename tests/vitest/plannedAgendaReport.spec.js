// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026-2027 Conduction B.V.

/**
 * Download report on the long-term agenda: the list's filters go to the
 * report engine as the template's parameters, the file it answers opens, and
 * a refusal is shown.
 *
 * @spec openspec/changes/planned-agenda-report-engine/specs/termijnagenda-register/spec.md
 */
import { describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/l10n', () => ({ translate: (app, text) => `t:${text}` }))
import {
	createPlannedAgendaReportHandlers,
	refusalMessage,
	REPORT_PATH,
	REPORT_TEMPLATE,
	reportRequest,
} from '../../src/utils/plannedAgendaReport.js'

function setup({ post, query = {} } = {}) {
	const file = { size: 3 }
	const deps = {
		post: post || vi.fn(async () => ({ data: file })),
		generateUrl: (path) => `/index.php${path}`,
		open: vi.fn(),
		query: () => query,
		notify: vi.fn(),
	}
	return {
		file,
		deps,
		handler: createPlannedAgendaReportHandlers(deps).downloadPlannedAgendaReport,
	}
}

describe('reportRequest', () => {
	it('sends the list filters as parameters and drops the page keys', () => {
		expect(
			reportRequest({
				owner: 'p1',
				lifecycle: 'planned',
				page: '2',
				_search: 'warmte',
				_order: 'x',
				author: '',
			}),
		).toEqual({
			templateId: REPORT_TEMPLATE,
			format: 'pdf',
			year: new Date().getFullYear(),
			parameters: { owner: 'p1', lifecycle: 'planned' },
		})
	})

	it('always names a period, which the engine requires', () => {
		vi.useFakeTimers()
		vi.setSystemTime(new Date(2028, 5, 1))
		try {
			expect(reportRequest({}).year).toBe(2028)
		} finally {
			vi.useRealTimers()
		}
	})

	it('asks for the format it is given', () => {
		expect(reportRequest({}, 'xlsx').format).toBe('xlsx')
	})
})

describe('downloadPlannedAgendaReport', () => {
	it('renders the template for the active filters and opens the file', async () => {
		const { deps, handler, file } = setup({
			query: { owner: 'p1', parentItem: 'IS NULL' },
		})

		await handler()

		expect(deps.post).toHaveBeenCalledWith(
			`/index.php${REPORT_PATH}`,
			{
				templateId: 'planned-agenda',
				format: 'pdf',
				year: new Date().getFullYear(),
				parameters: { owner: 'p1', parentItem: 'IS NULL' },
			},
			{ responseType: 'blob' },
		)
		expect(deps.open).toHaveBeenCalledWith(file)
		expect(deps.notify).not.toHaveBeenCalled()
	})

	it('shows the engine refusal and opens nothing', async () => {
		const post = vi.fn(async () => {
			throw Object.assign(new Error('422'), {
				response: {
					status: 422,
					data: { message: 'Parameter owner must be a string' },
				},
			})
		})
		const { deps, handler } = setup({ post })

		await handler()

		expect(deps.notify).toHaveBeenCalledWith(
			'error',
			'Parameter owner must be a string',
		)
		expect(deps.open).not.toHaveBeenCalled()
	})
})

describe('refusalMessage', () => {
	it('reads the engine message out of a Blob body', async () => {
		const error = {
			response: {
				data: new Blob([JSON.stringify({ message: 'Parameter owner MUST be of type string.' })]),
			},
		}
		expect(await refusalMessage(error)).toBe('Parameter owner MUST be of type string.')
	})

	it('falls back to a general sentence when the Blob is not JSON', async () => {
		const error = { response: { data: new Blob(['<html>'] ) } }
		expect(await refusalMessage(error)).toBe(
			't:The report could not be made. Try again.',
		)
	})

	it('falls back to a general sentence without a message', async () => {
		expect(await refusalMessage(new Error('network'))).toBe(
			't:The report could not be made. Try again.',
		)
	})
})

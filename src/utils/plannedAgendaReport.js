// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026-2027 Conduction B.V.

/**
 * Download report on the long-term agenda (planned-agenda-report-engine).
 *
 * The page's header action names `downloadPlannedAgendaReport`. The handler
 * asks OpenRegister's report engine to render the shipped template
 * `planned-agenda` as a PDF for the list's active filters, read from the
 * address where CnIndexPage keeps them, and opens the file the engine
 * answers. The engine counts with the reader's rights.
 *
 * The request, the URL builder, the navigation and the messages are passed
 * in, so the module runs under vitest with only the translator mocked.
 *
 * @spec openspec/changes/planned-agenda-report-engine/specs/termijnagenda-register/spec.md
 */

import { translate as t } from '@nextcloud/l10n'
import { filterFromQuery } from './exportBundle.js'

/**
 * The engine's render route, relative to the instance.
 */
export const REPORT_PATH = '/apps/openregister/api/reports/generate'

/**
 * The template decidiq ships in lib/Settings/register.d/141-planned-agenda-report-template.json.
 */
export const REPORT_TEMPLATE = 'planned-agenda'

/**
 * The request body for the engine: the template, the format and the list's
 * filters as the template's parameters.
 *
 * @param {object} query The route query.
 * @param {string} format The file format: pdf, xlsx, ods, csv or html.
 * @return {object} The body.
 * @spec openspec/changes/planned-agenda-report-engine/specs/termijnagenda-register/spec.md
 */
export function reportRequest(query = {}, format = 'pdf') {
	const { filter } = filterFromQuery(query, {})
	// The engine refuses a request without a period, even for a template that filters on none (400).
	return {
		templateId: REPORT_TEMPLATE,
		format,
		year: new Date().getFullYear(),
		parameters: filter,
	}
}

/**
 * The body of an error response. A blob response carries an error body as a Blob too, so that is read as JSON.
 *
 * @param {object} error The request's error.
 * @return {Promise<object|null>} The body, or null when it is not JSON.
 * @spec openspec/changes/planned-agenda-report-engine/specs/termijnagenda-register/spec.md
 */
async function errorBody(error) {
	const body = error?.response?.data
	if (typeof Blob === 'undefined' || !(body instanceof Blob)) {
		return body
	}
	try {
		return JSON.parse(await body.text())
	} catch {
		return null
	}
}

/**
 * The refusal's own sentence, or a general one. The engine names a parameter
 * it refuses; that sentence is shown as it came.
 *
 * @param {object} error The request's error.
 * @return {Promise<string>} What to tell the user.
 * @spec openspec/changes/planned-agenda-report-engine/specs/termijnagenda-register/spec.md
 */
export async function refusalMessage(error) {
	const message = (await errorBody(error))?.message
	if (typeof message === 'string' && message !== '') {
		return message
	}
	return t('decidiq', 'The report could not be made. Try again.')
}

/**
 * Build the Download report header-action handler.
 *
 * @param {object} deps What the handler needs.
 * @param {function(string, object, object): Promise<{data: Blob}>} deps.post Posts JSON and reads a file back.
 * @param {function(string): string} deps.generateUrl Builds an instance URL.
 * @param {function(Blob): void} deps.open Opens the downloaded file.
 * @param {function(): object} deps.query The current route query.
 * @param {function(string, string): void} deps.notify Shows a message: kind `success`, `warning` or `error`.
 * @return {{downloadPlannedAgendaReport: function(): Promise<void>}} The handler, keyed by its manifest name.
 * @spec openspec/changes/planned-agenda-report-engine/specs/termijnagenda-register/spec.md
 */
export function createPlannedAgendaReportHandlers({
	post,
	generateUrl,
	open,
	query,
	notify,
}) {
	return {
		/**
		 * Render the report for the list as filtered and open it.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/planned-agenda-report-engine/specs/termijnagenda-register/spec.md
		 */
		async downloadPlannedAgendaReport() {
			let data
			try {
				;({ data } = await post(
					generateUrl(REPORT_PATH),
					reportRequest(query() || {}),
					{ responseType: 'blob' },
				))
			} catch (error) {
				notify('error', await refusalMessage(error))
				return
			}

			open(data)
		},
	}
}

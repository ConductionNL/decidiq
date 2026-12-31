/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The headers of a read request to a decidiq or OpenRegister route. Without
 * the request token a route that is not CSRF exempt answers 412 (decidiq#3645).
 *
 * @spec openspec/specs/agenda-management/spec.md#requirement-req-amp-001-the-meeting-page-asks-the-server-for-the-callers-meeting-roles
 */

/**
 * Headers for a JSON read request, with the request token.
 *
 * @spec openspec/specs/agenda-management/spec.md#requirement-req-amp-001-the-meeting-page-asks-the-server-for-the-callers-meeting-roles
 *
 * @return {{requesttoken: string|undefined, Accept: string}} The headers.
 */
export function readRequestHeaders() {
	return {
		requesttoken: window.OC?.requestToken,
		Accept: 'application/json',
	}
}

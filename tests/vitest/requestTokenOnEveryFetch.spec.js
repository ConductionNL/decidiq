// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// Every raw fetch() in the frontend sends the request token. Without it a
// route that is not marked as CSRF exempt answers 412, which is how the chair
// of a meeting never saw "Publish agenda" and "Open live meeting" on the
// agenda tab: loadMyRoles() asked GET /api/meetings/{id}/my-roles with no
// `requesttoken` header (decidiq#3645). This vitest cannot mount a `.vue`
// file, so it reads the sources.
//
// @spec openspec/specs/agenda-management/spec.md#requirement-req-amp-001-the-meeting-page-asks-the-server-for-the-callers-meeting-roles

import { readdirSync, readFileSync, statSync } from 'node:fs'
import { join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { describe, expect, it } from 'vitest'

const SRC = fileURLToPath(new URL('../../src', import.meta.url))

// Request builders that put the token in the headers they return, each
// checked below to still do so.
const HELPERS = [
	{
		call: 'jsonRequest(',
		file: 'components/VotingRoundPanel.vue',
		def: 'function jsonRequest(',
	},
	{
		call: 'readRequest(',
		file: 'components/VotingRoundPanel.vue',
		def: 'function readRequest(',
	},
	{
		call: 'jsonHeaders(',
		file: 'components/tabs/jsonRequests.js',
		def: 'function jsonHeaders(',
	},
	{
		call: 'talkHeaders(',
		file: 'components/tabs/MeetingVideoCallTab.vue',
		def: 'function talkHeaders(',
	},
	{
		call: 'apiHeaders(',
		file: 'utils/motionForwarding.js',
		def: 'function apiHeaders(',
	},
	{
		call: 'readRequestHeaders(',
		file: 'utils/requestHeaders.js',
		def: 'function readRequestHeaders(',
	},
]

function sourceFiles(dir) {
	return readdirSync(dir).flatMap((name) => {
		const path = join(dir, name)
		if (statSync(path).isDirectory()) return sourceFiles(path)
		return /\.(vue|js)$/.test(name) ? [path] : []
	})
}

// The text of each fetch( call, up to its closing parenthesis.
function fetchCalls(text) {
	const calls = []
	for (const match of text.matchAll(/\bfetch\(/g)) {
		let depth = 1
		let end = match.index + match[0].length
		while (end < text.length && depth > 0) {
			depth += (text[end] === '(') - (text[end] === ')')
			end++
		}
		const line = text.slice(0, match.index).split('\n').length
		calls.push({
			line,
			text: text.slice(match.index, end),
			before: text.slice(Math.max(0, match.index - 900), match.index),
		})
	}
	return calls
}

describe('the request token on every fetch', () => {
	const files = sourceFiles(SRC)

	it('finds the frontend sources', () => {
		expect(files.length).toBeGreaterThan(50)
	})

	it.each(HELPERS)('$def still sends the token', ({ file, def }) => {
		const text = readFileSync(join(SRC, file), 'utf8')
		const start = text.indexOf(def)
		expect(start, `${def} in ${file}`).toBeGreaterThan(-1)
		expect(text.slice(start, start + 600).toLowerCase()).toContain(
			'requesttoken',
		)
	})

	it('has no fetch() without the request token', () => {
		const missing = []
		for (const path of files) {
			const text = readFileSync(path, 'utf8')
			for (const call of fetchCalls(text)) {
				const withToken = /requesttoken/i.test(call.text)
				const viaHelper = HELPERS.some((helper) =>
					call.text.includes(helper.call),
				)
				const viaOptions =
					/\bopts\b|\boptions\b/.test(call.text)
					&& /requesttoken/i.test(call.before)
				if (!withToken && !viaHelper && !viaOptions) {
					missing.push(`${path.slice(SRC.length + 1)}:${call.line}`)
				}
			}
		}
		expect(missing).toEqual([])
	})

	it('sends the token from loadMyRoles on the agenda tab', () => {
		const text = readFileSync(
			join(SRC, 'components/tabs/MeetingAgendaTab.vue'),
			'utf8',
		)
		const start = text.indexOf('async loadMyRoles()')
		expect(start).toBeGreaterThan(-1)
		const body = text.slice(start, text.indexOf('openItem(row)', start))
		expect(body).toContain('/my-roles')
		expect(body).toContain('readRequestHeaders()')
	})

	it('sends the token from sendSeries on the series tab', () => {
		const text = readFileSync(
			join(SRC, 'components/tabs/MeetingSeriesTab.vue'),
			'utf8',
		)
		const start = text.indexOf('async sendSeries(')
		expect(start).toBeGreaterThan(-1)
		const body = text.slice(start, text.indexOf('async saveStandingAgenda()', start))
		expect(body).toContain('/series')
		expect(body).toContain('putJson(path, body)')
		expect(body).toContain('postJson(path, body)')
		expect(body).not.toMatch(/\bfetch\(/)
	})
})

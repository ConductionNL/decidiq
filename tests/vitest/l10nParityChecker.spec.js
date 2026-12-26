// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The parity checker fails on a required locale that lacks a key and passes
 * when every key is translated, and the real catalogues pass it for Dutch.
 *
 * @spec openspec/specs/l10n-locale-parity/spec.md
 */
import { spawnSync } from 'node:child_process'
import { mkdirSync, mkdtempSync, writeFileSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import { describe, expect, it } from 'vitest'

const here = dirname(fileURLToPath(import.meta.url))
const checker = resolve(here, '../l10n/check-l10n-parity.js')
const repoRoot = resolve(here, '../..')

/**
 * Write a minimal app with an English and a Dutch catalogue and run the checker in it.
 *
 * @param {object} nl The Dutch translations
 * @return {{status: number, output: string}} Exit code and combined output
 */
function runIn(nl) {
	const dir = mkdtempSync(join(tmpdir(), 'parity-'))
	mkdirSync(join(dir, 'l10n', 'source'), { recursive: true })
	writeFileSync(
		join(dir, 'package.json'),
		JSON.stringify({ name: 'parity-fixture' }),
	)
	const en = { Save: 'Save', Cancel: 'Cancel' }
	const register = (translations) =>
		`OC.L10N.register("parity-fixture", ${JSON.stringify(translations)}, "nplurals=2; plural=(n != 1);");`
	writeFileSync(join(dir, 'l10n', 'en.js'), register(en))
	writeFileSync(join(dir, 'l10n', 'nl.js'), register(nl))
	writeFileSync(
		join(dir, 'l10n', 'source', 'en.json'),
		JSON.stringify({ translations: en }),
	)
	writeFileSync(
		join(dir, 'l10n', 'source', 'nl.json'),
		JSON.stringify({ translations: nl }),
	)
	const run = spawnSync('node', [checker], {
		cwd: dir,
		env: { ...process.env, L10N_REQUIRED_LOCALES: 'nl' },
		encoding: 'utf8',
	})
	return { status: run.status, output: `${run.stdout}${run.stderr}` }
}

describe('the l10n parity checker (REQ-LPCG-001)', () => {
	it('fails when a required locale misses a key of the English source', () => {
		const result = runIn({ Save: 'Opslaan' })
		expect(result.status).toBe(1)
		expect(result.output).toContain('Cancel')
	})

	it('passes when the required locale translates every key', () => {
		expect(runIn({ Save: 'Opslaan', Cancel: 'Annuleren' }).status).toBe(0)
	})

	it('passes for the shipped catalogues scoped to Dutch', () => {
		const run = spawnSync('node', [checker], {
			cwd: repoRoot,
			env: { ...process.env, L10N_REQUIRED_LOCALES: 'nl' },
			encoding: 'utf8',
		})
		expect(run.status).toBe(0)
	})
})

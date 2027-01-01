// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * dashboard "Widget i18n": every user-visible string in the dashboard widgets
 * goes through `t('decidiq', '<English source>')`, and none of those sources
 * is Dutch.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-widget-i18n-english-source-keys
 */
import { readdirSync, readFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import { describe, expect, it } from 'vitest'

const dir = resolve(
	dirname(fileURLToPath(import.meta.url)),
	'../../../src/views/dashboard/widgets',
)
const widgets = readdirSync(dir)
	.filter((name) => name.endsWith('.vue'))
	.map((name) => ({ name, source: readFileSync(resolve(dir, name), 'utf8') }))

/** The template block without comments and without `{{ }}` interpolations. */
function bareTemplate(source) {
	const template = /<template>([\s\S]*)<\/template>\s*<script/.exec(source)[1]
	return template.replace(/<!--[\s\S]*?-->/g, '').replace(/\{\{[\s\S]*?\}\}/g, '')
}

/** Every English source string passed to t('decidiq', ...) in a file. */
function sourceStrings(source) {
	return [...source.matchAll(/\bt\(\s*'decidiq'\s*,\s*'((?:[^'\\]|\\.)*)'/g)].map(
		(m) => m[1],
	)
}

const DUTCH =
	/\b(het|een|niet|geen|voor|naar|vergadering|vergaderingen|besluit|besluiten|stemmen|aanmaken|nieuwe)\b/i

describe('dashboard widget i18n', () => {
	it('finds the dashboard widgets', () => {
		expect(widgets.length).toBeGreaterThan(10)
	})

	it.each(widgets.map((w) => [w.name, w.source]))(
		'%s has no raw text in its template',
		(name, source) => {
			const rawText = [...bareTemplate(source).matchAll(/>([^<>]+)</g)]
				.map((m) => m[1].trim())
				.filter((text) => /[A-Za-z]{2}/.test(text))
			expect(rawText).toEqual([])
		},
	)

	it.each(widgets.map((w) => [w.name, w.source]))(
		'%s wraps no string for another app id',
		(name, source) => {
			const foreign = [...source.matchAll(/\bt\(\s*'([^']+)'/g)]
				.map((m) => m[1])
				.filter((app) => app !== 'decidiq')
			expect(foreign).toEqual([])
		},
	)

	it('uses English source strings, none of them Dutch', () => {
		const strings = widgets.flatMap((w) => sourceStrings(w.source))
		expect(strings.length).toBeGreaterThan(20)
		expect(strings.filter((text) => DUTCH.test(text))).toEqual([])
	})
})

/*!
 * SPDX-FileCopyrightText: 2026 Conduction / Decidiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * REQ-THM-001: no hexadecimal, RGB or named colour appears in a component's
 * style, and no `--nldesign-*` token appears outside `src/assets/nl-design.css`
 * and the decisions tab leaf, which renders where that file is not loaded.
 *
 * @spec openspec/specs/nl-design-theming/spec.md#req-thm-001
 */

import * as fs from 'fs'
import * as path from 'path'
import { describe, expect, it } from 'vitest'

const SRC = path.resolve(__dirname, '../../src')
const TOKEN_FILE = path.join(SRC, 'assets', 'nl-design.css')
// The decisions tab is a leaf that renders in other apps' pages, where nl-design.css is never loaded.
const LEAF_FILE = path.join(SRC, 'integrations', 'CnDecisionsTab.vue')

/** Every .vue and .css file under src/, sorted. */
function styleFiles(dir = SRC) {
	const found = []
	for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
		const full = path.join(dir, entry.name)
		if (entry.isDirectory()) found.push(...styleFiles(full))
		else if (/\.(vue|css)$/.test(entry.name)) found.push(full)
	}
	return found.sort()
}

/** The CSS of a file: its style blocks for a .vue file, the whole of a .css file. */
function cssOf(file) {
	const text = fs.readFileSync(file, 'utf8')
	if (file.endsWith('.css')) return text
	return [...text.matchAll(/<style[^>]*>([\s\S]*?)<\/style>/g)]
		.map((m) => m[1])
		.join('\n')
}

/** Style lines that match `pattern`, as "file: line" strings. */
function offenders(pattern, skip = []) {
	const hits = []
	for (const file of styleFiles()) {
		if (skip.includes(file)) continue
		for (const line of cssOf(file).split('\n')) {
			const code = line.replace(/\/\*.*?\*\//g, '')
			if (pattern.test(code)) {
				hits.push(`${path.relative(SRC, file)}: ${line.trim()}`)
			}
		}
	}
	return hits
}

describe('REQ-THM-001 colour rule', () => {
	it('has no hexadecimal colour in any style, var() fallbacks included', () => {
		expect(offenders(/#[0-9a-fA-F]{3,8}\b(?![-\w])/)).toEqual([])
	})

	it('has no rgb(), rgba(), hsl() or hsla() colour in any style', () => {
		expect(offenders(/\b(?:rgba?|hsla?)\(/)).toEqual([])
	})

	it('has no --nldesign-* token outside src/assets/nl-design.css', () => {
		expect(offenders(/--nldesign-/, [TOKEN_FILE, LEAF_FILE])).toEqual([])
	})

	it('lets only the decisions tab leaf set a token itself', () => {
		expect(cssOf(LEAF_FILE)).toContain('--nldesign-component-paragraph-font-size')
	})
})

// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

import { readdirSync, readFileSync, statSync } from 'node:fs'
import { dirname, join, relative, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
// Colour audit (openspec/specs/nl-design-theming, REQ-THM-001): the styles under
// src/ take every colour from Nextcloud variables, so a theme and dark mode
// reach every page.
import { describe, expect, it } from 'vitest'

const SRC = resolve(dirname(fileURLToPath(import.meta.url)), '../../src')
const EXEMPT = join(SRC, 'assets', 'nl-design.css')

function files(dir) {
	return readdirSync(dir).flatMap((name) => {
		const path = join(dir, name)
		if (statSync(path).isDirectory()) return files(path)
		return /\.(vue|css)$/.test(name) && path !== EXEMPT ? [path] : []
	})
}

/** The CSS text of a file: the whole file for .css, the style blocks for .vue. */
function styles(path, text) {
	if (path.endsWith('.css')) return text
	return [...text.matchAll(/<style[^>]*>([\s\S]*?)<\/style>/g)].map((m) => m[1]).join('\n')
}

const COLOUR = /#[0-9a-fA-F]{3,8}\b|\brgba?\(|\bhsla?\(|--nldesign-/

describe('colour audit', () => {
	it('finds no hex, rgb(), hsl() value or --nldesign-* reference outside nl-design.css', () => {
		const found = []
		for (const path of files(SRC)) {
			const css = styles(path, readFileSync(path, 'utf8')).replace(/\/\*[\s\S]*?\*\//g, '')
			css.split('\n').forEach((line) => {
				if (COLOUR.test(line)) found.push(`${relative(SRC, path)}: ${line.trim()}`)
			})
		}
		expect(found).toEqual([])
	})
})

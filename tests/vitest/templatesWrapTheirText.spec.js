/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Every string a template shows is wrapped in `t()` (accessibility-baseline,
 * "Translation wrapper present"): a scan of the text nodes of every Vue
 * template under src/ finds no bare words. A text node here is the text
 * between a closing `>` and the next `<`, with comments and `{{ ... }}`
 * expressions (where the `t()` calls sit) taken out.
 *
 * @spec openspec/specs/accessibility-baseline/spec.md#scenario-translation-wrapper-present
 */

import * as fs from 'fs'
import * as path from 'path'
import { describe, expect, it } from 'vitest'

const SRC = path.join(__dirname, '../../src')

/**
 * Every .vue file under a directory.
 *
 * @param {string} dir The directory.
 * @return {string[]} The file paths.
 */
function vueFiles(dir) {
	return fs.readdirSync(dir, { withFileTypes: true }).flatMap((entry) => {
		const full = path.join(dir, entry.name)
		if (entry.isDirectory()) {
			return vueFiles(full)
		}
		return entry.name.endsWith('.vue') ? [full] : []
	})
}

/**
 * The bare words in the text nodes of a template.
 *
 * @param {string} source The single-file component source.
 * @return {string[]} The text nodes that hold a word of three letters or more.
 */
export function bareTextNodes(source) {
	const template = source.match(/<template>(.*)<\/template>\s*(<script|<style|$)/s)
	if (template === null) {
		return []
	}
	const markup = template[1]
		.replace(/<!--.*?-->/gs, '')
		.replace(/\{\{.*?\}\}/gs, '')
	return [...markup.matchAll(/>([^<>]+)</g)]
		.map((node) => node[1].trim())
		.filter((text) => /[A-Za-zÀ-ÿ]{3,}/.test(text))
}

describe('every template wraps the text it shows', () => {
	it('finds a bare word, and ignores a wrapped one and a comment', () => {
		const sfc =
			"<template><div><p>Hello</p><p>{{ t('decidiq', 'Hello') }}</p><!-- Note --></div></template>\n<script>export default {}</script>"
		expect(bareTextNodes(sfc)).toEqual(['Hello'])
	})

	it('finds no bare text node in any Vue template under src/', () => {
		const files = vueFiles(SRC)
		expect(files.length).toBeGreaterThan(50)

		const bare = files.flatMap((file) =>
			bareTextNodes(fs.readFileSync(file, 'utf8')).map(
				(text) => `${path.relative(SRC, file)}: ${text}`,
			),
		)

		expect(bare).toEqual([])
	})
})

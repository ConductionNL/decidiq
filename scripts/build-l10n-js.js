#!/usr/bin/env node
// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// build-l10n-js.js — generate l10n/<locale>.js and l10n/<locale>.json from
// the source catalogue l10n/source/<locale>.json.
//
// WHY THIS EXISTS
//
//   Nextcloud loads a locale catalogue in TWO formats and neither substitutes
//   for the other:
//
//     l10n/<locale>.json — read server-side by PHP `$l->t()`.
//     l10n/<locale>.js   — an `OC.L10N.register(<appId>, {…}, <pluralForm>)`
//                          call, the ONLY thing the browser ever sees. Raw
//                          JSON is not served from an app directory at all:
//                          `/custom_apps/humaniq/l10n/nl.json` is a 404.
//
//   The pair was hand-maintained, which is exactly the shape of drift the
//   parity guard exists to catch: a key added to the .json and forgotten in
//   the .js renders in English for every browser while every server-rendered
//   string is Dutch, and nothing throws. Deriving the .js removes the chance
//   to forget.
//
//   `npm run check:l10n` still asserts the two carry identical pairs — this
//   script makes that assertion cheap to satisfy rather than replacing it.
//
//   One exception: en.js drops every entry whose translation equals its key
//   (see SOURCE_LOCALE). `t()` falls back to the key, so the browser renders
//   the same text without the identity pairs; en.json stays complete.
//
//   Both are generated from l10n/source/<locale>.json, the one file a human
//   edits. The server's l10n/<locale>.json holds only the BACKEND SLICE: the
//   keys scripts/backend-l10n-keys.js finds in the server tree, minus every
//   entry equal to its own key (PHP's t() and n() fall back to the key). PHP
//   decodes the whole file the first time a request translates one decidiq
//   string, and DecidiqDashboardWidget translates its title on every
//   Dashboard and launchpad render. Decision: FINISH-ORDER.md DECISIONS,
//   29 Nov 2026, "fleet backend l10n catalogue size", option (a); dossiq
//   #8138/#8140, pipelinq #4599, portaliq #3537 and learniq #3107 did the
//   same. Nextcloud lists an app's languages from the *.json files directly in
//   l10n/, so l10n/source/ is never read as a language.
//
// EVERY locale in l10n/source/ is generated, not just en/nl. larpinq ships 37 locale
// catalogues and had .js for none of them, so 35 languages' translations were
// unreachable on top of the two this script was first written for.
//
// pluralForm: taken from the catalogue when it declares one, else the
// language's rule from scripts/l10n-plural-rules.js, which mirrors the
// per-language table @nextcloud/l10n uses in the browser. The old fallback was
// the two-form rule for every language, so Polish, Czech, Russian and the
// other three- and four-form languages carried two-form arrays and the browser
// rendered a BLANK string for e.g. n=5 in Polish (it asks for index 2). The
// rule is written into both the .js (the browser) and the server .json (PHP's
// IL10N reads pluralForm from it).

// Usage:
//   node scripts/build-l10n-js.js            (npm run l10n:build)
//   node scripts/build-l10n-js.js --check    exit 1 if any generated file is stale
//
// Exit codes:
//   0 — every generated file written (or already current, under --check)
//   1 — a catalogue is malformed, or --check found a stale generated file

'use strict'

const {
	libraryEntries,
} = require('@conduction/nextcloud-vue/scripts/library-l10n-entries.js')
const fs = require('fs')
const path = require('path')

const REPO_ROOT = path.resolve(__dirname, '..')

const { pluralFormFor } = require('./l10n-plural-rules.js')
const L10N_DIR = path.join(REPO_ROOT, 'l10n')
const SOURCE_DIR = path.join(L10N_DIR, 'source')

/**
 * The locale the source strings are written in. Its browser catalogue drops
 * every entry whose translation equals its key: `t()` already falls back to
 * the key, so those entries only add bytes to every page (99% of en.js).
 * l10n/source/en.json stays complete for the parity and schema checks.
 */
const SOURCE_LOCALE = 'en'

/**
 * The app id the browser catalogue must register under. Read from
 * appinfo/info.xml rather than hard-coded: this app has already been renamed
 * once (hrmq -> humaniq), and a catalogue registered under the old id is
 * silently ignored by `t()` — every string falls back to its English key with
 * no error anywhere.
 *
 * @return {string} the <id> declared in appinfo/info.xml
 */
function appId() {
	const xml = fs.readFileSync(path.join(REPO_ROOT, 'appinfo', 'info.xml'), 'utf8')
	const match = xml.match(/<id>([^<]+)<\/id>/)
	if (match === null) {
		console.error('appinfo/info.xml declares no <id>')
		process.exit(1)
	}
	return match[1].trim()
}

// @spec PERF-HANDOFF.md (all apps: drop identity entries from the English catalogue at build time)
/**
 * The entries the browser catalogue of one locale carries: for the source
 * locale only those that differ from their key, for every other locale all.
 *
 * @param {string} locale - the locale name
 * @param {object} translations - key -> translation
 * @return {object} key -> translation, as served to the browser
 */
function browserEntries(locale, translations) {
	if (locale !== SOURCE_LOCALE) {
		return translations
	}
	const kept = {}
	for (const key of Object.keys(translations)) {
		if (translations[key] !== key) {
			kept[key] = translations[key]
		}
	}
	return kept
}

/**
 * Whether an entry renders the same as having no entry: a string equal to its
 * key, or a plural `_<singular>_::_<plural>_` whose forms are exactly that
 * singular and plural (PHP's n() falls back to them).
 *
 * @param {string} key - the catalogue key
 * @param {string|string[]} value - its translation
 * @return {boolean} true when dropping the entry changes nothing PHP renders
 */
function isIdentity(key, value) {
	if (typeof value === 'string') {
		return value === key
	}
	const plural = /^_(.*)_::_(.*)_$/s.exec(key)
	return (
		plural !== null
		&& Array.isArray(value)
		&& value.length === 2
		&& value[0] === plural[1]
		&& value[1] === plural[2]
	)
}

/**
 * The entries the server needs from one catalogue: the backend keys only,
 * without the entries that equal their key.
 *
 * @param {object} translations - key -> translation (the source catalogue)
 * @param {Set<string>} backendKeys - the keys the server tree can translate
 * @return {object} key -> translation, as PHP reads it
 */
function backendEntries(translations, backendKeys) {
	const kept = {}
	for (const key of Object.keys(translations)) {
		if (backendKeys.has(key) && !isIdentity(key, translations[key])) {
			kept[key] = translations[key]
		}
	}
	return kept
}

/**
 * Render the server catalogue, in the layout the source uses.
 *
 * @param {object} doc - the source document (its fields other than `translations` are kept)
 * @param {object} translations - key -> translation
 * @return {string} the .json file body
 */
function renderBackendJson(doc, translations) {
	return JSON.stringify({ ...doc, translations }, null, 4) + '\n'
}

/**
 * Render one catalogue as the `OC.L10N.register` call the browser expects.
 *
 * @param {string} id - the app id to register under
 * @param {object} doc - the catalogue to serve: translations and its pluralForm
 * @return {string} the .js file body
 */
function renderJs(id, doc) {
	const translations = doc.translations
	const body = Object.keys(translations)
		.map(
			(key) =>
				`        ${JSON.stringify(key)}: ${JSON.stringify(translations[key])}`,
		)
		.join(',\n')
	return [
		'OC.L10N.register(',
		`    ${JSON.stringify(id)},`,
		'    {',
		body,
		'    },',
		`    ${JSON.stringify(doc.pluralForm || pluralFormFor(SOURCE_LOCALE))}`,
		')',
		'',
	].join('\n')
}

/**
 * The locale names of every l10n/source/<locale>.json; exits 1 when there is none.
 *
 * @return {string[]} the locales, sorted
 */
function localeNames() {
	const locales = (fs.existsSync(SOURCE_DIR) ? fs.readdirSync(SOURCE_DIR) : [])
		// Dotfiles are never locale catalogues. `l10n/.schema-l10n-baseline.json`
		// sits here so prettier ignores it, and without this guard it was read as
		// a locale named `.schema-l10n-baseline` and failed for having no
		// `translations` key.
		.filter((f) => f.endsWith('.json') && !f.startsWith('.'))
		.map((f) => f.slice(0, -5))
		.sort()
	if (locales.length === 0) {
		console.error(
			'l10n/source/ holds no <locale>.json catalogue to generate from',
		)
		process.exit(1)
	}
	return locales
}

/**
 * Parse l10n/source/<locale>.json; exits 1 when it does not parse.
 *
 * @param {string} locale - the locale name
 * @return {object} the parsed JSON
 */
function parseCatalogue(locale) {
	let doc
	try {
		doc = JSON.parse(
			fs.readFileSync(path.join(SOURCE_DIR, `${locale}.json`), 'utf8'),
		)
	} catch (error) {
		console.error(`l10n/source/${locale}.json does not parse: ${error.message}`)
		process.exit(1)
	}
	return doc
}

/**
 * Parse l10n/source/<locale>.json; exits 1 when it does not parse or has no
 * `translations`.
 *
 * @param {string} locale - the locale name
 * @return {object} the parsed catalogue
 */
function readCatalogue(locale) {
	const doc = parseCatalogue(locale)
	if (doc.translations === undefined) {
		console.error(`l10n/source/${locale}.json is missing "translations"`)
		process.exit(1)
	}
	return doc
}

/**
 * A file's text, or null when it does not exist.
 *
 * @param {string} file - absolute path
 * @return {string|null} the contents
 */
function readIfPresent(file) {
	return fs.existsSync(file) ? fs.readFileSync(file, 'utf8') : null
}

// @spec PERF-HANDOFF.md (all apps: drop identity entries from the English catalogue at build time)
/**
 * Write one generated file, or under --check only record it as stale.
 *
 * @param {string} rel - the path under the repository root
 * @param {string} rendered - what the file must hold
 * @param {number} keys - how many entries it carries
 * @param {{check: boolean, stale: string[]}} run - the mode and the stale list
 */
function syncFile(rel, rendered, keys, run) {
	const file = path.join(REPO_ROOT, rel)
	if (readIfPresent(file) === rendered) {
		console.log(`  ✓ ${rel} up to date (${keys} keys)`)
	} else if (run.check) {
		run.stale.push(rel)
	} else {
		fs.writeFileSync(file, rendered)
		console.log(`  ✎ ${rel} written (${keys} keys)`)
	}
}

/**
 * Bring the server slice l10n/<locale>.json in line with the source catalogue.
 *
 * @param {{locale: string, doc: {translations: object}}} source - the locale name and its source catalogue
 * @param {{id: string, check: boolean, stale: string[], literals: Set<string>}} run - the app id, the mode, the stale list and the server tree's literals
 */
function syncServerSlice({ locale, doc }, run) {
	// Per locale, from that locale's own keys: a catalogue can carry a key
	// English lacks, and PHP translates it all the same.
	const backendKeys = new Set(
		run.backend.backendKeys(Object.keys(doc.translations), run.literals),
	)
	const kept = backendEntries(doc.translations, backendKeys)
	syncFile(
		`l10n/${locale}.json`,
		renderBackendJson(doc, kept),
		Object.keys(kept).length,
		run,
	)
}

/**
 * The browser catalogue of a locale: the source's own entries plus the library's.
 *
 * @param {string} locale - the locale name
 * @param {{translations: object}} doc - the source catalogue
 * @return {object} The catalogue the browser is served.
 */
function servedCatalogue(locale, doc) {
	// The library's strings ride in the app's own catalogue, so Nextcloud
	// serves only the reader's language and nothing is bundled. The app wins
	// on a shared key, also where its entry is an identity one that
	// browserEntries drops: in English the app's key is its own text.
	const library = libraryEntries(locale)
	for (const key of Object.keys(doc.translations)) {
		delete library[key]
	}
	return {
		...doc,
		translations: { ...library, ...browserEntries(locale, doc.translations) },
	}
}

/**
 * Bring l10n/<locale>.json (server slice) and l10n/<locale>.js (browser) in
 * line with the source catalogue, or under --check only record them as stale.
 *
 * @param {string} locale - the locale name
 * @param {{id: string, check: boolean, stale: string[], literals: Set<string>}} run - the app id, the mode, the stale list and the server tree's literals
 */
function syncLocale(locale, run) {
	const source = readCatalogue(locale)
	const doc = { ...source, pluralForm: source.pluralForm || pluralFormFor(locale) }
	syncServerSlice({ locale, doc }, run)
	const served = servedCatalogue(locale, doc)
	syncFile(
		`l10n/${locale}.js`,
		renderJs(run.id, served),
		Object.keys(served.translations).length,
		run,
	)
}

/**
 * Generate (or under --check verify) the browser catalogue of every locale.
 */
function main() {
	const backend = require('./backend-l10n-keys.js')
	const run = {
		check: process.argv.includes('--check'),
		id: appId(),
		stale: [],
		backend,
		literals: backend.scan(REPO_ROOT).literals,
	}

	for (const locale of localeNames()) {
		syncLocale(locale, run)
	}

	if (run.stale.length > 0) {
		console.error('')
		console.error(`Stale generated catalogue: ${run.stale.join(', ')}`)
		console.error(
			'Edit l10n/source/<locale>.json only, then run `npm run l10n:build` and commit the result.',
		)
		process.exit(1)
	}
}

if (require.main === module) {
	main()
}

module.exports = {
	backendEntries,
	browserEntries,
	isIdentity,
	renderJs,
	SOURCE_LOCALE,
}

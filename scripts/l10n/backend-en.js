#!/usr/bin/env node
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Writes (or, with --check, verifies) l10n/en.json: the English BACKEND
 * catalogue Nextcloud ships, which is l10n/source/en.json without its identity
 * entries (spec i18n-backend-messages, REQ-I18N-BE-004).
 *
 * Why: Nextcloud reads and json_decodes l10n/en.json on every English
 * OpenRegister request and every Dashboard render (OC\L10N\L10N::load, no
 * cache). The full key list is ~400 KB in which all but a handful of entries
 * map a sentence to itself, which is exactly what IL10N::t() and IL10N::n()
 * return for a key they do not hold. The full list stays the hand-kept source,
 * because the spec requires every fixed refusal sentence and every
 * ErrorMessageTranslationMiddleware::TEMPLATES entry to be an English key.
 * Nextcloud's language scan reads l10n/*.json only, so l10n/source/ is
 * invisible to it.
 *
 * The identity rule is browser-en.js's: a string value equal to its key, or a
 * two-form array under the plural identifier "_<singular>_::_<plural>_".
 * pluralForm and plurals are carried over unchanged.
 *
 * Usage:
 *   node scripts/l10n/backend-en.js           write l10n/en.json
 *   node scripts/l10n/backend-en.js --check   exit 1 when l10n/en.json is stale
 */

const fs = require('fs')
const path = require('path')
const { isIdentityEntry } = require('./browser-en')

const APP_ROOT = path.resolve(__dirname, '..', '..')
const SOURCE = path.join(APP_ROOT, 'l10n', 'source', 'en.json')
const TARGET = path.join(APP_ROOT, 'l10n', 'en.json')

/**
 * The shipped catalogue for a decoded source catalogue.
 *
 * @param {{translations: Record<string, string|string[]>}} source The decoded source.
 * @return {object} The catalogue without identity entries, other members unchanged.
 */
function backendCatalogue(source) {
	const translations = {}
	for (const [key, value] of Object.entries(source.translations ?? {})) {
		if (isIdentityEntry(key, value) === false) {
			translations[key] = value
		}
	}
	return { ...source, translations }
}

/**
 * The text l10n/en.json must hold for the given source text.
 *
 * @param {string} sourceText The contents of l10n/source/en.json.
 * @return {string} The file contents.
 */
function render(sourceText) {
	return JSON.stringify(backendCatalogue(JSON.parse(sourceText)), null, 4) + '\n'
}

if (require.main === module) {
	const expected = render(fs.readFileSync(SOURCE, 'utf8'))
	if (process.argv.includes('--check')) {
		const actual = fs.existsSync(TARGET) ? fs.readFileSync(TARGET, 'utf8') : null
		if (actual !== expected) {
			console.error(
				'l10n/en.json is missing or stale: run `npm run l10n:backend-en` and commit it.',
			)
			process.exit(1)
		}
		console.log('l10n/en.json matches l10n/source/en.json.')
	} else {
		fs.writeFileSync(TARGET, expected)
		console.log(`Wrote l10n/en.json (${Buffer.byteLength(expected)} bytes).`)
	}
}

module.exports = { backendCatalogue, render }

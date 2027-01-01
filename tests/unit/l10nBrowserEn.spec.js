/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * l10n/en.mjs is the catalogue an English reader's browser loads (Nextcloud
 * prefers <file>.mjs over <file>.js): en.js without its identity entries.
 */

const fs = require('fs')
const path = require('path')
const vm = require('vm')
const {
	isIdentityEntry,
	browserEntries,
	render,
} = require('../../scripts/l10n/browser-en.js')

function register(file) {
	let captured = null
	vm.runInNewContext(fs.readFileSync(file, 'utf8'), {
		OC: {
			L10N: {
				register: (app, translations, plural) => {
					captured = { app, translations, plural }
				},
			},
		},
	})
	return captured
}

describe('l10n/en.mjs browser catalogue', () => {
	it('treats a key that maps to itself as identity', () => {
		expect(isIdentityEntry('Save', 'Save')).toBe(true)
		expect(isIdentityEntry('Storage type', 'Backend')).toBe(false)
	})

	it('treats a plural whose forms are its own source strings as identity', () => {
		expect(
			isIdentityEntry('_%n object_::_%n objects_', [
				'%n object',
				'%n objects',
			]),
		).toBe(true)
		expect(
			isIdentityEntry('_%n object_::_%n objects_', ['%n item', '%n items']),
		).toBe(false)
		expect(isIdentityEntry('%n object', ['%n object', '%n objects'])).toBe(false)
		expect(isIdentityEntry('_a_::_b_', ['a'])).toBe(false)
	})

	it('keeps only the entries that render differently from their key', () => {
		expect(browserEntries({ A: 'A', B: 'C', '_x_::_xs_': ['x', 'xs'] })).toEqual(
			{ B: 'C' },
		)
	})

	it('is committed and matches en.js', () => {
		const file = path.join(__dirname, '../../l10n/en.mjs')
		expect(fs.readFileSync(file, 'utf8')).toBe(render())
	})

	it('renders every en.js key the same as en.js does', () => {
		const full = register(path.join(__dirname, '../../l10n/en.js'))
		const slim = register(path.join(__dirname, '../../l10n/en.mjs'))
		expect(slim.app).toBe('openregister')
		expect(slim.plural).toBe(full.plural)
		for (const [key, value] of Object.entries(full.translations)) {
			const rendered = key in slim.translations ? slim.translations[key] : null
			if (rendered === null) {
				expect(isIdentityEntry(key, value)).toBe(true)
			} else {
				expect(rendered).toEqual(value)
			}
		}
	})
})

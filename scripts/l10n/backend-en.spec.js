/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

const fs = require('fs')
const path = require('path')
const { backendCatalogue, render } = require('./backend-en')

describe('backend-en', () => {
	const source = {
		translations: {
			'Object not found': 'Object not found',
			in_progress: 'in progress',
			'_%n record_::_%n records_': ['%n record', '%n records'],
			'_%n row_::_%n rows_': ['%n line', '%n lines'],
			'Party "%s" cannot be its own parent':
				'Party "%s" cannot be its own parent',
		},
		pluralForm: 'nplurals=2; plural=(n != 1);',
		plurals: { '{count} email': ['{count} email', '{count} emails'] },
	}

	it('keeps only the entries English renders differently', () => {
		expect(backendCatalogue(source).translations).toEqual({
			in_progress: 'in progress',
			'_%n row_::_%n rows_': ['%n line', '%n lines'],
		})
	})

	it('carries pluralForm and plurals over unchanged', () => {
		const out = backendCatalogue(source)
		expect(out.pluralForm).toBe(source.pluralForm)
		expect(out.plurals).toEqual(source.plurals)
	})

	it('renders four-space JSON with a trailing newline', () => {
		const text = render(JSON.stringify(source))
		expect(text.endsWith('}\n')).toBe(true)
		expect(JSON.parse(text)).toEqual(backendCatalogue(source))
	})

	it('the shipped l10n/en.json is the source without identities', () => {
		const root = path.resolve(__dirname, '..', '..')
		const expected = render(
			fs.readFileSync(path.join(root, 'l10n', 'source', 'en.json'), 'utf8'),
		)
		expect(fs.readFileSync(path.join(root, 'l10n', 'en.json'), 'utf8')).toBe(
			expected,
		)
	})
})

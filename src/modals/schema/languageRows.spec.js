/*!
 * The editable rows for texts per language: validation messages and names.
 *
 * @spec openspec/specs/schema-validation-messages/spec.md#requirement-a-property-may-declare-its-own-validation-messages
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import {
	assignOrRemove,
	messageRowsFrom,
	messagesFromRows,
	titlesFromRows,
} from './languageRows.js'

describe('messageRowsFrom', () => {
	it('gives one row for a single string and one per language for a map', () => {
		expect(
			messageRowsFrom({
				pattern: 'Alleen cijfers',
				minLength: { nl: 'Te kort', en: 'Too short', de: 5 },
			}),
		).toEqual([
			{ keyword: 'pattern', language: '', message: 'Alleen cijfers' },
			{ keyword: 'minLength', language: 'nl', message: 'Te kort' },
			{ keyword: 'minLength', language: 'en', message: 'Too short' },
			{ keyword: 'minLength', language: 'de', message: '' },
		])
	})

	it('gives no rows for nothing, an array or a message of another shape', () => {
		expect(messageRowsFrom(undefined)).toEqual([])
		expect(messageRowsFrom(['x'])).toEqual([])
		expect(messageRowsFrom({ pattern: ['x'], format: null })).toEqual([])
	})
})

describe('messagesFromRows', () => {
	it('writes a map for keywords with languages and a string otherwise', () => {
		expect(
			messagesFromRows([
				{ keyword: 'pattern', language: ' nl ', message: ' Fout ' },
				{ keyword: 'pattern', language: 'en', message: 'Wrong' },
				{ keyword: 'minLength', language: '', message: 'Te kort' },
				{ keyword: '', language: 'nl', message: 'zonder sleutel' },
				{ keyword: 'maxLength', language: 'nl', message: '   ' },
			]),
		).toEqual({ pattern: { nl: 'Fout', en: 'Wrong' }, minLength: 'Te kort' })
	})

	it('prefers the languages over a plain row of the same keyword', () => {
		expect(
			messagesFromRows([
				{ keyword: 'pattern', language: '', message: 'Plain' },
				{ keyword: 'pattern', language: 'nl', message: 'NL' },
			]),
		).toEqual({ pattern: { nl: 'NL' } })
	})

	it('gives null when no message is left', () => {
		expect(messagesFromRows([])).toBeNull()
		expect(messagesFromRows([{ keyword: 7, message: 'x' }])).toBeNull()
	})
})

describe('titlesFromRows', () => {
	it('keeps trimmed rows that have a language and a name', () => {
		expect(
			titlesFromRows([
				{ language: ' en ', name: ' Age ' },
				{ language: 'de', name: '' },
				{ language: '', name: 'Leeftijd' },
			]),
		).toEqual({ en: 'Age' })
		expect(titlesFromRows([{ language: 'de', name: ' ' }])).toBeNull()
	})
})

describe('assignOrRemove', () => {
	it('sets a value and removes the key for null', () => {
		const property = { titles: { nl: 'Oud' } }
		assignOrRemove(property, 'titles', { nl: 'Nieuw' })
		expect(property).toEqual({ titles: { nl: 'Nieuw' } })
		assignOrRemove(property, 'titles', null)
		expect(property).toEqual({})
	})
})

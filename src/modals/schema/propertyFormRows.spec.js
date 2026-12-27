/**
 * The conversions between stored validation messages and names per language
 * and the editable rows of the schema property form.
 *
 * @spec openspec/specs/schema-validation-messages/spec.md#requirement-a-property-may-declare-its-own-validation-messages
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */
import {
	errorMessagesOf,
	isPlainObject,
	messageRowsOf,
	titlesOf,
} from './propertyFormRows.js'

describe('propertyFormRows messages', () => {
	it('gives one row per language and one row without a language for a single string', () => {
		expect(
			messageRowsOf({
				pattern: { nl: 'Alleen cijfers', en: 7 },
				required: 'Fill it in',
				format: null,
			}),
		).toEqual([
			{ keyword: 'pattern', language: 'nl', message: 'Alleen cijfers' },
			{ keyword: 'pattern', language: 'en', message: '' },
			{ keyword: 'required', language: '', message: 'Fill it in' },
		])
	})

	it('gives no rows for messages that are not an object', () => {
		expect(messageRowsOf(undefined)).toEqual([])
		expect(messageRowsOf(['x'])).toEqual([])
		expect(messageRowsOf('x')).toEqual([])
	})

	it('stores languages as a map and a lone row without a language as a string', () => {
		expect(
			errorMessagesOf([
				{
					keyword: 'pattern',
					language: ' nl ',
					message: ' Alleen cijfers ',
				},
				{
					keyword: 'pattern',
					language: '',
					message: 'ignored beside languages',
				},
				{ keyword: 'required', language: '', message: 'Fill it in' },
				{ keyword: '', language: 'nl', message: 'no keyword' },
				{ keyword: 'minLength', language: 'nl', message: '   ' },
				{ keyword: 3, language: 'nl', message: 'keyword is no string' },
			]),
		).toEqual({ pattern: { nl: 'Alleen cijfers' }, required: 'Fill it in' })
	})

	it('answers null when no message is left', () => {
		expect(errorMessagesOf([])).toBeNull()
		expect(
			errorMessagesOf([{ keyword: 'pattern', language: 'nl', message: '' }]),
		).toBeNull()
	})

	it('reads messages back into the same rows', () => {
		const messages = {
			pattern: { nl: 'Alleen cijfers', en: 'Digits only' },
			required: 'Fill it in',
		}
		expect(errorMessagesOf(messageRowsOf(messages))).toEqual(messages)
	})
})

describe('propertyFormRows titles', () => {
	it('keeps trimmed rows that have both a language and a name', () => {
		expect(
			titlesOf([
				{ language: ' nl ', name: ' Naam ' },
				{ language: 'en', name: '' },
				{ language: '', name: 'No language' },
				{},
			]),
		).toEqual({ nl: 'Naam' })
	})

	it('answers null when no name is left', () => {
		expect(titlesOf([{ language: 'nl', name: ' ' }])).toBeNull()
	})
})

describe('propertyFormRows isPlainObject', () => {
	it('accepts objects only', () => {
		expect(isPlainObject({})).toBe(true)
		expect(isPlainObject([])).toBe(false)
		expect(isPlainObject(null)).toBe(false)
		expect(isPlainObject('x')).toBe(false)
	})
})

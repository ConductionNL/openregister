/**
 * The schema property editor's form definition: the stored property over the
 * form defaults, and the fields a type change resets.
 *
 * @spec exclude Client-side schema property form handling.
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */
import { mergePropertyDefinition, typeChangeResets } from './propertyDefinition.js'

const DEFAULTS = {
	type: 'string',
	title: '',
	minimum: 5,
	objectConfiguration: { handling: 'related-object', queryParams: '' },
	fileConfiguration: { maxSize: 10 },
	items: {
		type: 'string',
		objectConfiguration: { handling: 'related-object', queryParams: '' },
	},
}

describe('mergePropertyDefinition', () => {
	it('lays the stored property over the defaults with 0 for missing numbers', () => {
		const merged = mergePropertyDefinition(DEFAULTS, {
			type: 'integer',
			title: 'Leeftijd',
			maximum: 120,
		})
		expect(merged).toMatchObject({
			type: 'integer',
			title: 'Leeftijd',
			order: 0,
			minLength: 0,
			maxLength: 0,
			minimum: 0,
			maximum: 120,
			multipleOf: 0,
			minItems: 0,
			maxItems: 0,
			oneOf: [],
		})
		expect(merged.objectConfiguration).toEqual({
			handling: 'related-object',
			queryParams: '',
		})
		expect(merged.fileConfiguration).toEqual({ maxSize: 10 })
		expect(merged.items).toEqual(DEFAULTS.items)
	})

	it('keeps stored nested configurations and their query params', () => {
		const merged = mergePropertyDefinition(DEFAULTS, {
			oneOf: [{ type: 'string' }],
			objectConfiguration: { handling: 'nested-object', queryParams: 'a=1' },
			fileConfiguration: { allowedTypes: ['image/png'] },
			items: {
				type: 'object',
				objectConfiguration: { queryParams: 'b=2' },
			},
		})
		expect(merged.oneOf).toEqual([{ type: 'string' }])
		expect(merged.objectConfiguration).toEqual({
			handling: 'nested-object',
			queryParams: 'a=1',
		})
		expect(merged.fileConfiguration).toEqual({
			maxSize: 10,
			allowedTypes: ['image/png'],
		})
		expect(merged.items).toEqual({
			type: 'object',
			objectConfiguration: { handling: 'related-object', queryParams: 'b=2' },
		})
	})

	it('does not change the defaults', () => {
		const before = JSON.stringify(DEFAULTS)
		mergePropertyDefinition(DEFAULTS, { objectConfiguration: { x: 1 } })
		expect(JSON.stringify(DEFAULTS)).toBe(before)
	})
})

describe('typeChangeResets', () => {
	it('resets nothing when the type stays', () => {
		expect(typeChangeResets('string', 'string')).toEqual({})
	})

	it('gives a boolean a boolean default and the others a string again', () => {
		expect(typeChangeResets('boolean', 'string')).toEqual({
			default: false,
			minItems: 0,
			maxItems: 0,
		})
		expect(typeChangeResets('string', 'boolean')).toEqual({
			default: '',
			minItems: 0,
			maxItems: 0,
		})
	})

	it('resets the number bounds when the type becomes integer', () => {
		expect(typeChangeResets('integer', 'number')).toEqual({
			minimum: 0,
			maximum: 0,
			multipleOf: 0,
			exclusiveMin: 0,
			exclusiveMax: 0,
			minItems: 0,
			maxItems: 0,
		})
	})

	it('keeps the array bounds when the type becomes array', () => {
		expect(typeChangeResets('array', 'string')).toEqual({})
	})
})

/*!
 * The object-handling select of the schema property editor.
 *
 * @spec exclude Client-side schema property form handling.
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import { objectHandlingSelect } from './objectHandling.js'

describe('objectHandlingSelect', () => {
	it('offers the four handlings in order, each with a label and a description', () => {
		const select = objectHandlingSelect()
		expect(select.inputLabel).toBe('Object Handling')
		expect(select.multiple).toBe(false)
		expect(select.options.map((choice) => choice.value)).toEqual([
			'nested-object',
			'nested-schema',
			'related-schema',
			'uri',
		])
		expect(select.options[0]).toEqual({
			value: 'nested-object',
			label: 'Nested object',
			description: 'Store the data inside the parent object',
		})
		for (const choice of select.options) {
			expect(choice.label).not.toBe('')
			expect(choice.description).not.toBe('')
		}
		expect(select.reduce({ value: 'uri' })).toBe('uri')
		expect(select.getOptionLabel({ value: 'uri' })).toBe('uri')
		expect(select.getOptionLabel({})).toBe('')
	})
})

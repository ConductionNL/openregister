/*!
 * Select data of the schema property editor.
 *
 * @spec exclude Client-side schema property form handling.
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import { inversedBySelect, MIME_TYPES } from './propertySelects.js'

describe('MIME_TYPES', () => {
	it('lists the allowed types once each and cannot be changed', () => {
		expect(MIME_TYPES).toContain('application/pdf')
		expect(new Set(MIME_TYPES).size).toBe(MIME_TYPES.length)
		expect(Object.isFrozen(MIME_TYPES)).toBe(true)
	})
})

describe('inversedBySelect', () => {
	it('is disabled without a schema or without properties', () => {
		for (const schema of [null, undefined, {}]) {
			expect(inversedBySelect(schema)).toEqual({
				inputLabel: 'Select Property',
				multiple: false,
				options: [],
				disabled: true,
			})
		}
	})

	it('offers every property with its title and description', () => {
		const select = inversedBySelect({
			properties: {
				owner: { title: 'Eigenaar', description: 'Wie het bezit' },
				parent: { title: 'Ouder' },
				code: {},
			},
		})
		expect(select.disabled).toBe(false)
		expect(select.options).toEqual([
			{ value: 'owner', label: 'Eigenaar', title: 'Wie het bezit' },
			{ value: 'parent', label: 'Ouder', title: 'Ouder' },
			{ value: 'code', label: 'code', title: 'code' },
		])
		expect(select.reduce({ value: 'owner' })).toBe('owner')
		expect(select.getOptionLabel({ value: 'code' })).toBe('code')
		expect(select.getOptionLabel({})).toBe('')
	})
})

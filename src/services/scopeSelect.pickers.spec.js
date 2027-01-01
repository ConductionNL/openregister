/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import {
	registerSelect,
	schemaPicker,
	schemaSelect,
	scopeOption,
} from './scopeSelect.js'

describe('scopeOption', () => {
	it('is null while nothing is selected', () => {
		expect(scopeOption(null, 'register')).toBeNull()
		expect(scopeOption(undefined, 'schema')).toBeNull()
	})

	it('carries the item under the given key', () => {
		const item = { id: 7, title: 'Zaken' }
		expect(scopeOption(item, 'register')).toEqual({
			value: 7,
			label: 'Zaken',
			title: 'Zaken',
			register: item,
		})
	})
})

describe('registerSelect', () => {
	const registers = [
		{ id: 1, title: 'A' },
		{ id: 2, title: 'B' },
	]

	it('makes one option per register and reduces to the register itself', () => {
		const bag = registerSelect(registers)
		expect(bag.options.map((option) => option.value)).toEqual([1, 2])
		expect(bag.reduce(bag.options[1])).toBe(registers[1])
		expect(bag.label).toBe('title')
	})

	it.each([
		[{ title: 'T', register: { title: 'R' }, label: 'L' }, 'T'],
		[{ register: { title: 'R' }, label: 'L' }, 'R'],
		[{ label: 'L' }, 'L'],
		[{}, ''],
	])('labels option %j as %j', (option, expected) => {
		expect(registerSelect(registers).getOptionLabel(option)).toBe(expected)
	})
})

describe('schemaSelect', () => {
	const schemas = [
		{ id: 1, title: 'One' },
		{ id: 2, title: 'Two' },
		{ id: 3, title: 'Three' },
	]

	it('offers nothing while no register is selected', () => {
		expect(schemaSelect(null, schemas)).toEqual({ options: [] })
	})

	it('offers only the schemas of the selected register', () => {
		const bag = schemaSelect({ schemas: [{ id: 3 }, { id: 1 }] }, schemas)
		expect(bag.options.map((option) => option.value)).toEqual([1, 3])
		expect(bag.reduce(bag.options[0])).toBe(schemas[0])
	})

	it('offers an empty list for a register without schemas', () => {
		expect(schemaSelect({ schemas: [] }, schemas).options).toEqual([])
	})
})

describe('schemaPicker', () => {
	it('keys every option on its schema', () => {
		const schemas = [{ id: 5, title: 'Five' }]
		const bag = schemaPicker(schemas)
		expect(bag.options[0].schema).toBe(schemas[0])
		expect(bag.getOptionLabel(bag.options[0])).toBe('Five')
	})
})

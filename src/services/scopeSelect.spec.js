/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The register and schema pickers the list sidebars share.
 *
 * @spec exclude Unit test of client-side picker options.
 */

import {
	registerSelect,
	schemaPicker,
	schemaSelect,
	scopeOption,
} from './scopeSelect.js'

const zaak = { id: 1, title: 'Zaak' }
const besluit = { id: 2, title: 'Besluit' }
const melding = { id: 3, title: 'Melding' }

describe('scopeSelect', () => {
	it('offers no option for an item that is not selected', () => {
		expect(scopeOption(null, 'register')).toBeNull()
		expect(scopeOption(undefined, 'schema')).toBeNull()
	})

	it('carries the id as value, the title as label and the item under its key', () => {
		expect(scopeOption(zaak, 'schema')).toEqual({
			value: 1,
			label: 'Zaak',
			title: 'Zaak',
			schema: zaak,
		})
	})

	it('builds a register picker whose chosen value is the register itself', () => {
		const bag = registerSelect([zaak, besluit])

		expect(bag.options.map((option) => option.register)).toEqual([zaak, besluit])
		expect(bag.reduce(bag.options[1])).toBe(besluit)
		expect(bag.label).toBe('title')
	})

	it('labels an option by its title, else its item title, else its label, else nothing', () => {
		const { getOptionLabel } = registerSelect([])

		expect(
			getOptionLabel({
				title: 'Own',
				register: { title: 'Item' },
				label: 'L',
			}),
		).toBe('Own')
		expect(getOptionLabel({ register: { title: 'Item' }, label: 'L' })).toBe(
			'Item',
		)
		expect(getOptionLabel({ label: 'L' })).toBe('L')
		expect(getOptionLabel({})).toBe('')
	})

	it('offers no schema while no register is selected', () => {
		expect(schemaSelect(null, [zaak, besluit])).toEqual({ options: [] })
	})

	it('offers only the schemas of the selected register', () => {
		const register = { id: 9, schemas: [{ id: 1 }, { id: 3 }] }

		const bag = schemaSelect(register, [zaak, besluit, melding])

		expect(bag.options.map((option) => option.schema)).toEqual([zaak, melding])
		expect(bag.reduce(bag.options[0])).toBe(zaak)
	})

	it('builds a schema picker over any list of schemas', () => {
		const bag = schemaPicker([besluit])

		expect(bag.options).toEqual([
			{ value: 2, label: 'Besluit', title: 'Besluit', schema: besluit },
		])
		expect(bag.getOptionLabel(bag.options[0])).toBe('Besluit')
	})
})

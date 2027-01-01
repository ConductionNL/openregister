/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { scopePickers } from './scopePickers.js'

const mockStores = {
	registerStore: { registerList: [], registerItem: null },
	schemaStore: { schemaList: [], schemaItem: null },
}

jest.mock('../store/store.js', () => ({
	get registerStore() {
		return mockStores.registerStore
	},
	get schemaStore() {
		return mockStores.schemaStore
	},
}))

const c = scopePickers.computed

describe('scopePickers', () => {
	beforeEach(() => {
		mockStores.registerStore = {
			registerList: [{ id: 1, title: 'R1', schemas: [{ id: 10 }] }],
			registerItem: null,
		}
		mockStores.schemaStore = {
			schemaList: [
				{ id: 10, title: 'S10' },
				{ id: 11, title: 'S11' },
			],
			schemaItem: null,
		}
	})

	it('builds the register options from the store list', () => {
		expect(c.registerOptions().options.map((option) => option.value)).toEqual([
			1,
		])
	})

	it('offers no schemas until a register is picked, then only its own', () => {
		expect(c.schemaOptions().options).toEqual([])
		mockStores.registerStore.registerItem =
			mockStores.registerStore.registerList[0]
		expect(c.schemaOptions().options.map((option) => option.value)).toEqual([10])
	})

	it('resolves the selected register and schema, or null', () => {
		expect(c.selectedRegisterValue()).toBeNull()
		expect(c.selectedSchemaValue()).toBeNull()
		mockStores.registerStore.registerItem =
			mockStores.registerStore.registerList[0]
		mockStores.schemaStore.schemaItem = mockStores.schemaStore.schemaList[1]
		expect(c.selectedRegisterValue().value).toBe(1)
		expect(c.selectedSchemaValue().label).toBe('S11')
	})

	it('reports whether a register is picked', () => {
		expect(c.hasRegister()).toBe(false)
		mockStores.registerStore.registerItem = { id: 1 }
		expect(c.hasRegister()).toBe(true)
	})
})

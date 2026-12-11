/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */
jest.mock('../../store/store.js', () => ({ dashboardStore: { registers: [] }, registerStore: { getRegisterItem: null, registerList: [] } }))

const { findBootRegister, isNumericId } = require('./activeRegister.js')
const { registerStore } = jest.requireMock('../../store/store.js')

describe('isNumericId', () => {
	it.each([[7], ['7'], ['42'], [1001]])('takes %p as a database id', (value) => {
		expect(isNumericId(value)).toBe(true)
	})

	it.each([['zaken'], ['0'], [0], ['07'], ['7a'], ['9c1f2c4e-3b5a-4d6e-8f70-112233445566'], [''], [null], [undefined]])('does not take %p as a database id', (value) => {
		expect(isNumericId(value)).toBe(false)
	})
})

describe('findBootRegister', () => {
	beforeEach(() => {
		registerStore.getRegisterItem = null
		registerStore.registerList = [{ id: 4, slug: 'zaken', title: 'Zaken', schemas: [] }]
	})

	it('finds the route\'s register in the boot list, marked provisional', () => {
		expect(findBootRegister({ params: { id: '4' } })).toEqual({ id: 4, slug: 'zaken', title: 'Zaken', schemas: [], provisional: true })
	})

	it('prefers the register store\'s item and resolves a slug', () => {
		registerStore.getRegisterItem = { id: 'zaken' }
		expect(findBootRegister({ params: { id: '9' } })?.id).toBe(4)
	})

	it('finds nothing without an id or outside the list, and leaves the list entry as it is', () => {
		expect(findBootRegister({ params: {} })).toBeUndefined()
		expect(findBootRegister({ params: { id: '9' } })).toBeUndefined()
		findBootRegister({ params: { id: '4' } })
		expect(registerStore.registerList[0].provisional).toBeUndefined()
	})
})

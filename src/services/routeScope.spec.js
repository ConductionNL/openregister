/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Selecting the register and schema a route names, once the store lists have
 * loaded: no wait without ids, a retry every 200 ms while a list is empty, and
 * at most ten retries.
 *
 * @spec exclude Unit test of client-side route-query to store plumbing.
 */

import { applyRouteScope } from './routeScope.js'

jest.mock('../store/store.js', () => ({
	registerStore: { registerList: [], setRegisterItem: jest.fn() },
	schemaStore: { schemaList: [], setSchemaItem: jest.fn() },
}))

const { registerStore, schemaStore } = require('../store/store.js')

beforeEach(() => {
	jest.useFakeTimers()
	registerStore.registerList = []
	schemaStore.schemaList = []
	registerStore.setRegisterItem.mockClear()
	schemaStore.setSchemaItem.mockClear()
})

afterEach(() => {
	jest.useRealTimers()
})

describe('applyRouteScope', () => {
	it('is ready at once when the route names neither a register nor a schema', () => {
		const onReady = jest.fn()

		applyRouteScope({}, onReady)

		expect(onReady).toHaveBeenCalledTimes(1)
		expect(registerStore.setRegisterItem).not.toHaveBeenCalled()
	})

	it('selects the register and schema the route names, comparing ids as text', () => {
		const register = { id: 4, title: 'Zaken' }
		const schema = { id: 8, title: 'Zaak' }
		registerStore.registerList = [{ id: 1 }, register]
		schemaStore.schemaList = [schema]
		const onReady = jest.fn()

		applyRouteScope({ register: '4', schema: '8' }, onReady)

		expect(registerStore.setRegisterItem).toHaveBeenCalledWith(register)
		expect(schemaStore.setSchemaItem).toHaveBeenCalledWith(schema)
		expect(onReady).toHaveBeenCalledTimes(1)
	})

	it('is settled without a selection when the list loaded but lacks the id', () => {
		registerStore.registerList = [{ id: 1 }]
		const onReady = jest.fn()

		applyRouteScope({ register: '99' }, onReady)

		expect(registerStore.setRegisterItem).not.toHaveBeenCalled()
		expect(onReady).toHaveBeenCalledTimes(1)
	})

	it('waits 200 ms and tries again while a list has not loaded', () => {
		const onReady = jest.fn()

		applyRouteScope({ register: '4' }, onReady)
		expect(onReady).not.toHaveBeenCalled()

		jest.advanceTimersByTime(199)
		expect(onReady).not.toHaveBeenCalled()

		registerStore.registerList = [{ id: 4 }]
		jest.advanceTimersByTime(1)

		expect(registerStore.setRegisterItem).toHaveBeenCalledWith({ id: 4 })
		expect(onReady).toHaveBeenCalledTimes(1)
	})

	it('gives up after ten retries and never calls onReady', () => {
		const onReady = jest.fn()
		const spy = jest.spyOn(global, 'setTimeout')

		applyRouteScope({ schema: '8' }, onReady)
		jest.advanceTimersByTime(200 * 20)

		expect(spy).toHaveBeenCalledTimes(10)
		expect(onReady).not.toHaveBeenCalled()
		spy.mockRestore()
	})
})

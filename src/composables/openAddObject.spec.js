import {
	navigationStore,
	objectStore,
	registerStore,
	schemaStore,
} from '../store/store.js'
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */
import { openAddObjectModal } from './openAddObject.js'

jest.mock('../store/store.js', () => ({
	navigationStore: { setModal: jest.fn() },
	objectStore: { setObjectItem: jest.fn() },
	registerStore: { registerItem: null, setRegisterItem: jest.fn() },
	schemaStore: { schemaItem: null, setSchemaItem: jest.fn() },
}))

describe('openAddObjectModal', () => {
	beforeEach(() => {
		jest.clearAllMocks()
		registerStore.registerItem = null
		schemaStore.schemaItem = null
	})

	it('clears the current object and opens the object dialog', () => {
		openAddObjectModal()
		expect(objectStore.setObjectItem).toHaveBeenCalledWith(null)
		expect(navigationStore.setModal).toHaveBeenCalledWith('viewObject')
		expect(registerStore.setRegisterItem).not.toHaveBeenCalled()
		expect(schemaStore.setSchemaItem).not.toHaveBeenCalled()
	})

	it('re-sets the current register and schema so the new object lands there', () => {
		registerStore.registerItem = { id: 1 }
		schemaStore.schemaItem = { id: 7 }
		openAddObjectModal()
		expect(registerStore.setRegisterItem).toHaveBeenCalledWith({ id: 1 })
		expect(schemaStore.setSchemaItem).toHaveBeenCalledWith({ id: 7 })
	})
})

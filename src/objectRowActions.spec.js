/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/declarative-pages-own-gap-1/specs/openregister-app-manifest/spec.md
 */

import { lockObject, objectAddress, unlockObject } from './objectRowActions.js'

const mockObjectStore = {
	setObjectItem: jest.fn(),
	unlockObject: jest.fn(),
	registerObjectType: jest.fn(),
	objectTypeRegistry: {},
	objectTypes: [],
	lifecycleError: null,
}
const mockNavigation = { setModal: jest.fn() }
const mockShowError = jest.fn()
const mockShowSuccess = jest.fn()

jest.mock('./pinia.js', () => ({}))
jest.mock('./store/modules/object.js', () => ({ useObjectStore: () => mockObjectStore }))
jest.mock('./store/modules/navigation.js', () => ({ useNavigationStore: () => mockNavigation }))
jest.mock('@nextcloud/dialogs', () => ({
	showSuccess: (m) => mockShowSuccess(m),
	showError: (m) => mockShowError(m),
}))
jest.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))

const row = { title: 'A', '@self': { id: 'o1', register: 4, schema: 9, locked: null } }

beforeEach(() => {
	jest.clearAllMocks()
	mockObjectStore.objectTypeRegistry = {}
	mockObjectStore.objectTypes = []
	mockObjectStore.lifecycleError = null
})

describe('objectAddress', () => {
	it('reads register, schema and id from the @self block', () => {
		expect(objectAddress(row)).toEqual({ register: '4', schema: '9', id: 'o1' })
	})

	it('is null when a part is missing', () => {
		expect(objectAddress({ '@self': { id: 'o1', register: 4 } })).toBeNull()
		expect(objectAddress(null)).toBeNull()
	})
})

describe('object row actions', () => {
	it('opens the lock dialog for the row', () => {
		lockObject(row)
		expect(mockObjectStore.setObjectItem).toHaveBeenCalledWith(row)
		expect(mockNavigation.setModal).toHaveBeenCalledWith('lockObject')
	})

	it('unlocks the row under its register-schema type and says so', async () => {
		mockObjectStore.unlockObject.mockResolvedValue({ id: 'o1' })
		await expect(unlockObject(row)).resolves.toBe(true)
		expect(mockObjectStore.registerObjectType).toHaveBeenCalledWith('4-9', '9', '4', {})
		expect(mockObjectStore.unlockObject).toHaveBeenCalledWith('4-9', 'o1')
		expect(mockShowSuccess).toHaveBeenCalledWith('Object unlocked successfully')
	})

	it('does not register a type the store already has', async () => {
		mockObjectStore.objectTypeRegistry = { '4-9': { register: '4', schema: '9' } }
		mockObjectStore.unlockObject.mockResolvedValue({ id: 'o1' })
		await unlockObject(row)
		expect(mockObjectStore.registerObjectType).not.toHaveBeenCalled()
	})

	it('shows the store error when the unlock fails', async () => {
		mockObjectStore.unlockObject.mockResolvedValue(null)
		mockObjectStore.lifecycleError = { message: 'Locked by someone else' }
		await expect(unlockObject(row)).resolves.toBe(false)
		expect(mockShowError).toHaveBeenCalledWith('Locked by someone else')
		expect(mockShowSuccess).not.toHaveBeenCalled()
	})

	it('refuses a row without an address', async () => {
		await expect(unlockObject({ title: 'x' })).resolves.toBe(false)
		expect(mockObjectStore.unlockObject).not.toHaveBeenCalled()
		expect(mockShowError).toHaveBeenCalledWith('Error')
	})
})

describe('the registered object handlers', () => {
	it('take the row from the scope nextcloud-vue calls them with', async () => {
		const { default: handlers } = await import('./objectRowActions.js')
		handlers.lockObject({ actionId: 'lock', item: row })
		expect(mockObjectStore.setObjectItem).toHaveBeenCalledWith(row)
	})
})

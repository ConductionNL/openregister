/**
 * SPDX-FileCopyrightText: 2026 Conduction <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * Asserts the two contacts-actions store scenarios the golden snapshots only
 * record: the unlink prune and the fetch failure.
 *
 * @spec openspec/specs/contacts-actions/spec.md
 */
import axios from '@nextcloud/axios'
import { createPinia, setActivePinia } from 'pinia'
import { useContactRelationsStore } from './contacts.js'

jest.mock('@nextcloud/axios', () => ({
	__esModule: true,
	default: { get: jest.fn(), post: jest.fn(), delete: jest.fn() },
}))

jest.mock('@nextcloud/router', () => ({
	__esModule: true,
	generateUrl: jest.fn((path, params) =>
		path.replace(/\{(\w+)\}/g, (_m, key) => `<${params[key]}>`),
	),
}))

const OBJECT = { register: 'r', schema: 's', id: 7 }

beforeEach(() => {
	setActivePinia(createPinia())
	jest.clearAllMocks()
})

describe('contacts relations store scenarios', () => {
	it('unlinking one of three contacts deletes it and keeps the other two', async () => {
		axios.delete.mockResolvedValue({ data: {} })
		const store = useContactRelationsStore()
		store.byObject = {
			'r:s:7': [{ uid: 'ABC' }, { uid: 'DEF' }, { uid: 'GHI' }],
		}

		const left = await store.unlink(OBJECT, 'ABC')

		expect(axios.delete).toHaveBeenCalledTimes(1)
		expect(axios.delete.mock.calls[0][0]).toMatch(/\/ABC$/)
		expect(left.map((c) => c.uid)).toEqual(['DEF', 'GHI'])
		expect(store.get(OBJECT)).toHaveLength(2)
	})

	it('a failed unlink leaves the list untouched', async () => {
		axios.delete.mockRejectedValue(new Error('boom'))
		const store = useContactRelationsStore()
		store.byObject = { 'r:s:7': [{ uid: 'ABC' }, { uid: 'DEF' }] }

		await expect(store.unlink(OBJECT, 'ABC')).rejects.toThrow('boom')

		expect(store.get(OBJECT)).toHaveLength(2)
	})

	it('a network error is stored under the object key and re-thrown', async () => {
		const failure = new Error('network down')
		axios.get.mockRejectedValue(failure)
		const store = useContactRelationsStore()

		await expect(store.fetch(OBJECT)).rejects.toBe(failure)

		expect(store.errors['r:s:7']).toBe('network down')
		expect(store.contactsUnavailable).toBe(false)
		expect(store.loading['r:s:7']).toBe(false)
	})

	it('a 501 marks contacts unavailable instead of failing', async () => {
		axios.get.mockRejectedValue({ response: { status: 501 } })
		const store = useContactRelationsStore()

		await expect(store.fetch(OBJECT)).resolves.toEqual([])

		expect(store.contactsUnavailable).toBe(true)
		expect(store.errors['r:s:7']).toBeNull()
	})
})

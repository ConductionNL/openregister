/**
 * Unlinking a deck card or an email prunes only that link from the cached list of its object, without refetching.
 *
 * @spec openspec/specs/frontend-store-client-state/spec.md#scenario-unlink-prunes-the-cached-entry-in-place
 */
import axios from '@nextcloud/axios'
import { createPinia, setActivePinia } from 'pinia'
import { useDeckRelationsStore } from './deck.js'
import { useEmailRelationsStore } from './emails.js'

jest.mock('@nextcloud/axios', () => ({
	__esModule: true,
	default: { get: jest.fn(), post: jest.fn(), delete: jest.fn() },
}))
jest.mock('@nextcloud/router', () => ({
	__esModule: true,
	generateUrl: jest.fn((path, params = {}) =>
		'/index.php' + path.replace(/\{(\w+)\}/g, (match, name) => String(params[name] ?? match)),
	),
}))

const OBJECT = { register: 'r', schema: 's', id: 7 }
const OTHER = { register: 'r', schema: 's', id: 8 }

describe.each([
	['deck', useDeckRelationsStore, (ref) => ({ deckRef: ref, title: ref })],
	['emails', useEmailRelationsStore, (ref) => ({ id: ref, subject: ref })],
])('%s unlink', (name, useStore, linkOf) => {
	beforeEach(() => {
		setActivePinia(createPinia())
		jest.clearAllMocks()
		axios.delete.mockResolvedValue({ data: {} })
	})

	it('removes only the unlinked entry from that object\'s cached list and does not refetch', async () => {
		const store = useStore()
		store.byObject = {
			'r:s:7': [linkOf('one'), linkOf('two'), linkOf('three')],
			'r:s:8': [linkOf('two')],
		}

		const pruned = await store.unlink(OBJECT, 'two')

		expect(axios.delete).toHaveBeenCalledTimes(1)
		expect(axios.get).not.toHaveBeenCalled()
		expect(pruned).toEqual([linkOf('one'), linkOf('three')])
		expect(store.byObject['r:s:7']).toEqual([linkOf('one'), linkOf('three')])
		expect(store.byObject['r:s:8']).toEqual([linkOf('two')])
	})

	it('leaves the cache untouched when the delete fails', async () => {
		const store = useStore()
		store.byObject = { 'r:s:8': [linkOf('two')] }
		axios.delete.mockRejectedValue(new Error('gone'))

		await expect(store.unlink(OTHER, 'two')).rejects.toThrow('gone')
		expect(store.byObject['r:s:8']).toEqual([linkOf('two')])
		expect(axios.get).not.toHaveBeenCalled()
	})
})

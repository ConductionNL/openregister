/**
 * The quality store is the app store's MDM surface and keeps no merge logic:
 * it is registered in store.js, its read actions only GET, and its merge and
 * override actions hand the server's answer back untouched.
 *
 * @spec openspec/specs/mdm-frontend/spec.md#scenario-store-is-registered-and-keeps-no-merge-logic-client-side
 */
import axios from '@nextcloud/axios'
import { createPinia, setActivePinia } from 'pinia'
import { useQualityStore } from './quality.js'

jest.mock('@nextcloud/axios', () => ({
	__esModule: true,
	default: {
		get: jest.fn(),
		post: jest.fn(),
		put: jest.fn(),
		patch: jest.fn(),
		delete: jest.fn(),
	},
}))

jest.mock('@nextcloud/router', () => ({
	__esModule: true,
	generateUrl: jest.fn((path) => `/index.php${path}`),
	generateOcsUrl: jest.fn((path) => `/ocs/v2.php${path}`),
	imagePath: jest.fn((app, file) => `/apps/${app}/img/${file}`),
}))

const READ_CALLS = {
	fetchRegisters: (store) => store.fetchRegisters(),
	fetchSchemasForRegister: (store) => store.fetchSchemasForRegister(1),
	fetchQualityStats: (store) => store.fetchQualityStats(1, 2),
	fetchLowQualityObjects: (store) =>
		store.fetchLowQualityObjects({ register: 1, schema: 2 }),
	fetchDuplicates: (store) => store.fetchDuplicates({ register: 1, schema: 2 }),
	fetchMasterEntities: (store) =>
		store.fetchMasterEntities({ register: 1, schema: 2 }),
	fetchGoldenRecord: (store) =>
		store.fetchGoldenRecord({ register: 1, schema: 2, id: 'obj-1' }),
	fetchMasterSources: (store) => store.fetchMasterSources('obj-1'),
	fetchMergeOperations: (store) => store.fetchMergeOperations(),
	fetchWebhookHealth: (store) => store.fetchWebhookHealth(),
}

describe('quality store keeps no merge logic client-side', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		jest.clearAllMocks()
		jest.spyOn(console, 'error').mockImplementation(() => {})
	})

	afterEach(() => {
		console.error.mockRestore()
	})

	it('is registered in the app store as qualityStore', () => {
		const { qualityStore } = jest.requireActual('../store.js')

		expect(qualityStore).toBeDefined()
		expect(qualityStore.$id).toBe(useQualityStore.$id)
		expect(typeof qualityStore.previewMerge).toBe('function')
	})

	it('names every read action of the store in this test', () => {
		const store = useQualityStore()
		const reads = Object.keys(store).filter(
			(key) => key.startsWith('fetch') && typeof store[key] === 'function',
		)

		expect(reads.sort()).toEqual(Object.keys(READ_CALLS).sort())
	})

	it.each(Object.keys(READ_CALLS))('%s sends GET requests only', async (name) => {
		axios.get.mockResolvedValue({ data: { results: [], total: 0 } })
		const store = useQualityStore()

		await READ_CALLS[name](store).catch(() => {})

		expect(axios.get).toHaveBeenCalled()
		expect(axios.post).not.toHaveBeenCalled()
		expect(axios.put).not.toHaveBeenCalled()
		expect(axios.patch).not.toHaveBeenCalled()
		expect(axios.delete).not.toHaveBeenCalled()
	})

	it.each([
		[
			'previewMerge',
			(store) => store.previewMerge('obj-a', 'obj-b'),
			'/objects/merge/preview',
		],
		[
			'executeMerge',
			(store) =>
				store.executeMerge({ from: 'obj-a', into: 'obj-b', reason: 'dup' }),
			'/objects/merge/execute',
		],
		[
			'reverseMerge',
			(store) => store.reverseMerge('op-1'),
			'/objects/merge/op-1/reverse',
		],
		[
			'setAttributeOverride',
			(store) =>
				store.setAttributeOverride('obj-b', {
					attribute: 'name',
					value: 'Acme',
					rationale: 'r',
				}),
			'/override',
		],
		[
			'clearAttributeOverride',
			(store) => store.clearAttributeOverride('obj-b', 'name'),
			'/override',
		],
		[
			'persistTrustRule',
			(store) =>
				store.persistTrustRule({
					entityType: 'org',
					attribute: 'name',
					sourceSystem: 'kvk',
					trustTier: 'high',
				}),
			'/trustConfiguration',
		],
	])(
		'%s is one POST whose answer comes back untouched',
		async (name, call, endpoint) => {
			const answer = { survivor: 'obj-b', provenance: { name: 'kvk' } }
			axios.post.mockResolvedValueOnce({ data: answer })
			const store = useQualityStore()

			const result = await call(store)

			expect(axios.post).toHaveBeenCalledTimes(1)
			expect(axios.post.mock.calls[0][0]).toContain(endpoint)
			expect(result).toBe(answer)
			expect(result).toEqual({
				survivor: 'obj-b',
				provenance: { name: 'kvk' },
			})
			expect(axios.get).not.toHaveBeenCalled()
		},
	)
})

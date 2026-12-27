/**
 * Two widgets that read the same data source share one request: the store
 * keeps the load in flight per cache key, so a second widget awaits the first
 * instead of fetching again.
 *
 * @spec openspec/specs/frontend-store-client-state/spec.md#scenario-two-widgets-sharing-a-data-source-fetch-once
 */
import axios from '@nextcloud/axios'
import { createPinia, setActivePinia } from 'pinia'
import { useReportsStore } from './reports.js'

jest.mock('@nextcloud/axios', () => ({
	__esModule: true,
	default: { get: jest.fn(), post: jest.fn() },
}))

jest.mock('@nextcloud/router', () => ({
	__esModule: true,
	generateUrl: jest.fn((path) => `/index.php${path}`),
}))

const AGG = { mode: 'aggregation', register: 'r', schema: 's', aggregation: 'a' }
const OTHER = { mode: 'aggregation', register: 'r', schema: 's', aggregation: 'b' }

beforeEach(() => {
	setActivePinia(createPinia())
	jest.clearAllMocks()
	axios.get.mockResolvedValue({ data: { got: true } })
})

describe('reports widgets sharing a data source', () => {
	it('fetches once for two widgets with the same source and gives both the result', async () => {
		const store = useReportsStore()

		const out = await store.fetchDashboardData({
			widgets: [{ dataSource: AGG }, { dataSource: AGG }],
		})

		expect(axios.get).toHaveBeenCalledTimes(1)
		expect(out).toEqual({ 0: { got: true }, 1: { got: true } })
	})

	it('still fetches once per distinct source', async () => {
		const store = useReportsStore()

		await store.fetchDashboardData({
			widgets: [{ dataSource: AGG }, { dataSource: OTHER }, { dataSource: AGG }],
		})

		expect(axios.get).toHaveBeenCalledTimes(2)
	})

	it('gives both widgets null after one failed shared fetch, and fetches again later', async () => {
		const spy = jest.spyOn(console, 'error').mockImplementation(() => {})
		axios.get.mockRejectedValueOnce(new Error('offline'))
		const store = useReportsStore()

		const out = await store.fetchDashboardData({
			widgets: [{ dataSource: AGG }, { dataSource: AGG }],
		})
		expect(out).toEqual({ 0: null, 1: null })
		expect(axios.get).toHaveBeenCalledTimes(1)

		await store.fetchWidgetData({ dataSource: AGG })
		expect(axios.get).toHaveBeenCalledTimes(2)
		spy.mockRestore()
	})

	it('a forced refresh bypasses the cache and starts a fetch per widget', async () => {
		const store = useReportsStore()

		await store.fetchDashboardData({ widgets: [{ dataSource: AGG }] })
		await store.fetchDashboardData({ widgets: [{ dataSource: AGG }, { dataSource: AGG }] }, true)

		expect(axios.get).toHaveBeenCalledTimes(3)
	})
})

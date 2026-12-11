/**
 * fetchAllChartData(): the four charts in one GET /api/dashboard/panels read
 * (`panels=` the chart keys), each chart kept or logged as its own read was,
 * and the per-chart reads when a chart is already in flight.
 *
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */
import axios from '@nextcloud/axios'
import { createPinia, setActivePinia } from 'pinia'
import { useDashboardStore } from './dashboard.js'

jest.mock('@nextcloud/axios', () => ({
	__esModule: true,
	default: { get: jest.fn(), post: jest.fn() },
}))
jest.mock('@nextcloud/router', () => ({
	__esModule: true,
	generateUrl: jest.fn((path) => path),
}))
jest.mock('./register.js', () => ({ __esModule: true, useRegisterStore: jest.fn(() => ({ registerItem: { id: 2 } })) }))
jest.mock('./schema.js', () => ({ __esModule: true, useSchemaStore: jest.fn(() => ({ schemaItem: null })) }))

const CHART_KEYS = ['auditTrailActions', 'objectsByRegister', 'objectsBySchema', 'objectsBySize']

let consoleError

beforeEach(() => {
	setActivePinia(createPinia())
	jest.clearAllMocks()
	consoleError = jest.spyOn(console, 'error').mockImplementation(() => {})
})

afterEach(() => consoleError.mockRestore())

describe('fetchAllChartData', () => {
	it('reads the four charts in one request and keeps each chart\'s answer', async () => {
		axios.get.mockResolvedValue({
			data: Object.fromEntries(CHART_KEYS.map((key) => [key, { status: 200, data: { labels: [key] } }])),
		})
		const store = useDashboardStore()

		await store.fetchAllChartData()

		expect(axios.get).toHaveBeenCalledTimes(1)
		const [url, { params }] = axios.get.mock.calls[0]
		expect(url).toBe('/apps/openregister/api/v1/dashboard/panels')
		expect(params).toEqual(expect.objectContaining({ registerId: 2, panels: CHART_KEYS.join(',') }))
		for (const key of CHART_KEYS) {
			expect(store.chartData[key]).toEqual({ labels: [key] })
			expect(store.chartLoading[key]).toBe(false)
		}
		// The statistics are not asked for and stay as they were.
		expect(store.statisticsData.auditTrailStats).toBeNull()
	})

	it('scopes the read to a schema the caller names before the store holds it', async () => {
		axios.get.mockResolvedValue({
			data: Object.fromEntries(CHART_KEYS.map((key) => [key, { status: 200, data: { labels: [key] } }])),
		})
		const store = useDashboardStore()

		await store.fetchAllChartData({ schemaId: 12 })

		const [, { params }] = axios.get.mock.calls[0]
		expect(params).toEqual(expect.objectContaining({ registerId: 2, schemaId: 12, panels: CHART_KEYS.join(',') }))
	})

	it('keeps the charts that answered when one chart fails, and rethrows that failure', async () => {
		axios.get.mockResolvedValue({
			data: {
				auditTrailActions: { status: 200, data: { labels: ['a'] } },
				objectsByRegister: { status: 200, data: { labels: ['r'] } },
				objectsBySchema: { status: 500, data: { error: 'Chart error' } },
				objectsBySize: { status: 200, data: { labels: ['s'] } },
			},
		})
		const store = useDashboardStore()

		await expect(store.fetchAllChartData()).rejects.toThrow('Chart error')

		expect(store.chartData.objectsByRegister).toEqual({ labels: ['r'] })
		expect(store.chartData.objectsBySize).toEqual({ labels: ['s'] })
		expect(store.chartData.objectsBySchema).toBeNull()
		expect(consoleError).toHaveBeenCalled()
	})

	it('falls back to the per-chart reads while a chart is already in flight, leaving that chart to its own read', async () => {
		axios.get.mockResolvedValue({ data: { labels: [] } })
		const store = useDashboardStore()
		store.chartLoading.objectsBySize = true

		await store.fetchAllChartData()

		const paths = axios.get.mock.calls.map(([url]) => url.replace('/apps/openregister/api/v1/dashboard/', ''))
		expect(paths).toEqual(['charts/audit-trail-actions', 'charts/objects-by-register', 'charts/objects-by-schema'])
	})
})

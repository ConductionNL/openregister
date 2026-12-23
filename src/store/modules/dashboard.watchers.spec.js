import axios from '@nextcloud/axios'
import { createPinia, setActivePinia } from 'pinia'
import { effectScope, nextTick } from 'vue'
import { setupDashboardStoreWatchers, useDashboardStore } from './dashboard.js'
import { useRegisterStore } from './register.js'
import { useSchemaStore } from './schema.js'

jest.mock('@nextcloud/axios', () => ({
	__esModule: true,
	default: { get: jest.fn(), post: jest.fn() },
}))
jest.mock('@nextcloud/router', () => ({
	__esModule: true,
	generateUrl: jest.fn((path) => `url:${path}`),
}))
// Reactive stand-ins for the register and schema stores so the dashboard's
// watchers fire exactly as they do against the real stores.
jest.mock('./register.js', () => {
	const mockRegister = require('vue').reactive({ registerItem: null })
	return { __esModule: true, useRegisterStore: () => mockRegister }
})
jest.mock('./schema.js', () => {
	// An empty schema list: the register answers here list no schema, so the
	// `_schemas=stats` read joins without a second, full read.
	const mockSchema = require('vue').reactive({
		schemaItem: null,
		schemaList: [],
		refreshSchemaList: async () => ({ data: [] }),
	})
	return { __esModule: true, useSchemaStore: () => mockSchema }
})

/**
 * Let the watcher callback and its awaited requests settle.
 *
 * @return {Promise<void>}
 */
async function settle() {
	for (let i = 0; i < 10; i++) {
		await nextTick()
		await Promise.resolve()
	}
}

/**
 * The dashboard URLs requested so far, without query params.
 *
 * @return {Array<string>}
 */
function requestedUrls() {
	return axios.get.mock.calls.map(([url]) => url)
}

const PANEL_KEYS = [
	'auditTrailActions',
	'objectsByRegister',
	'objectsBySchema',
	'objectsBySize',
	'auditTrailStats',
	'actionDistribution',
	'mostActiveObjects',
]

describe('dashboard store — getters, date range and watchers', () => {
	let store
	let scope

	beforeEach(() => {
		setActivePinia(createPinia())
		jest.clearAllMocks()
		jest.spyOn(console, 'error').mockImplementation(() => {})
		useRegisterStore().registerItem = null
		useSchemaStore().schemaItem = null
		axios.get.mockImplementation(async (url) => {
			if (url.endsWith('/dashboard/panels')) {
				return {
					data: Object.fromEntries(
						PANEL_KEYS.map((key) => [
							key,
							{ status: 200, data: { key } },
						]),
					),
				}
			}
			return { data: { registers: [{ title: 'R' }] } }
		})
		store = useDashboardStore()
		// The watchers are not bound to a component; own them so they stop per test.
		scope = effectScope()
	})

	afterEach(() => {
		scope.stop()
		console.error.mockRestore()
	})

	it('exposes state through its getters and finds the system and orphan rows by title', () => {
		const totals = { title: 'System Totals', count: 3 }
		const orphans = { title: 'Orphaned Items', count: 1 }
		store.$patch({
			registers: [{ title: 'A' }, totals, orphans],
			loading: true,
			error: 'e',
		})
		expect(store.getRegisters).toHaveLength(3)
		expect(store.isLoading).toBe(true)
		expect(store.getError).toBe('e')
		expect(store.getSystemTotals).toEqual(totals)
		expect(store.getOrphanedItems).toEqual(orphans)
		expect(store.getDateRange).toEqual({ from: null, till: null })
		expect(store.getChartData).toEqual({
			auditTrailActions: null,
			objectsByRegister: null,
			objectsBySchema: null,
			objectsBySize: null,
		})
		expect(store.isChartLoading.auditTrailActions).toBe(false)
		expect(store.getStatisticsData).toEqual({
			auditTrailStats: null,
			actionDistribution: null,
			mostActiveObjects: null,
		})
		expect(store.isStatisticsLoading.mostActiveObjects).toBe(false)
	})

	it('returns undefined for the system rows when the list lacks them', () => {
		store.registers = [{ title: 'A' }]
		expect(store.getSystemTotals).toBeUndefined()
		expect(store.getOrphanedItems).toBeUndefined()
	})

	it('setDateRange stores the range and refreshes only the audit-trail chart with it', async () => {
		axios.get.mockResolvedValue({ data: { series: [1] } })
		store.setDateRange('2026-01-01', '2026-02-01')
		expect(store.dateRange).toEqual({ from: '2026-01-01', till: '2026-02-01' })
		await settle()
		expect(axios.get).toHaveBeenCalledTimes(1)
		expect(axios.get.mock.calls[0][0]).toBe(
			'url:/apps/openregister/api/v1/dashboard/charts/audit-trail-actions',
		)
		expect(axios.get.mock.calls[0][1].params).toMatchObject({
			from: '2026-01-01',
			till: '2026-02-01',
		})
	})

	it('setDateRange while the chart is still loading reads it again with the range afterwards', async () => {
		axios.get.mockResolvedValue({ data: { series: [2] } })
		store.chartLoading.auditTrailActions = true
		store.setDateRange('2026-03-01', '2026-03-31')
		await settle()
		expect(axios.get).not.toHaveBeenCalled()

		store.chartLoading.auditTrailActions = false
		await settle()
		expect(axios.get).toHaveBeenCalledTimes(1)
		expect(axios.get.mock.calls[0][1].params).toMatchObject({
			from: '2026-03-01',
			till: '2026-03-31',
		})
		expect(store.chartData.auditTrailActions).toEqual({ series: [2] })
	})

	it('a plain chart refresh while it is loading is skipped', async () => {
		store.chartLoading.auditTrailActions = true
		await store.fetchAuditTrailActionChart()
		expect(axios.get).not.toHaveBeenCalled()
	})

	it('setDateRange without arguments resets the range to nulls', () => {
		axios.get.mockResolvedValue({ data: {} })
		store.dateRange = { from: 'x', till: 'y' }
		store.setDateRange()
		expect(store.dateRange).toEqual({ from: null, till: null })
	})

	it('init refreshes registers, charts and statistics when the active register changes', async () => {
		scope.run(() => store.init())
		await settle()
		expect(axios.get).not.toHaveBeenCalled()

		useRegisterStore().registerItem = { id: 5 }
		await settle()

		const urls = requestedUrls()
		expect(urls).toContain('url:/apps/openregister/api/v1/dashboard')
		expect(urls.filter((u) => u.endsWith('/dashboard/panels'))).toHaveLength(1)
		expect(
			urls.filter(
				(u) =>
					u.includes('/dashboard/charts/')
					|| u.includes('/dashboard/statistics/'),
			),
		).toHaveLength(0)
		const panelsCall = axios.get.mock.calls.find(([u]) =>
			u.endsWith('/dashboard/panels'),
		)
		expect(panelsCall[1].params).toMatchObject({
			registerId: 5,
			hours: 24,
			limit: 10,
		})
		expect(store.chartData.objectsByRegister).toEqual({
			key: 'objectsByRegister',
		})
		const registerCall = axios.get.mock.calls.find(
			([u]) => u === 'url:/apps/openregister/api/v1/dashboard',
		)
		expect(registerCall[1]).toEqual({
			params: { registerId: 5, _schemas: 'stats' },
		})
		expect(store.registers).toEqual([{ title: 'R' }])
	})

	it('reads the full answer and holds it as before when a register lists a schema the schema list does not hold', async () => {
		const full = [{ id: 5, title: 'R', schemas: [{ id: 99, title: 'Orphan' }] }]
		axios.get.mockImplementation(async (url, config) => {
			if (url.endsWith('/dashboard/panels')) {
				return {
					data: Object.fromEntries(
						PANEL_KEYS.map((key) => [
							key,
							{ status: 200, data: { key } },
						]),
					),
				}
			}
			return config?.params?._schemas === 'stats'
				? {
						data: {
							registers: [{ id: 5, schemas: [{ id: 99, stats: {} }] }],
						},
					}
				: { data: { registers: full } }
		})
		scope.run(() => store.init())
		useRegisterStore().registerItem = { id: 5 }
		await settle()

		const registerReads = axios.get.mock.calls.filter(
			([u]) => u === 'url:/apps/openregister/api/v1/dashboard',
		)
		expect(registerReads.map(([, c]) => c.params)).toEqual([
			{ registerId: 5, _schemas: 'stats' },
			{ registerId: 5 },
		])
		expect(store.registers).toEqual(full)
	})

	it('init also reacts to a schema change and scopes the register list to both ids', async () => {
		useRegisterStore().registerItem = { id: 5 }
		scope.run(() => store.init())
		useSchemaStore().schemaItem = { id: 8 }
		await settle()
		const registerCall = axios.get.mock.calls.find(
			([u]) => u === 'url:/apps/openregister/api/v1/dashboard',
		)
		expect(registerCall[1]).toEqual({
			params: { registerId: 5, schemaId: 8, _schemas: 'stats' },
		})
	})

	it('setupDashboardStoreWatchers reads nothing on a scope change while no view has loaded dashboard data', async () => {
		scope.run(() => setupDashboardStoreWatchers())
		useRegisterStore().registerItem = { id: 5 }
		useSchemaStore().schemaItem = { id: 3 }
		await settle()
		expect(axios.get).not.toHaveBeenCalled()
	})

	it('setupDashboardStoreWatchers refreshes the loaded register list and panels on a scope change', async () => {
		store.registers = [{ title: 'R0' }]
		store.chartData.objectsByRegister = { key: 'old' }
		scope.run(() => setupDashboardStoreWatchers())
		await settle()
		expect(axios.get).not.toHaveBeenCalled()

		useSchemaStore().schemaItem = { id: 3 }
		await settle()
		const urls = requestedUrls()
		expect(urls).toContain('url:/apps/openregister/api/v1/dashboard')
		expect(urls.filter((u) => u.endsWith('/dashboard/panels'))).toHaveLength(1)
		expect(
			urls.filter(
				(u) =>
					u.includes('/dashboard/charts/')
					|| u.includes('/dashboard/statistics/'),
			),
		).toHaveLength(0)
		expect(store.statisticsData.auditTrailStats).toEqual({
			key: 'auditTrailStats',
		})
		expect(store.registers).toEqual([{ title: 'R' }])
	})

	it('setupDashboardStoreWatchers refreshes only the part a view loaded', async () => {
		store.statisticsData.auditTrailStats = { key: 'old' }
		scope.run(() => setupDashboardStoreWatchers())
		useRegisterStore().registerItem = { id: 5 }
		await settle()
		expect(requestedUrls()).toEqual([
			'url:/apps/openregister/api/v1/dashboard/panels',
		])

		axios.get.mockClear()
		store.$patch({
			registers: [{ title: 'R0' }],
			chartData: {
				auditTrailActions: null,
				objectsByRegister: null,
				objectsBySchema: null,
				objectsBySize: null,
			},
			statisticsData: {
				auditTrailStats: null,
				actionDistribution: null,
				mostActiveObjects: null,
			},
		})
		useRegisterStore().registerItem = { id: 6 }
		await settle()
		expect(requestedUrls()).toEqual(['url:/apps/openregister/api/v1/dashboard'])
	})
	it('setupDashboardStoreWatchers reads no panels again for the schema they were just read for', async () => {
		scope.run(() => setupDashboardStoreWatchers())
		// A detail page opened by URL reads its charts for the route's schema
		// before the schema store names it.
		await store.fetchAllChartData({ schemaId: 12 })
		expect(requestedUrls()).toEqual([
			'url:/apps/openregister/api/v1/dashboard/panels',
		])

		axios.get.mockClear()
		useSchemaStore().schemaItem = { id: 12 }
		await settle()
		expect(requestedUrls()).toEqual([])

		// Another schema: the loaded charts are for the old one, so they are read again.
		useSchemaStore().schemaItem = { id: 13 }
		await settle()
		expect(requestedUrls()).toEqual([
			'url:/apps/openregister/api/v1/dashboard/panels',
		])
	})

	it('setupDashboardStoreWatchers reads the panels again when a loaded group was read for another scope', async () => {
		scope.run(() => setupDashboardStoreWatchers())
		await store.fetchAllChartData({ schemaId: 12 })
		// Statistics loaded outside a panels read have no recorded scope.
		store.statisticsData.auditTrailStats = { key: 'old' }

		axios.get.mockClear()
		useSchemaStore().schemaItem = { id: 12 }
		await settle()
		expect(requestedUrls()).toEqual([
			'url:/apps/openregister/api/v1/dashboard/panels',
		])
	})

	it('setupDashboardStoreWatchers re-reads the scoped totals when a view loaded only the totals (Registers sidebar)', async () => {
		axios.get.mockImplementation(async () => ({
			data: { registers: [{ title: 'System Totals', count: 9 }] },
		}))
		store.totals = [{ title: 'System Totals', count: 1 }]
		scope.run(() => setupDashboardStoreWatchers())
		useRegisterStore().registerItem = { id: 5 }
		useSchemaStore().schemaItem = { id: 3 }
		await settle()
		expect(requestedUrls()).toEqual(['url:/apps/openregister/api/v1/dashboard'])
		expect(axios.get.mock.calls[0][1]).toEqual({
			params: { registerId: 5, schemaId: 3, _totals: 1 },
		})
		expect(store.registers).toEqual([])
		expect(store.getSystemTotals).toEqual({ title: 'System Totals', count: 9 })
	})
})

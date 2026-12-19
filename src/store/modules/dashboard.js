import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { defineStore } from 'pinia'
import { watch } from 'vue'
import { hasLoadedPanels } from './dashboardLoaded.js'
import { joinDashboardSchemas } from './dashboardSchemaJoin.js'
import { useRegisterStore } from './register.js'
import { useSchemaStore } from './schema.js'

const CHARTS = [
	'auditTrailActions',
	'objectsByRegister',
	'objectsBySchema',
	'objectsBySize',
]
const STATISTICS = ['auditTrailStats', 'actionDistribution', 'mostActiveObjects']

/**
 * An object with every key set to the same value.
 *
 * @param {Array<string>} keys The keys.
 * @param {null|boolean} value The value.
 * @return {object} The object.
 * @spec exclude Client-side shape of the dashboard panel state.
 */
function each(keys, value) {
	return Object.fromEntries(keys.map((key) => [key, value]))
}

/**
 * The dashboard store's state before anything is loaded.
 *
 * @return {object} The state.
 * @spec openspec/specs/frontend-store-client-state/spec.md
 */
function initialState() {
	return {
		registers: [],
		// The System Totals and Orphaned Items entries of a totals-only read
		// (preloadRegisters), when the full register list was not loaded.
		totals: [],
		loading: false,
		error: null,
		isInitialized: false,
		dateRange: { from: null, till: null },
		chartData: each(CHARTS, null),
		chartLoading: each(CHARTS, false),
		statisticsData: each(STATISTICS, null),
		statisticsLoading: each(STATISTICS, false),
	}
}

/**
 * The register and schema the dashboard is scoped to, as request parameters.
 *
 * @return {{registerId: (string|number|undefined), schemaId: (string|number|undefined)}} The parameters.
 * @spec exclude Client-side scope of the dashboard API passthroughs.
 */
function scopeParams() {
	return {
		registerId: useRegisterStore().registerItem?.id,
		schemaId: useSchemaStore().schemaItem?.id,
	}
}

/**
 * The register list request in flight, shared by preload() and
 * preloadRegisters() so a page that calls both sends it once.
 *
 * @type {Promise<Array>|null}
 */
let registersInFlight = null

/**
 * The preload() in flight, so a second caller waits for it instead of
 * returning early or sending everything again.
 *
 * @type {Promise<Array>|null}
 */
let preloadInFlight = null

/**
 * The totals-only dashboard read in flight (preloadRegisters).
 *
 * @type {Promise<Array>|null}
 */
let totalsInFlight = null

/**
 * Load the System Totals and Orphaned Items entries only, or join the read in flight.
 *
 * GET /api/dashboard?_totals=1 builds no register entry: a view that shows the
 * totals is spared every register's schemas and statistics (megabytes on an
 * install with hundreds of schemas).
 *
 * @param {object} store The dashboard store.
 * @return {Promise<Array>} The two entries.
 * @spec openspec/changes/archive/2026-11-30-dashboard-totals-only-read/tasks.md#task-2.1
 */
function loadTotalsOnce(store) {
	if (totalsInFlight === null) {
		totalsInFlight = readTotals(store).finally(() => {
			totalsInFlight = null
		})
	}
	return totalsInFlight
}

/**
 * Read the System Totals and Orphaned Items entries for the current register
 * and schema scope (GET /api/dashboard?_totals=1) into the store.
 *
 * @param {object} store The dashboard store.
 * @return {Promise<Array>} The two entries.
 * @spec openspec/specs/frontend-store-client-state/spec.md
 */
async function readTotals(store) {
	const scope = registerListScope()
	store.loading = true
	store.error = null
	try {
		store.totals = await requestTotals(scope)
		return store.totals
	} catch (error) {
		logFailure('Error fetching dashboard totals:', error)
		store.error = error.message || 'Failed to fetch dashboard totals'
		return store.totals
	} finally {
		store.loading = false
	}
}

/**
 * GET /api/dashboard?_totals=1 for a register list scope.
 *
 * @param {function(): object} scope The register list scope, read on call.
 * @return {Promise<Array>} The entries the read answered (none when it named none).
 * @spec openspec/changes/archive/2026-11-30-dashboard-totals-only-read/tasks.md#task-2.1
 */
async function requestTotals(scope) {
	const response = await axios.get(
		generateUrl('/apps/openregister/api/v1/dashboard'),
		{ params: { ...scope(), _totals: 1 } },
	)
	return response.data.registers || []
}

/**
 * The entry titled `title`: from the full register list when it is loaded,
 * else from a totals-only read.
 *
 * @param {object} state The store state.
 * @param {string} title `System Totals` or `Orphaned Items`.
 * @return {object|undefined} The entry.
 * @spec openspec/changes/archive/2026-11-30-dashboard-totals-only-read/tasks.md#task-2.1
 */
function totalsEntry(state, title) {
	return (
		state.registers.find((register) => register.title === title)
		?? state.totals.find((register) => register.title === title)
	)
}

/**
 * Fetch the register list, or join the fetch already in flight.
 *
 * @param {object} store The dashboard store.
 * @return {Promise<Array>}
 * @spec openspec/specs/frontend-store-client-state/spec.md
 */
function loadRegistersOnce(store) {
	if (registersInFlight === null) {
		registersInFlight = store.fetchRegisters().finally(() => {
			registersInFlight = null
		})
	}
	return registersInFlight
}

/**
 * Resolve once a loading flag reads false.
 *
 * @param {object} flags The store's reactive loading flags of one group.
 * @param {string} key The panel key.
 * @return {Promise<void>}
 * @spec exclude Wait helper for fetchPanel's queued reload.
 */
function loadingSettled(flags, key) {
	return new Promise((resolve) => {
		const stop = watch(
			() => flags[key],
			(busy) => {
				if (!busy) {
					stop()
					resolve()
				}
			},
		)
	})
}

/**
 * Load one dashboard panel into the store, unless it is already loading.
 * With `queue`, a load already in flight is waited for and the panel is then
 * read again, so a changed parameter (a picked date range) is not dropped
 * while the first page load is still answering.
 *
 * @param {object} store The dashboard store.
 * @param {object} panel `group` (`chart` or `statistics`), `key`, `path` below the dashboard API, `params()` and `log`.
 * @param {boolean} queue Whether to wait for a load in flight instead of skipping.
 * @return {Promise<void>}
 * @spec exclude API passthrough helper for the dashboard chart and statistics endpoints.
 */
async function fetchPanel(store, panel, queue = false) {
	const loading = store[`${panel.group}Loading`]
	while (loading[panel.key]) {
		if (!queue) return
		await loadingSettled(loading, panel.key)
	}

	loading[panel.key] = true
	try {
		store[`${panel.group}Data`][panel.key] = await getPanel(panel)
	} finally {
		loading[panel.key] = false
	}
}

/**
 * The data of one dashboard panel. A failure is logged and rethrown.
 *
 * @param {object} panel `path` below the dashboard API, `params()` and `log`.
 * @return {Promise<object>} The panel data.
 * @spec exclude API passthrough helper for the dashboard chart and statistics endpoints.
 */
async function getPanel(panel) {
	try {
		const response = await axios.get(
			generateUrl(`/apps/openregister/api/v1/dashboard/${panel.path}`),
			{ params: panel.params() },
		)
		return response.data
	} catch (error) {
		logFailure(panel.log, error)
		throw error
	}
}

/**
 * Log a failed dashboard read, as the dashboard reads have always logged it.
 *
 * @param {string} message What failed.
 * @param {Error} error Why.
 * @return {void}
 * @spec exclude Logging helper of the dashboard API passthroughs.
 */
function logFailure(message, error) {
	console.error(message, error)
}

/**
 * What each panel's failure is logged as, as its own read logs it.
 *
 * @type {Object<string, string>}
 */
const PANEL_LOGS = {
	auditTrailActions: 'Error fetching audit trail action chart:',
	objectsByRegister: 'Error fetching objects by register chart:',
	objectsBySchema: 'Error fetching objects by schema chart:',
	objectsBySize: 'Error fetching objects by size chart:',
	auditTrailStats: 'Error fetching audit trail statistics:',
	actionDistribution: 'Error fetching action distribution:',
	mostActiveObjects: 'Error fetching most active objects:',
}

/**
 * Every chart and statistics panel, with the store group it is kept in.
 *
 * @type {Array<{group: string, key: string}>}
 */
const PANELS = [
	...CHARTS.map((key) => ({ group: 'chart', key })),
	...STATISTICS.map((key) => ({ group: 'statistics', key })),
]

/**
 * Keep the panels one GET /api/dashboard/panels answered. A panel that did
 * not answer 200 is logged like its own read; the others are kept.
 *
 * @param {object} store The dashboard store.
 * @param {object} answered The answer and what was asked.
 * @param {object} answered.answers `{panel: {status, data}}`.
 * @param {Array<{group: string, key: string}>} answered.panels The panels asked for.
 * @return {Error|null} The first panel failure, or null.
 * @spec openspec/specs/built-in-dashboards/spec.md
 */
function keepPanels(store, { answers, panels }) {
	let failure = null
	panels.forEach((panel) => {
		const answer = answers?.[panel.key]
		if (answer?.status === 200) {
			store[`${panel.group}Data`][panel.key] = answer.data
			return
		}
		const error = new Error(
			answer?.data?.error || `The dashboard did not answer panel ${panel.key}`,
		)
		logFailure(PANEL_LOGS[panel.key], error)
		failure = failure || error
	})
	return failure
}

/**
 * Load every chart and statistics panel into the store with one request
 * (GET /api/dashboard/panels), each panel answered as its own endpoint would.
 *
 * The seven per-panel reads each paid Nextcloud's whole per-request cost and
 * queued behind each other on a full page load. A failed panel is logged like
 * its own read and the others are kept; the first failure is rethrown, as the
 * parallel per-panel reads did.
 *
 * @param {object} store The dashboard store.
 * @param {object} read What to read.
 * @param {object} read.params The panel parameters: from, till, registerId, schemaId, hours, limit.
 * @param {Array<{group: string, key: string}>} [read.panels] The panels to load (default: every panel; fewer go out as `panels=`).
 * @return {Promise<void>}
 * @spec openspec/specs/built-in-dashboards/spec.md
 */
async function fetchPanelsAtOnce(store, { params, panels = PANELS }) {
	panels.forEach((panel) => {
		store[`${panel.group}Loading`][panel.key] = true
	})
	const failure = await axios
		.get(generateUrl('/apps/openregister/api/v1/dashboard/panels'), {
			params: panelsRequestParams(params, panels),
		})
		.then(
			(response) => {
				notePanelScope(store, { panels, params })
				return keepPanels(store, { answers: response.data, panels })
			},
			(error) => {
				logFailure('Error fetching dashboard panels:', error)
				return error
			},
		)
		.finally(() => {
			panels.forEach((panel) => {
				store[`${panel.group}Loading`][panel.key] = false
			})
		})
	if (failure) throw failure
}

/**
 * The query of one panels read: the panel parameters, plus `panels=` naming
 * the panels when not every panel is asked for.
 *
 * @param {object} params The panel parameters.
 * @param {Array<{key: string}>} panels The panels asked for.
 * @return {object} The query parameters.
 * @spec openspec/specs/built-in-dashboards/spec.md
 */
function panelsRequestParams(params, panels) {
	if (panels === PANELS) {
		return params
	}
	return { ...params, panels: panels.map((panel) => panel.key).join(',') }
}

/**
 * The panel parameters of a read from the store: its date range, the scope
 * the stores name, then `extra` (a scope to read instead, hours, limit).
 *
 * @param {object} store The dashboard store.
 * @param {object} extra Parameters added after (and over) the scope.
 * @return {object} The panel parameters.
 * @spec openspec/specs/built-in-dashboards/spec.md
 */
function storePanelParams(store, extra) {
	return {
		from: store.dateRange.from,
		till: store.dateRange.till,
		...scopeParams(),
		...extra,
	}
}

/**
 * Per store, the register/schema scope each panel group (chart, statistics)
 * was last read for in one panels read. Kept beside the state, not in it.
 *
 * @type {WeakMap<object, object>}
 */
const panelScopes = new WeakMap()

/**
 * The register/schema scope as one comparable key.
 *
 * @param {{registerId?: number|string|null, schemaId?: number|string|null}} scope The scope
 * @return {string} The key
 * @spec openspec/specs/frontend-store-client-state/spec.md
 */
function scopeKey(scope) {
	return `${scope?.registerId ?? ''}/${scope?.schemaId ?? ''}`
}

/**
 * Record the scope a panels read was sent for, per panel group it read.
 *
 * @param {object} store The dashboard store
 * @param {object} read The read
 * @param {Array<{group: string}>} read.panels The panels read
 * @param {object} read.params The read's parameters
 * @return {void}
 * @spec openspec/specs/frontend-store-client-state/spec.md
 */
function notePanelScope(store, { panels, params }) {
	const scopes = panelScopes.get(store) ?? {}
	for (const group of new Set(panels.map((panel) => panel.group))) {
		scopes[group] = scopeKey(params)
	}
	panelScopes.set(store, scopes)
}

/**
 * Whether every loaded panel group was read for this scope already: a page
 * that read its panels for a schema before the store named that schema (a
 * detail page opened by URL) has nothing to read again when it does.
 *
 * @param {object} store The dashboard store
 * @param {object} scope The scope the stores name now
 * @return {boolean} True when no loaded group was read for another scope
 * @spec openspec/specs/frontend-store-client-state/spec.md
 */
export function panelsHoldScope(store, scope) {
	const scopes = panelScopes.get(store) ?? {}
	const groups = [
		['chart', store.chartData],
		['statistics', store.statisticsData],
	].filter(([, data]) =>
		Object.values(data || {}).some(
			(value) => value !== null && value !== undefined,
		),
	)
	return groups.every(([group]) => scopes[group] === scopeKey(scope))
}

/**
 * The four chart panels.
 *
 * @type {Array<{group: string, key: string}>}
 */
const CHART_PANELS = PANELS.filter((panel) => panel.group === 'chart')

/**
 * The register list filter of the dashboard: the active register and schema,
 * where set. The stores are looked up now; their ids are read when the
 * returned function runs.
 *
 * @return {function(): object} The parameters, read on call.
 * @spec exclude Client-side scope of GET /api/dashboard.
 */
function registerListScope() {
	const registerStore = useRegisterStore()
	const schemaStore = useSchemaStore()
	return () => {
		const params = {}
		if (registerStore.registerItem?.id)
			params.registerId = registerStore.registerItem.id
		if (schemaStore.schemaItem?.id) params.schemaId = schemaStore.schemaItem.id
		return params
	}
}

/**
 * Whether the full register list is loaded (or was, for an initialised store).
 *
 * @param {object} store The dashboard store.
 * @return {boolean} True when the register list needs no read.
 * @spec openspec/specs/frontend-store-client-state/spec.md
 */
function registersInHand(store) {
	return store.isInitialized || store.registers.length > 0
}

/**
 * The register list read in flight: preload()'s, else the register list read; null when none is.
 *
 * @return {Promise|null} The read to wait for.
 * @spec openspec/specs/frontend-store-client-state/spec.md
 */
function pendingRegistersRead() {
	return preloadInFlight ?? registersInFlight
}

/**
 * The schema list to join the dashboard entries with: the schema store's list when it
 * holds one, otherwise its list read (shared with a read already in flight); null when
 * that read fails.
 *
 * @return {Promise<Array<object>|null>} The schema list items.
 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-the-dashboard-read-can-carry-schema-ids-with-their-statistics-only
 */
async function schemaListForJoin() {
	try {
		const schemaStore = useSchemaStore()
		if (
			Array.isArray(schemaStore.schemaList)
			&& schemaStore.schemaList.length > 0
		) {
			return schemaStore.schemaList
		}
		const result = await schemaStore.refreshSchemaList()
		return Array.isArray(result?.data) ? result.data : null
	} catch {
		return null
	}
}

/**
 * The dashboard entries with schema ids and statistics only, joined with the schema
 * list; null when either read fails or a schema is not in the list.
 *
 * @param {object} params The register and schema filter.
 * @return {Promise<Array<object>|null>} The entries as the full read sends them, or null.
 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-the-dashboard-read-can-carry-schema-ids-with-their-statistics-only
 */
async function joinedRegisters(params) {
	const [response, schemas] = await Promise.all([
		axios
			.get(generateUrl('/apps/openregister/api/v1/dashboard'), {
				params: { ...params, _schemas: 'stats' },
			})
			.catch(() => null),
		schemaListForJoin(),
	])
	if (response === null || schemas === null) {
		return null
	}
	return joinDashboardSchemas(response.data?.registers, schemas)
}

/**
 * Load the dashboard register list into the store: schema ids and statistics joined
 * with the schema list, or the full answer when the join cannot place every schema.
 *
 * @param {object} store The dashboard store.
 * @param {function(): object} params The register and schema filter, read on call.
 * @return {Promise<Array<object>>} The registers.
 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-the-dashboard-read-can-carry-schema-ids-with-their-statistics-only
 */
async function loadRegisters(store, params) {
	const scope = params()
	const joined = await joinedRegisters(scope)
	if (joined !== null) {
		store.registers = joined
		return store.registers
	}
	const response = await axios.get(
		generateUrl('/apps/openregister/api/v1/dashboard'),
		{ params: scope },
	)
	store.registers = response.data.registers
	return store.registers
}

export const useDashboardStore = defineStore('dashboard', {
	state: initialState,

	getters: {
		getRegisters: (state) => state.registers,
		isLoading: (state) => state.loading,
		getError: (state) => state.error,
		getSystemTotals: (state) => totalsEntry(state, 'System Totals'),
		getOrphanedItems: (state) => totalsEntry(state, 'Orphaned Items'),
		getDateRange: (state) => state.dateRange,
		getChartData: (state) => state.chartData,
		isChartLoading: (state) => state.chartLoading,
		getStatisticsData: (state) => state.statisticsData,
		isStatisticsLoading: (state) => state.statisticsLoading,
	},

	actions: {
		/**
		 * Set the date range for audit trail chart and refresh it
		 *
		 * @param {string|null} from - Start date
		 * @param {string|null} till - End date
		 * @return {void}
		 * @spec exclude store setter (local date-range state; triggers a fetch)
		 */
		setDateRange(from = null, till = null) {
			this.dateRange = { from, till }
			// Refresh audit trail chart when date range changes; a load still
			// in flight (the first page load) is waited for, not raced.
			this.fetchAuditTrailActionChart(true)
		},

		/**
		 * Initialize the dashboard store and set up watchers for register and schema changes
		 *
		 * @return {void}
		 * @spec openspec/specs/frontend-store-client-state/spec.md
		 */
		init() {
			const registerStore = useRegisterStore()
			const schemaStore = useSchemaStore()

			// Watch for changes in the active register or schema and refresh dashboard data
			watch(
				[
					() => registerStore.registerItem?.id,
					() => schemaStore.schemaItem?.id,
				],
				async () => {
					// Registers (sidebar tables), charts and statistics only read
					// the active register/schema ids, not each other: load them
					// side by side instead of one wave after another.
					await Promise.all([this.fetchRegisters(), this.fetchAllPanels()])
				},
			)
		},

		/**
		 * Fetch audit trail action chart data
		 *
		 * @param {boolean} queue Wait for a load in flight instead of skipping.
		 * @return {Promise<void>}
		 * @spec exclude API passthrough to GET /api/dashboard/charts/audit-trail-actions
		 */
		async fetchAuditTrailActionChart(queue = false) {
			return fetchPanel(
				this,
				{
					group: 'chart',
					key: 'auditTrailActions',
					path: 'charts/audit-trail-actions',
					params: () => ({
						from: this.dateRange.from,
						till: this.dateRange.till,
						...scopeParams(),
					}),
					log: 'Error fetching audit trail action chart:',
				},
				queue,
			)
		},

		/**
		 * Fetch objects by register chart data
		 *
		 * @return {Promise<void>}
		 * @spec exclude API passthrough to GET /api/dashboard/charts/objects-by-register
		 */
		async fetchObjectsByRegisterChart() {
			return fetchPanel(this, {
				group: 'chart',
				key: 'objectsByRegister',
				path: 'charts/objects-by-register',
				params: scopeParams,
				log: 'Error fetching objects by register chart:',
			})
		},

		/**
		 * Fetch objects by schema chart data
		 *
		 * @return {Promise<void>}
		 * @spec exclude API passthrough to GET /api/dashboard/charts/objects-by-schema
		 */
		async fetchObjectsBySchemaChart() {
			return fetchPanel(this, {
				group: 'chart',
				key: 'objectsBySchema',
				path: 'charts/objects-by-schema',
				params: scopeParams,
				log: 'Error fetching objects by schema chart:',
			})
		},

		/**
		 * Fetch objects by size chart data
		 *
		 * @return {Promise<void>}
		 * @spec exclude API passthrough to GET /api/dashboard/charts/objects-by-size
		 */
		async fetchObjectsBySizeChart() {
			return fetchPanel(this, {
				group: 'chart',
				key: 'objectsBySize',
				path: 'charts/objects-by-size',
				params: scopeParams,
				log: 'Error fetching objects by size chart:',
			})
		},

		/**
		 * Fetch the four charts: in one request (GET /api/dashboard/panels with
		 * `panels=` the chart keys) when none of them is loading, else the
		 * per-chart reads, which leave a chart already in flight to its own read.
		 *
		 * Each chart read paid Nextcloud's whole per-request cost, and on the
		 * register and schema details they shared the page's cores with every
		 * other read. A failed chart is logged like its own read and the others
		 * are kept; the first failure is rethrown, as the per-chart reads did.
		 *
		 * A page that knows its scope before the stores hold it (a detail page
		 * opened by URL with a numeric id) passes it as `scope`: it replaces the
		 * register and schema the stores name for this one read.
		 *
		 * @param {{registerId?: number, schemaId?: number}} [scope] Scope to read instead of the stores'
		 * @return {Promise<void>}
		 * @spec openspec/specs/built-in-dashboards/spec.md
		 */
		async fetchAllChartData(scope = {}) {
			if (!CHART_PANELS.some((panel) => this.chartLoading[panel.key])) {
				await fetchPanelsAtOnce(this, {
					params: storePanelParams(this, scope),
					panels: CHART_PANELS,
				})
				return
			}
			await Promise.all([
				this.fetchAuditTrailActionChart(),
				this.fetchObjectsByRegisterChart(),
				this.fetchObjectsBySchemaChart(),
				this.fetchObjectsBySizeChart(),
			])
		},

		/**
		 * Fetch audit trail statistics
		 *
		 * @param {number|null} hours - Number of hours to look back for recent activity (default: 24)
		 * @return {Promise<void>}
		 * @spec exclude API passthrough to GET /api/dashboard/statistics/audit-trail
		 */
		async fetchAuditTrailStatistics(hours = 24) {
			return fetchPanel(this, {
				group: 'statistics',
				key: 'auditTrailStats',
				path: 'statistics/audit-trail',
				params: () => ({ ...scopeParams(), hours }),
				log: 'Error fetching audit trail statistics:',
			})
		},

		/**
		 * Fetch action distribution data
		 *
		 * @param {number|null} hours - Number of hours to look back (default: 24)
		 * @return {Promise<void>}
		 * @spec exclude API passthrough to GET /api/dashboard/statistics/audit-trail-distribution
		 */
		async fetchActionDistribution(hours = 24) {
			return fetchPanel(this, {
				group: 'statistics',
				key: 'actionDistribution',
				path: 'statistics/audit-trail-distribution',
				params: () => ({ ...scopeParams(), hours }),
				log: 'Error fetching action distribution:',
			})
		},

		/**
		 * Fetch most active objects
		 *
		 * @param {number|null} limit - Number of results to return (default: 10)
		 * @param {number|null} hours - Number of hours to look back (default: 24)
		 * @return {Promise<void>}
		 * @spec exclude API passthrough to GET /api/dashboard/statistics/most-active-objects
		 */
		async fetchMostActiveObjects(limit = 10, hours = 24) {
			return fetchPanel(this, {
				group: 'statistics',
				key: 'mostActiveObjects',
				path: 'statistics/most-active-objects',
				params: () => ({ ...scopeParams(), limit, hours }),
				log: 'Error fetching most active objects:',
			})
		},

		/**
		 * Fetch all statistics data in parallel
		 *
		 * @param {number|null} hours - Number of hours to look back (default: 24)
		 * @param {number|null} limit - Number of results for most active objects (default: 10)
		 * @return {Promise<void>}
		 * @spec exclude parallel fan-out wrapper over statistic-fetch passthroughs
		 */
		async fetchAllStatistics(hours = 24, limit = 10) {
			await Promise.all([
				this.fetchAuditTrailStatistics(hours),
				this.fetchActionDistribution(hours),
				this.fetchMostActiveObjects(limit, hours),
			])
		},

		/**
		 * Fetch every chart and statistics panel: in one request when none of
		 * them is loading, else the per-panel reads (which leave a panel that is
		 * already in flight to its own read).
		 *
		 * @param {number|null} hours - Number of hours to look back (default: 24)
		 * @param {number|null} limit - Number of results for most active objects (default: 10)
		 * @return {Promise<void>}
		 * @spec openspec/specs/built-in-dashboards/spec.md
		 */
		async fetchAllPanels(hours = 24, limit = 10) {
			const busy = PANELS.some(
				(panel) => this[`${panel.group}Loading`][panel.key],
			)
			if (busy) {
				await Promise.all([
					this.fetchAllChartData(),
					this.fetchAllStatistics(hours, limit),
				])
				return
			}
			await fetchPanelsAtOnce(this, {
				params: storePanelParams(this, { hours, limit }),
			})
		},

		/**
		 * Preload dashboard data: registers, charts and statistics, side by side
		 * (none of them reads another's answer).
		 *
		 * @return {Promise<Array>}
		 * @spec openspec/specs/frontend-store-client-state/spec.md
		 */
		async preload() {
			if (!this.isInitialized && preloadInFlight === null) {
				preloadInFlight = Promise.all([
					loadRegistersOnce(this),
					this.fetchAllPanels(),
				]).finally(() => {
					preloadInFlight = null
				})
				await preloadInFlight
				this.isInitialized = true
			} else if (preloadInFlight !== null) {
				await preloadInFlight
			}
			return this.registers
		},

		/**
		 * Load the totals once, for views that show only the System Totals and
		 * Orphaned Items (the Registers sidebar): a totals-only read, without
		 * every register's entry, the charts and statistics `preload()` adds.
		 * Nothing is read when the full register list is already loaded, or
		 * while it is loading (preload() in flight).
		 *
		 * @return {Promise<Array>} The entries the totals getters read.
		 * @spec openspec/specs/frontend-store-client-state/spec.md
		 * @spec openspec/changes/archive/2026-11-30-dashboard-totals-only-read/tasks.md#task-2.1
		 */
		async preloadRegisters() {
			if (registersInHand(this)) {
				return this.registers
			}
			const pending = pendingRegistersRead()
			if (pending !== null) {
				await pending
				return this.registers
			}
			if (this.totals.length === 0) {
				await loadTotalsOnce(this)
			}
			return this.totals
		},

		/**
		 * Read the totals-only entries again for the current register and
		 * schema scope (a view that shows only the totals changed its scope).
		 *
		 * @return {Promise<Array>} The entries the totals getters read.
		 * @spec openspec/specs/frontend-store-client-state/spec.md
		 */
		async fetchTotals() {
			return readTotals(this)
		},

		/**
		 * Fetch registers for dashboard, filtered by the current register and schema from the stores
		 *
		 * @return {Promise<Array>}
		 * @spec exclude API passthrough to GET /api/dashboard (register list)
		 */
		async fetchRegisters() {
			const params = registerListScope()
			try {
				this.loading = true
				this.error = null
				return await loadRegisters(this, params)
			} catch (error) {
				console.error('Error fetching registers:', error)
				this.error = error.message || 'Failed to fetch registers'
				throw error
			} finally {
				this.loading = false
			}
		},

		/**
		 * Calculate sizes for a register and refresh
		 *
		 * @param {string} registerId - The ID of the register
		 * @return {Promise<boolean>}
		 * @spec exclude API passthrough to POST /api/dashboard/calculate/{registerId}
		 */
		async calculateSizes(registerId) {
			try {
				await axios.post(
					generateUrl(
						`/apps/openregister/api/v1/dashboard/calculate/${registerId}`,
					),
				)
				// Refresh the registers after calculation
				await this.fetchRegisters()
				return true
			} catch (error) {
				console.error('Error calculating sizes:', error)
				throw error
			}
		},

		/**
		 * Reset dashboard store state
		 *
		 * @return {void}
		 * @spec openspec/specs/frontend-store-client-state/spec.md
		 */
		reset() {
			Object.assign(this, initialState())
		},
	},
})

/**
 * Sets up watchers for register and schema changes to refresh dashboard data.
 * Call this function once in your app entry point after creating the stores.
 *
 * @return {void}
 * @spec openspec/specs/frontend-store-client-state/spec.md
 */
export function setupDashboardStoreWatchers() {
	const dashboardStore = useDashboardStore()
	const registerStore = useRegisterStore()
	const schemaStore = useSchemaStore()

	// Watch for changes in the active register or schema and refresh the
	// dashboard data a view has loaded. Only what is loaded: this watcher runs
	// on every OpenRegister page, and a page that shows no dashboard data (an
	// object, a register or schema list) read the dashboard and its panels on
	// each register or schema it selected, while a view that loads its own
	// data on mount (register or schema details) read it a second time.
	watch(
		[() => registerStore.registerItem?.id, () => schemaStore.schemaItem?.id],
		() => {
			// The register list (sidebar tables), using current store state;
			// a view that loaded only the totals (Registers sidebar) reads
			// the scoped totals again, without the full list
			if (dashboardStore.registers.length > 0) {
				dashboardStore.fetchRegisters()
			} else if (dashboardStore.totals.length > 0) {
				dashboardStore.fetchTotals()
			}
			// Every chart (dashboard charts) and statistics panel (audit
			// trail sidebar), in one request
			if (
				hasLoadedPanels(dashboardStore)
				&& !panelsHoldScope(dashboardStore, scopeParams())
			) {
				dashboardStore.fetchAllPanels()
			}
		},
	)
}

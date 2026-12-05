/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * The Dashboard's reads, started while the app is still being created.
 *
 * DashboardIndex mounts only after the whole app has rendered (on the
 * reference stack ~200 ms after the boot reads leave), and its widget reads
 * waited for that mount. When the page opens on the Dashboard, main.js starts
 * the same reads before mounting; the view then takes them over instead of
 * sending them again.
 *
 * @module views/dashboard/dashboardEarlyReads
 */

import { storedRange } from './kpiRange.js'

/** The reads started for the opening page, until the view takes them. */
let started = null

/**
 * Whether a router path is the Dashboard's.
 *
 * @param {string} path The app-relative router path.
 * @return {boolean} True for the Dashboard.
 * @spec openspec/specs/built-in-dashboards/spec.md
 */
export function isDashboardPath(path) {
	return path === '' || path === '/'
}

/**
 * Start the Dashboard's widget reads for the persisted KPI range: the
 * totals, the panels and charts, the audit-trail chart of the range, and the
 * search-trail statistics and popular terms.
 *
 * @param {object} stores The stores to read into.
 * @param {object} stores.dashboardStore The dashboard store.
 * @param {object} stores.searchTrailStore The search-trail store.
 * @return {void}
 * @spec openspec/specs/built-in-dashboards/spec.md
 */
export function startDashboardReads({ dashboardStore, searchTrailStore }) {
	const range = storedRange() || { from: null, till: null }
	dashboardStore.preloadRegisters()
	dashboardStore.fetchAllPanels()
	dashboardStore.fetchAllChartData()
	dashboardStore.setDateRange(range.from, range.till)
	started = {
		from: range.from,
		till: range.till,
		searchTrail: Promise.allSettled([
			searchTrailStore.fetchStatistics({ from: range.from, to: range.till }),
			searchTrailStore.fetchPopularTerms(),
		]),
	}
}

/**
 * Take the reads started for the opening page, once, when they were started
 * for the range the view shows; null otherwise (the view reads itself).
 *
 * @param {{from: string|null, till: string|null}} range The view's KPI range.
 * @return {{searchTrail: Promise<Array<object>>}|null} The started reads.
 * @spec openspec/specs/built-in-dashboards/spec.md
 */
export function takeDashboardReads(range) {
	const reads = started
	started = null
	if (reads === null || reads.from !== (range.from ?? null) || reads.till !== (range.till ?? null)) {
		return null
	}
	return reads
}

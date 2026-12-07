/**
 * Start the Dashboard's library widget chunks together with the view's own.
 *
 * The Dashboard view is a lazy chunk, and a library-typed widget (the `tasks`
 * inbox) is a second lazy chunk the widget registry loads only when
 * CnDashboardPage mounts that widget: after the view chunk (charts included)
 * has been fetched, evaluated and rendered. Its read then went out as a third
 * wave, ~200-300 ms after the dashboard's other reads, and held the page's
 * load event back. Asking the registry for those renderers when the route
 * asks for the view fetches both chunk groups at once.
 *
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import { getWidgetTypeEntry, loadLazyComponent } from '@conduction/nextcloud-vue'
import { dashboardStore, searchTrailStore } from '../../store/store.js'
import { dashboardWidgets } from './dashboardWidgets.js'
import { storedRange } from './kpiRange.js'

/**
 * How long reads started with the route stay the view's own: a view that
 * mounts later than this reads again.
 *
 * @type {number}
 */
export const EARLY_READS_TTL_MS = 10000

/**
 * The reads started with the route, until the view takes them.
 *
 * @type {{at: number, searchTrail: Promise<Array<object>>}|null}
 */
let earlyReads = null

/**
 * Start loading the registry renderer of every library-typed widget the
 * Dashboard shows. Slot (`custom`) widgets live in the view chunk itself and
 * an unknown type has nothing to load. Loading is fire-and-forget: the
 * registry's lazy component joins the same load when the widget mounts.
 *
 * @spec openspec/specs/frontend-app-bootstrap/spec.md
 * @param {Array<object>} [widgets] Widget definitions, the Dashboard's by default.
 * @return {Array<string>} The widget types whose renderer was asked for.
 */
export function preloadDashboardWidgets(widgets = dashboardWidgets()) {
	const started = []
	for (const widget of widgets) {
		const type = widget && widget.type
		if (!type || type === 'custom' || started.includes(type)) {
			continue
		}
		const entry = getWidgetTypeEntry(type)
		if (entry && entry.renderer) {
			loadLazyComponent(entry.renderer)
			started.push(type)
		}
	}
	return started
}

/**
 * Start the reads the Dashboard view sends on mount: the System Totals, the
 * charts and statistics (one panels read) and the two search-trail reads.
 *
 * The view chunk (charts, grid) is the largest of the app; sent from the
 * view's mounted hook these reads waited for it to download and evaluate,
 * a second wave after the app's boot reads. Started with the route they run
 * while it loads. The stores keep the answers and their loading flags, so
 * the view renders from them; takeDashboardReads() hands the view what is in
 * flight so it does not send the same reads again.
 *
 * @spec openspec/changes/dashboard-reads-start-with-the-route/tasks.md#task-1.1
 * @param {number} [now] The time, for tests.
 * @return {{at: number, searchTrail: Promise<Array<object>>}} The reads started.
 */
export function startDashboardReads(now = Date.now()) {
	const range = storedRange() ?? { from: null, till: null }
	// Their failures are logged and kept by the stores, as on mount.
	dashboardStore.preloadRegisters().catch(() => {})
	dashboardStore.fetchAllPanels().catch(() => {})
	earlyReads = {
		at: now,
		searchTrail: Promise.allSettled([
			searchTrailStore.fetchStatistics({ from: range.from, to: range.till }),
			searchTrailStore.fetchPopularTerms(),
		]),
	}
	return earlyReads
}

/**
 * The reads started with the route, once: null when none were started, or
 * when they were started too long ago to stand for this mount.
 *
 * @spec openspec/changes/dashboard-reads-start-with-the-route/tasks.md#task-1.2
 * @param {number} [now] The time, for tests.
 * @return {{at: number, searchTrail: Promise<Array<object>>}|null} The reads.
 */
export function takeDashboardReads(now = Date.now()) {
	const reads = earlyReads
	earlyReads = null
	if (reads === null || now - reads.at > EARLY_READS_TTL_MS) {
		return null
	}
	return reads
}

/**
 * The Dashboard route's loader: the view chunk, with its widget chunks and
 * its reads started alongside.
 *
 * @spec openspec/specs/frontend-app-bootstrap/spec.md
 * @spec openspec/changes/dashboard-reads-start-with-the-route/tasks.md#task-1.1
 * @return {Promise<object>} The DashboardIndex module.
 */
export function loadDashboardView() {
	preloadDashboardWidgets()
	startDashboardReads()
	return import('./DashboardIndex.vue')
}

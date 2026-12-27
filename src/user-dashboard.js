/**
 * User-dashboard entry bundle (ADR-019 Phase E, Option B).
 *
 * Mounts a Vue app inside the NC global dashboard tile created by
 * `OCA\OpenRegister\Dashboard\IntegrationDashboardWidget` (the "umbrella"
 * widget). The mounted app delegates to `CnIntegrationWidgetGrid`
 * with `surface="user-dashboard"`, which iterates the pluggable
 * integration registry and mounts each leaf's `user-dashboard` widget
 * via the registry's AD-19 fallback rule.
 *
 * Option B is locked over per-integration NC widgets: 24 separate
 * dashboard tiles would clutter the NC dashboard. One umbrella tile
 * lists everything that registers itself.
 *
 * The umbrella does NO data fetching itself — each leaf's widget
 * self-fetches based on its own props/context.
 *
 * @license EUPL-1.2
 */

/**
 * The umbrella app itself (`./user-dashboard/umbrella.js`: the widget grid,
 * the library stylesheet, translations and the integration registry) is
 * imported only once the tile exists. Nextcloud calls every registered
 * widget's `load()` on every Dashboard render, also when the user's layout
 * does not hold this tile, so this entry stays a few KB and carries no
 * dependencies: with no static import it never joins the shared vendor
 * chunk (user-dashboard.spec.js guards that).
 */

// The id IntegrationDashboardWidget::getId() returns.
const WIDGET_ID = 'openregister-integrations'
// Older dashboards rendered each widget into an element with that id.
const MOUNT_SELECTOR = '#' + WIDGET_ID
// IntegrationDashboardWidget::LEAF_SCRIPTS_STATE, as Nextcloud renders it.
const LEAF_SCRIPTS_STATE = '#initial-state-openregister-dashboard-leaf-scripts'

/**
 * The leaf bundle URLs the widget handed over (translations first, then each
 * providing app's `<app>-leaves` chunks), read without @nextcloud/initial-state
 * so this entry keeps no imports.
 *
 * @spec openspec/specs/integration-registry/spec.md#requirement-a-leafs-client-half-must-be-loaded-on-consuming-pages
 * @return {string[]} Script URLs, in load order
 */
function leafScriptUrls() {
	const input = document.querySelector(LEAF_SCRIPTS_STATE)
	if (input === null) {
		return []
	}
	try {
		const urls = JSON.parse(atob(input.value))
		return Array.isArray(urls)
			? urls.filter((url) => typeof url === 'string')
			: []
	} catch {
		return []
	}
}

/**
 * Load the leaf bundles once the tile is drawn. Nextcloud calls the widget's
 * load() on every Dashboard, also without this tile on the layout, so the
 * bundles are not on the page until here. `async = false` keeps the order:
 * an app's translations run before its leaves, which may translate a label
 * at import. The integration registry is reactive, so a leaf registering
 * after the grid mounted still renders.
 *
 * @spec openspec/specs/integration-registry/spec.md#requirement-a-leafs-client-half-must-be-loaded-on-consuming-pages
 * @return {void}
 */
function loadLeafScripts() {
	for (const url of leafScriptUrls()) {
		if (document.querySelector('script[src="' + url + '"]') !== null) {
			continue
		}
		const script = document.createElement('script')
		script.src = url
		script.async = false
		document.head.appendChild(script)
	}
}

/**
 * Show a loading state in the tile at once, while the umbrella chunk loads
 * (PERF-LANE 2b: a dashboard widget never leaves its panel empty while its
 * code arrives). Nextcloud core's own spinner class, so this entry stays free
 * of imports; `aria-busy` tells assistive technology the panel is loading.
 *
 * @spec openspec/changes/archive/2026-07-07-frontend-code-splitting-and-fetch-efficiency/tasks.md
 * @param {HTMLElement} el The tile element
 * @return {void}
 */
function showLoading(el) {
	const spinner = document.createElement('div')
	spinner.className = 'icon-loading'
	spinner.dataset.openregisterLoading = '1'
	spinner.style.minHeight = '64px'
	el.appendChild(spinner)
	el.setAttribute('aria-busy', 'true')
}

/**
 * Take the loading state out of the tile again: the grid has mounted, or the
 * chunk failed.
 *
 * @spec openspec/changes/archive/2026-07-07-frontend-code-splitting-and-fetch-efficiency/tasks.md
 * @param {HTMLElement} el The tile element
 * @return {void}
 */
function hideLoading(el) {
	el.querySelectorAll('[data-openregister-loading]').forEach((spinner) =>
		spinner.remove(),
	)
	el.removeAttribute('aria-busy')
}

/**
 * Mount the umbrella app into a tile element, once.
 *
 * @spec openspec/changes/archive/2026-07-07-frontend-code-splitting-and-fetch-efficiency/tasks.md
 * @param {HTMLElement} el The tile element
 * @return {void}
 */
function mountInto(el) {
	// Guard against double-mount when NC reloads the widget (e.g. on
	// dashboard layout change).
	if (el.dataset.openregisterMounted === '1') {
		return
	}
	el.dataset.openregisterMounted = '1'
	showLoading(el)
	loadLeafScripts()

	import(
		/* webpackChunkName: "user-dashboard-umbrella" */ './user-dashboard/umbrella.js'
	)
		.then(({ mountUmbrellaApp }) => {
			mountUmbrellaApp(el)
			hideLoading(el)
		})
		.catch((error) => {
			hideLoading(el)
			el.dataset.openregisterMounted = ''
			// No logger import here: any package import would put this entry
			// back on the shared vendor chunk.
			// eslint-disable-next-line no-console
			console.error(
				'OpenRegister: could not load the dashboard integrations',
				error,
			)
		})
}

/**
 * Hand the dashboard a callback for the tile.
 *
 * Nextcloud's dashboard (`OCA.Dashboard.register`) calls it with the panel
 * element, and only when the user's layout holds the tile; until then the
 * panel shows a spinner. Without this registration the tile never mounted.
 *
 * @spec openspec/changes/archive/2026-07-07-frontend-code-splitting-and-fetch-efficiency/tasks.md
 * @return {boolean} Whether the dashboard API was there
 */
function registerWithDashboard() {
	const dashboard = window.OCA?.Dashboard
	if (typeof dashboard?.register !== 'function') {
		return false
	}
	dashboard.register(WIDGET_ID, (el) => mountInto(el))
	return true
}

/**
 * Register with the dashboard, or mount into an element with the widget id.
 *
 * @return {boolean} Whether there is nothing left to wait for
 */
function mountUmbrella() {
	if (registerWithDashboard()) {
		return true
	}
	const el = document.querySelector(MOUNT_SELECTOR)
	if (el === null) {
		return false
	}
	mountInto(el)
	return true
}

/**
 * Schedule mount: try immediately, then on DOMContentLoaded, then
 * poll briefly (the dashboard API or the tile can appear after this
 * script has run).
 */
function scheduleMount() {
	if (mountUmbrella() === true) {
		return
	}

	let done = false
	const tryMount = () => {
		if (done === false && mountUmbrella() === true) {
			done = true
		}
		return done
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', tryMount, { once: true })
	}

	// Polling window for a late dashboard. Stops as soon as it is
	// found or after ~3 seconds.
	let attempts = 0
	const interval = window.setInterval(() => {
		attempts += 1
		if (tryMount() === true || attempts >= 30) {
			window.clearInterval(interval)
		}
	}, 100)
}

scheduleMount()

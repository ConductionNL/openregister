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
import { dashboardWidgets } from './dashboardWidgets.js'

/**
 * The widget's type when its renderer still has to be asked for: not a slot
 * (`custom`) widget, not a type already started, not a widget without a type.
 *
 * @param {object} widget A widget definition
 * @param {Array<string>} started The types already asked for
 * @return {string|null} The type, or null when there is nothing to load
 */
function preloadableType(widget, started) {
	const type = widget && widget.type
	return !type || type === 'custom' || started.includes(type) ? null : type
}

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
		const type = preloadableType(widget, started)
		if (type === null) {
			continue
		}
		const renderer = rendererOf(type)
		if (renderer) {
			loadLazyComponent(renderer)
			started.push(type)
		}
	}
	return started
}

/**
 * The registry renderer of a widget type, if the registry knows one.
 *
 * @param {string} type The widget type.
 * @return {unknown} The renderer (a lazy component), or null.
 */
function rendererOf(type) {
	return getWidgetTypeEntry(type)?.renderer || null
}

/**
 * The Dashboard route's loader: the view chunk, with its widget chunks
 * started alongside.
 *
 * @spec openspec/specs/frontend-app-bootstrap/spec.md
 * @return {Promise<object>} The DashboardIndex module.
 */
export function loadDashboardView() {
	preloadDashboardWidgets()
	return import('./DashboardIndex.vue')
}

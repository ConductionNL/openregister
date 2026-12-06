/**
 * Which form of the boot schema list a page reads.
 *
 * Every OpenRegister page reads the schema list at boot. In full it carries every
 * schema's property definitions (1.76 MB on a fleet install, most of it properties),
 * while some pages read it for names and ids only. Those pages read the summary
 * (`?_view=summary`); every other page, and any modal or dialog opened on a summary
 * page, reads the full list before it needs a schema's properties.
 *
 * @spec openspec/specs/runtime-schema-api/spec.md#requirement-the-schema-list-can-be-read-as-a-summary-without-property-definitions
 */

import { watch } from 'vue'

/**
 * The manifest pages whose view and sidebar read the schema list for names and ids
 * only. Add a page only after checking every schema read of its view and sidebar.
 */
export const SUMMARY_SCHEMA_LIST_PAGES = Object.freeze([
	'dashboard',
	'deleted',
	'audit-trails',
	'search-trails',
])

/**
 * Whether a route reads the summary schema list.
 *
 * @param {object|null|undefined} route A resolved route.
 * @return {boolean} True for a summary page.
 * @spec openspec/specs/runtime-schema-api/spec.md#requirement-the-schema-list-can-be-read-as-a-summary-without-property-definitions
 */
export function readsSummarySchemaList(route) {
	return typeof route?.name === 'string' && SUMMARY_SCHEMA_LIST_PAGES.includes(route.name)
}

/**
 * The route the browser is on now, resolved before the first navigation runs.
 *
 * @param {object} router The router.
 * @return {object|null} The route, or null when it cannot be resolved.
 */
function currentRoute(router) {
	try {
		return router.resolve(router.options.history.location)
	} catch {
		return null
	}
}

/**
 * Set the schema store's list form from the page being loaded, and switch it to the
 * full list when the reader leaves the summary pages or opens a modal or dialog.
 * Call once, after the router and the stores are installed and before the app mounts
 * (the boot read starts on mount).
 *
 * @param {object} router The router.
 * @param {object} stores The stores.
 * @param {object} stores.schemaStore The schema store.
 * @param {object} stores.navigationStore The navigation store (modal and dialog).
 * @return {void}
 * @spec openspec/specs/runtime-schema-api/spec.md#requirement-the-schema-list-can-be-read-as-a-summary-without-property-definitions
 */
export function followSchemaListMode(router, { schemaStore, navigationStore }) {
	if (!readsSummarySchemaList(currentRoute(router))) {
		return
	}
	schemaStore.useSummarySchemaList()

	let full = false
	let removeGuard = () => {}
	let stopWatching = () => {}
	const needFull = () => {
		if (full) {
			return
		}
		full = true
		stopWatching()
		removeGuard()
		schemaStore.needFullSchemaList()
	}
	removeGuard = router.beforeEach((to) => {
		if (!readsSummarySchemaList(to)) {
			needFull()
		}
	})
	stopWatching = watch(
		() => Boolean(navigationStore.modal) || Boolean(navigationStore.dialog),
		(open) => {
			if (open) {
				needFull()
			}
		},
	)
}

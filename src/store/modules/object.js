/**
 * Object store using @conduction/nextcloud-vue with an adapter for the existing app API.
 * Delegates to the package's createObjectStore; maps register/schema context to type slug
 * and exposes getCollection, objectItem, refreshObjectList, etc. via the package store API.
 */

import {
	auditTrailsPlugin,
	createObjectStore,
	filesPlugin,
	lifecyclePlugin,
	liveUpdatesPlugin,
	registerMappingPlugin,
	relationsPlugin,
	searchPlugin,
	selectionPlugin,
} from '@conduction/nextcloud-vue'
import { getActivePinia } from 'pinia'
import { ensureTypeWithSlugs, slugsOfPair } from '../objectTypeSlugs.js'
import { useRegisterStore } from './register.js'
import { useSchemaStore } from './schema.js'

/**
 * The register and schema an object list is for: the options', else the
 * active ones.
 *
 * @param {import('pinia').Pinia} pinia The pinia instance.
 * @param {object} options The refresh options.
 * @return {{registerId: (string|number), schemaId: (string|number)}} The ids.
 * @throws {Error} When either is missing.
 */
function listScope(pinia, options) {
	const registerStore = useRegisterStore(pinia)
	const schemaStore = useSchemaStore(pinia)
	const registerId = options.register ?? registerStore.registerItem?.id
	const schemaId = options.schema ?? schemaStore.schemaItem?.id
	if (!registerId || !schemaId) {
		throw new Error('Register and schema are required.')
	}
	return { registerId, schemaId }
}

/**
 * The canonical slugs of a register/schema pair, from the register and schema
 * stores when they hold that pair: handed to registerObjectType() so a live
 * subscription to the type does not read the register and schema again just
 * to learn them (nextcloud-vue liveUpdates' lazy slug fetch).
 *
 * @param {object} pinia The active pinia.
 * @param {{registerId: (string|number), schemaId: (string|number)}} pair The register and schema ids.
 * @return {{registerSlug?: string, schemaSlug?: string}} The slugs the stores know.
 * @spec openspec/changes/archive/2026-12-11-object-page-shares-its-context-reads/tasks.md
 */
export function knownTypeSlugs(pinia, { registerId, schemaId }) {
	return slugsOfPair(
		{
			register: useRegisterStore(pinia).registerItem,
			schema: useSchemaStore(pinia).schemaItem,
		},
		{ register: registerId, schema: schemaId },
	)
}

// The refresh options an object list passes on, and the query parameter each becomes.
const LIST_OPTION_PARAMS = [
	['limit', '_limit'],
	['page', '_page'],
	['search', '_search'],
]

/**
 * The query parameters of an object list: the filters plus the options that are set.
 *
 * @param {object} filters The store's filters.
 * @param {object} options The refresh options.
 * @return {object} The parameters.
 */
function listParams(filters, options) {
	const params = { ...filters }
	for (const [option, param] of LIST_OPTION_PARAMS) {
		if (options[option] !== null && options[option] !== undefined)
			params[param] = options[option]
	}
	return params
}

/**
 * The answer an object list refresh gives its callers.
 *
 * @param {Array} results The objects.
 * @param {object} pag The collection's pagination.
 * @return {{response: object, data: object}} The answer.
 */
function listAnswer(results, pag) {
	return {
		response: {},
		data: {
			results,
			total: pag.total,
			page: pag.page,
			pages: pag.pages,
			limit: pag.limit,
			offset: (pag.page - 1) * pag.limit,
		},
	}
}

/**
 * Whether a selection entry is an id itself rather than an object carrying one.
 *
 * @param {string|number|object|null|undefined} entry The selection entry.
 * @return {boolean} True for a string or number.
 */
function isScalarId(entry) {
	return typeof entry === 'string' || typeof entry === 'number'
}

/**
 * The id of one selection entry: the id itself, or the object's top-level or
 * `@self` id; null when it carries none.
 *
 * @param {string|number|object|null|undefined} entry The selection entry.
 * @return {string|null} The id.
 */
function objectIdOf(entry) {
	if (isScalarId(entry)) return String(entry)
	return embeddedIdOf(entry)
}

/**
 * The id an object entry carries, top-level or under `@self`; null for none
 * (and for a null or undefined entry).
 *
 * @param {object|null|undefined} entry The selection entry.
 * @return {string|null} The id.
 */
function embeddedIdOf(entry) {
	return entry?.id ?? entry?.['@self']?.id ?? null
}

/**
 * The deletable ids of a selection, whatever the call site hands over.
 *
 * The call sites are not consistent: some map `selectedObjects` to `obj.id`,
 * some pass the objects themselves, and an OpenRegister object carries its id
 * both top-level and under `@self.id`. Anything falsy MUST be dropped — the
 * package store's `_buildUrl(type, id)` appends `/${id}` only `if (id)`, so an
 * undefined id silently produces a DELETE against the COLLECTION url
 * (`/api/objects/27/116`) instead of one object. That is not a no-op: it is a
 * 405 per selected row.
 *
 * @param {Array|string|number|object|null|undefined} ids The selection, or a single entry.
 * @return {Array<string>} The resolved ids.
 */
function resolveObjectIds(ids) {
	return (Array.isArray(ids) ? ids : [ids])
		.map(objectIdOf)
		.filter((id) => id !== null && id !== '')
}

/**
 * Derive current type slug from register and schema stores.
 *
 * @param {import('pinia').Pinia} pinia - The pinia instance
 * @return {string} - The current type slug
 */
function getCurrentType(pinia) {
	if (!pinia) return ''
	const registerStore = useRegisterStore(pinia)
	const schemaStore = useSchemaStore(pinia)
	const registerId = registerStore.registerItem?.id ?? ''
	const schemaId = schemaStore.schemaItem?.id ?? ''
	return `${registerId}-${schemaId}`.replace(/^-|-$/g, '') || ''
}

/**
 * The adapter's getters: derived client state from the register and schema stores.
 */
const objectGetters = {
	/**
	 * @spec exclude Derived client-state getter — composes a type slug from the register/schema stores. No backend contract.
	 */
	currentType() {
		return getCurrentType(getActivePinia())
	},

	/**
	 * @spec exclude Derived client-state getter — proxies the active schema from the schema store. No backend contract.
	 */
	activeSchema() {
		const pinia = getActivePinia()
		if (!pinia) return null
		return useSchemaStore(pinia).schemaItem
	},
}

/**
 * The adapter's actions: the app API the views call, delegating to the package store.
 */
const objectActions = {
	/**
	 * Soft-delete several objects of the current register/schema in one action.
	 *
	 * Called by MassDeleteObject.vue and SearchIndex.vue. Those call sites
	 * existed while this method did NOT, so `objectStore.massDeleteObject`
	 * was undefined and the bulk-delete confirm button threw a TypeError
	 * before any request was made — the modal simply never progressed.
	 *
	 * Delegates to the package store's `deleteObjects(type, ids)`, whose
	 * `{ successfulIds, failedIds }` return shape is exactly what the
	 * callers already destructure.
	 *
	 * @param {Array<string>} ids The object ids to delete.
	 *
	 * @return {Promise<{successfulIds: Array<string>, failedIds: Array<string>}>} Per-id outcome.
	 *
	 * @spec exclude Adapter delegating to the @conduction/nextcloud-vue package object store (deleteObjects); the delete contract is owned by the shared library, not this app.
	 */
	async massDeleteObject(ids = []) {
		const type = getCurrentType(getActivePinia())
		if (!type) {
			throw new Error('Register and schema are required.')
		}

		// Normalised and falsy ids dropped: see resolveObjectIds.
		const resolved = resolveObjectIds(ids)

		if (resolved.length === 0) {
			throw new Error(
				'No deletable object ids could be resolved from the selection.',
			)
		}

		return await this.deleteObjects(type, resolved)
	},

	/**
	 * Ensure the current register/schema type is registered in the package store, then fetch collection.
	 *
	 * @param {object} [options] Fetch options: register, schema, limit, page, search
	 *
	 * @spec exclude Adapter delegating to the @conduction/nextcloud-vue package object store (fetchCollection); the data-fetch contract is owned by the shared library, not this app.
	 */
	async refreshObjectList(options = {}) {
		const pinia = getActivePinia()
		if (!pinia) return { response: null, data: {} }
		const scope = listScope(pinia, options)
		const { registerId, schemaId } = scope
		const type = `${registerId}-${schemaId}`
		const slugs = knownTypeSlugs(pinia, scope)
		const entry = { type, register: registerId, schema: schemaId, slugs }
		ensureTypeWithSlugs(this, entry)
		const params = listParams(this.filters, options)
		const results = await this.fetchCollection(type, params)
		return listAnswer(results, this.getPagination(type))
	},

	setObjectItem(item) {
		this.objectItem = item || false
	},

	setFilters(filters) {
		this.filters = { ...this.filters, ...filters }
	},

	setAuditTrailItem(item) {
		this.auditTrailItem = item || false
	},

	// Stub: DashboardSideBar.vue + SearchSideBar.vue call this on
	// mount + schema change. The implementation that originally
	// lived alongside them was refactored out, but the call sites
	// remained — and on routes where those side-bars mount, the
	// missing method throws a TypeError mid-bootstrap, which kills
	// every subsequent mounted() hook in the SPA (including App.vue).
	// A no-op stub lets the SPA finish mounting; the original
	// behaviour (per-column filter init) is now handled inline by
	// the filter components themselves.
	/**
	 * @spec exclude Intentional no-op compatibility stub — keeps stale call sites safe; behaviour moved into the filter components.
	 */
	initializeColumnFilters() {
		// Intentionally empty.
	},

	// Stub: paired with initializeColumnFilters above. Called from
	// the same code paths in DashboardSideBar.vue when a schema
	// becomes available. The new schema-aware property store
	// handles this elsewhere; a no-op keeps the call site safe.
	/**
	 * @spec exclude Intentional no-op compatibility stub — keeps stale call sites safe; behaviour moved into the schema-aware property store.
	 */
	initializeProperties() {
		// Intentionally empty.
	},
}

/**
 * The plugin adapting the package object store to the app's register/schema API.
 *
 * @return {object} The plugin.
 */
function openregisterObjectPlugin() {
	return {
		name: 'openregisterObject',

		state: () => ({
			objectItem: false,
			filters: {},
			auditTrailItem: false,
		}),

		getters: objectGetters,
		actions: objectActions,
	}
}

/** Package object store — use for type 'search' on the search page; exported for SearchIndex/SearchSideBar. */
export const useObjectStore = createObjectStore('openregister-objects', {
	plugins: [
		filesPlugin(),
		auditTrailsPlugin(),
		relationsPlugin(),
		registerMappingPlugin(),
		lifecyclePlugin(),
		searchPlugin(),
		selectionPlugin(),
		// Live updates (adopt-live-updates-ui): exposes subscribe(type, id?) /
		// unsubscribe(handle) backed by @nextcloud/notify_push with polling
		// fallback. Inert until the first subscribe() call — the object list
		// (ObjectsList.vue) subscribes to the or-collection event for the
		// current register+schema, the detail view (ObjectDetails.vue) to the
		// or-object event for the open object. Events are refetch hints only:
		// the plugin re-runs fetchCollection/fetchObject through this store.
		liveUpdatesPlugin(),
		openregisterObjectPlugin(),
	],
})

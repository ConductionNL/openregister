/*!
 * MDM Quality Store Module
 *
 * Backs the steward-facing "Data quality" views (Data Quality dashboard,
 * Duplicate Candidates, Master entities, Queue / sync-health, Merge
 * Operations) added by the mdm-frontend (#3) and mdm-merge-ui (#C) changes.
 * Mirrors `reports.js`: Options-API `defineStore` + `@nextcloud/axios` +
 * `generateUrl`, no custom store base class. The read-only actions are
 * GET-only passthroughs; the merge actions (`previewMerge`, `executeMerge`,
 * `fetchMergeOperations`, `reverseMerge`) are thin wrappers over the
 * already-merged MDM merge engine (#B); the conflict-resolution actions
 * (`setAttributeOverride`, `clearAttributeOverride`, `persistTrustRule`) are
 * thin wrappers over the per-object override endpoint (#E) and the generic
 * object CRUD surface (ADR-022) — no merge/survivorship logic lives
 * client-side.
 *
 * @package
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 *
 * @spec openspec/specs/mdm-frontend/spec.md
 * @spec openspec/specs/mdm-merge-ui/spec.md
 * @spec openspec/changes/mdm-survivorship-override/tasks.md#2.1
 */

import { readSessionSourcePick, writeSessionSourcePick } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { defineStore } from 'pinia'
import { whileLoading } from './loadingState.js'

const API_BASE = generateUrl('/apps/openregister/api/v1')

/** The fields of a trust rule that persistTrustRule sends. */
const TRUST_RULE_FIELDS = [
	'entityType',
	'attribute',
	'sourceSystem',
	'trustTier',
	'rationale',
]

// The lowest-quality objects listing: its path, state names, fallback error text and log tag.
const LOW_QUALITY_LISTING = {
	path: 'quality',
	keys: {
		items: 'lowQualityObjects',
		total: 'lowQualityTotal',
		limit: 'lowQualityLimit',
		offset: 'lowQualityOffset',
	},
	failure: 'Failed to fetch lowest-quality objects',
	tag: '[quality.fetchLowQualityObjects]',
}

// The duplicate candidates listing: its path, state names, fallback error text and log tag.
const DUPLICATES_LISTING = {
	path: 'duplicates',
	keys: {
		items: 'duplicates',
		total: 'duplicatesTotal',
		limit: 'duplicatesLimit',
		offset: 'duplicatesOffset',
	},
	failure: 'Failed to fetch duplicate candidates',
	tag: '[quality.fetchDuplicates]',
}

/**
 * Read one page of a (register, schema)-scoped listing into the store.
 *
 * Paging falls back to the page the store holds; the answer's own paging
 * wins when it names one.
 *
 * @param {object} store The quality store.
 * @param {object} page `{ path, register, schema, params, keys, failure, tag }`:
 * the listing path, the scope, the request parameters, the state names of
 * `{ items, total, limit, offset }`, the fallback error text and the log tag.
 * @return {Promise<object>} The answer.
 */
async function readScopedPage(store, page) {
	const { keys, params } = page
	return whileLoading(store, {
		failure: page.failure,
		log: (e) => console.error(page.tag, e),
		run: async () => {
			const asked = {
				limit: params.limit ?? store[keys.limit],
				offset: params.offset ?? store[keys.offset],
			}
			const response = await axios.get(
				`${API_BASE}/objects/${page.path}/${encodeURIComponent(page.register)}/${encodeURIComponent(page.schema)}`,
				{ params: { ...params, ...asked } },
			)
			const data = response.data ?? {}
			keepPage(store, { keys, data, asked })
			return data
		},
	})
}

/**
 * Send one request with the store's loading flag raised; a failure is stored,
 * logged under the action's tag and rethrown.
 *
 * @param {object} store The quality store.
 * @param {{send: function(): Promise<object>, failure: string, tag: string, keep: (function(unknown): unknown|undefined)}} request
 *     What sends the request, the fallback error text, the log tag and, optionally,
 *     what stores the answer's data and gives the result.
 * @return {Promise<unknown>} The answer's data, or what `keep` made of it.
 * @spec exclude Client-side loading and error state around API passthroughs.
 */
function sendRequest(store, request) {
	const keep = request.keep ?? ((data) => data)
	return whileLoading(store, {
		failure: request.failure,
		log: (e) => console.error(request.tag, e),
		run: async () => keep((await request.send()).data),
	})
}

/**
 * The path of object references below the API, each one URL-encoded.
 *
 * @param {...(string|number)} refs The register, schema, object or other references.
 * @return {string} The references joined by slashes.
 * @spec exclude Client-side building of an API path.
 */
function refPath(...refs) {
	return refs.map((ref) => encodeURIComponent(ref)).join('/')
}

/**
 * The list a selector read answers: under `results`, or the answer itself.
 *
 * @param {unknown} data The answer.
 * @return {Array<object>} The list.
 * @spec exclude Client-side read of a selector answer.
 */
function selectorList(data) {
	return data?.results ?? data ?? []
}

/**
 * Store one answered listing page; paging the answer leaves out stays as asked.
 *
 * @param {object} store The quality store.
 * @param {{keys: object, data: object, asked: {limit: number, offset: number}}} page
 *     The state names of `{ items, total, limit, offset }`, the answer and the asked paging.
 * @return {void}
 * @spec exclude Client-side state of a quality listing page.
 */
function keepPage(store, page) {
	const { keys, data, asked } = page
	store[keys.items] = data.items ?? []
	store[keys.total] = data.total ?? 0
	store[keys.limit] = data.limit ?? asked.limit
	store[keys.offset] = data.offset ?? asked.offset
}

/**
 * The objects of a listing answer, under `results` or `items`.
 *
 * @param {object} data The answer.
 * @return {Array<object>} The objects.
 * @spec exclude Client-side read of a listing answer.
 */
function answeredItems(data) {
	return data.results ?? data.items ?? []
}

/**
 * Store one answered page of merge operations; paging the answer leaves out stays as asked.
 *
 * @param {object} store The quality store.
 * @param {{data: object, asked: {limit: number, offset: number}}} page The answer and the asked paging.
 * @return {void}
 * @spec exclude Client-side state of the merge operations listing.
 */
function keepMergeOperations(store, page) {
	const { data, asked } = page
	store.mergeOperations = answeredItems(data)
	store.mergeOperationsTotal = data.total ?? store.mergeOperations.length
	store.mergeOperationsLimit = data.limit ?? asked.limit
	store.mergeOperationsOffset = data.offset ?? asked.offset
}

/**
 * The quality store's selection and quality listings, before anything loads.
 *
 * @return {object} The state.
 * @spec exclude Client-side initial state of the quality store.
 */
function qualityListingState() {
	// The pick made earlier in the session, shared with the library's picker pages.
	const pick = readSessionSourcePick()

	return {
		// Shared (register, schema) selection — held here so switching
		// between the MDM views keeps the same selection.
		selectedRegister: pick.register || null,
		selectedSchema: pick.schema || null,
		registers: [],
		schemas: [],
		qualityStats: null,
		...emptyListing('lowQualityObjects', 'lowQuality'),
		...emptyListing('duplicates', 'duplicates'),
	}
}

/**
 * The quality store's master entity, merge and webhook state, before anything loads.
 *
 * @return {object} The state.
 * @spec exclude Client-side initial state of the quality store.
 */
function qualityMergeState() {
	return {
		masterEntities: [],
		masterEntitiesTotal: 0,
		goldenRecord: null,
		...emptyListing('mergeOperations', 'mergeOperations'),
		webhooks: [],
		webhookStats: {},
		webhookFailures: [],
		loading: false,
		error: null,
	}
}

/**
 * An empty paged listing: no items, page size 20 from the start.
 *
 * @param {string} items The state name of the items.
 * @param {string} prefix The prefix of its Total, Limit and Offset state names.
 * @return {object} The state.
 * @spec exclude Client-side initial state of the quality store.
 */
function emptyListing(items, prefix) {
	return {
		[items]: [],
		[`${prefix}Total`]: 0,
		[`${prefix}Limit`]: 20,
		[`${prefix}Offset`]: 0,
	}
}

/**
 * Load the webhooks, their delivery stats and the recent failed deliveries
 * into the store; with no webhooks, nothing more is asked.
 *
 * @param {object} store The quality store
 * @return {Promise<object>} The webhooks, stats by webhook id and failures
 */
async function loadWebhookHealth(store) {
	const listResponse = await axios.get(`${API_BASE}/webhooks`)
	const webhooks = listResponse.data?.results ?? []
	store.webhooks = webhooks

	if (webhooks.length === 0) {
		return clearWebhookHealth(store)
	}

	store.webhookStats = Object.fromEntries(
		await Promise.all(webhooks.map(webhookStatsEntry)),
	)
	store.webhookFailures = await fetchRecentWebhookFailures()
	return webhookHealthOf(store)
}

/**
 * The webhook health the store holds.
 *
 * @param {object} store The quality store
 * @return {object} The webhooks, stats by webhook id and failures
 */
function webhookHealthOf(store) {
	return {
		webhooks: store.webhooks,
		stats: store.webhookStats,
		failures: store.webhookFailures,
	}
}

/**
 * Empty the webhook stats and failures when there are no webhooks.
 *
 * @param {object} store The quality store
 * @return {object} The empty webhook health
 */
function clearWebhookHealth(store) {
	store.webhookStats = {}
	store.webhookFailures = []
	return { webhooks: [], stats: {}, failures: [] }
}

/**
 * One webhook's delivery stats as an `[id, stats]` entry; null stats when
 * they cannot be read.
 *
 * @param {object} webhook The webhook
 * @return {Promise<Array>} The entry
 */
async function webhookStatsEntry(webhook) {
	try {
		const statsResponse = await axios.get(
			`${API_BASE}/webhooks/${encodeURIComponent(webhook.id)}/logs/stats`,
		)
		return [webhook.id, statsResponse.data ?? {}]
	} catch (e) {
		console.error('[quality.fetchWebhookHealth] per-webhook stats failed', {
			webhook,
			error: e,
		})
		return [webhook.id, null]
	}
}

/**
 * The recent failed webhook deliveries.
 *
 * @return {Promise<Array<object>>} The failed deliveries
 */
async function fetchRecentWebhookFailures() {
	const failuresResponse = await axios.get(`${API_BASE}/webhooks/logs`, {
		params: { success: 'false' },
	})
	return failuresResponse.data?.results ?? []
}

/**
 * The slug of the listed item a reference names by id or slug, or the reference itself as text.
 *
 * @param {Array<object>} list The loaded registers or schemas.
 * @param {string|number|null} ref The id or slug, or null for none.
 * @return {string} The slug, or '' for none.
 */
function slugFor(list, ref) {
	if (ref === null || ref === undefined || ref === '') {
		return ''
	}
	const found = (Array.isArray(list) ? list : []).find(
		(item) => String(item.id) === String(ref) || item.slug === ref,
	)
	return String(found?.slug || ref)
}

export const useQualityStore = defineStore('quality', {
	state: () => ({
		...qualityListingState(),
		...qualityMergeState(),
	}),
	getters: {
		isLoading: (state) => state.loading,
		getError: (state) => state.error,
		hasSelection: (state) =>
			Boolean(state.selectedRegister && state.selectedSchema),
	},
	actions: {
		/**
		 * Clear the store error.
		 *
		 * @spec exclude store setter (clears local error state)
		 */
		clearError() {
			this.error = null
		},

		/**
		 * Set the shared (register, schema) selection used by every MDM view.
		 *
		 * @param {string|number|null} register Register id/slug.
		 * @param {string|number|null} schema   Schema id/slug.
		 * @spec openspec/specs/mdm-frontend/spec.md#scenario-selection-persists-across-mdm-views
		 */
		setSelection(register, schema) {
			this.selectedRegister = register || null
			this.selectedSchema = schema || null
			// The library's picker matches its options by slug, so the pick is written as slugs.
			writeSessionSourcePick({
				register: slugFor(this.registers, this.selectedRegister),
				schema: slugFor(this.schemas, this.selectedSchema),
			})
		},

		/**
		 * List registers (extended with their schemas) for the register/schema
		 * selector.
		 *
		 * @spec exclude API passthrough to GET /api/registers?_extend[]=schemas (selector data source)
		 */
		async fetchRegisters() {
			return sendRequest(this, {
				failure: 'Failed to fetch registers',
				tag: '[quality.fetchRegisters]',
				send: () =>
					axios.get(`${API_BASE}/registers`, {
						params: { '_extend[]': 'schemas' },
					}),
				keep: (data) => {
					this.registers = selectorList(data)
					return this.registers
				},
			})
		},

		/**
		 * List the schemas belonging to a register, for the schema selector.
		 *
		 * @param {string|number} registerId Register id/slug.
		 * @spec exclude API passthrough to GET /api/registers/{id}/schemas (selector data source)
		 */
		async fetchSchemasForRegister(registerId) {
			if (!registerId) {
				this.schemas = []
				return this.schemas
			}
			return sendRequest(this, {
				failure: 'Failed to fetch schemas',
				tag: '[quality.fetchSchemasForRegister]',
				send: () =>
					axios.get(
						`${API_BASE}/registers/${refPath(registerId)}/schemas`,
					),
				keep: (data) => {
					this.schemas = selectorList(data)
					return this.schemas
				},
			})
		},

		/**
		 * Fetch quality statistics (average, buckets, histogram) for a
		 * register/schema.
		 *
		 * @param {string|number} register Register reference.
		 * @param {string|number} schema   Schema reference.
		 * @spec openspec/specs/mdm-frontend/spec.md#requirement-data-quality-dashboard
		 */
		async fetchQualityStats(register, schema) {
			if (!register || !schema) return null
			return sendRequest(this, {
				failure: 'Failed to fetch quality statistics',
				tag: '[quality.fetchQualityStats]',
				send: () =>
					axios.get(
						`${API_BASE}/objects/quality/${refPath(register, schema)}/stats`,
					),
				keep: (data) => {
					this.qualityStats = data ?? null
					return this.qualityStats
				},
			})
		},

		/**
		 * Fetch the lowest-quality object listing (paginated).
		 *
		 * @param {{register: string|number, schema: string|number}} scope Register and schema references.
		 * @param {object} params { limit, offset, qualityStatus, sort, order }
		 * @spec openspec/specs/mdm-frontend/spec.md#requirement-data-quality-dashboard
		 */
		async fetchLowQualityObjects({ register, schema }, params = {}) {
			if (!register || !schema) return { items: [], total: 0 }
			return readScopedPage(this, {
				...LOW_QUALITY_LISTING,
				register,
				schema,
				params,
			})
		},

		/**
		 * Fetch duplicate-candidate pairs (paginated, read-only).
		 *
		 * @param {{register: string|number, schema: string|number}} scope Register and schema references.
		 * @param {object} params { limit, offset, threshold }
		 * @spec openspec/specs/mdm-frontend/spec.md#requirement-duplicate-candidates-view-read-only
		 */
		async fetchDuplicates({ register, schema }, params = {}) {
			if (!register || !schema) return { items: [], total: 0 }
			return readScopedPage(this, {
				...DUPLICATES_LISTING,
				register,
				schema,
				params,
			})
		},

		/**
		 * Fetch master-entity objects (with qualityScore/qualityStatus) for a
		 * survivorship-enabled register/schema, via the existing object-read
		 * endpoint (ADR-022 — reuses the generic object list, does not
		 * re-implement object fetching).
		 *
		 * @param {{register: string|number, schema: string|number}} scope Register and schema references.
		 * @param {object} params { limit, offset, sort, order }
		 * @spec openspec/specs/mdm-frontend/spec.md#requirement-master-entity-list-with-golden-record-detail
		 */
		async fetchMasterEntities({ register, schema }, params = {}) {
			if (!register || !schema) return { results: [], total: 0 }
			return whileLoading(this, {
				failure: 'Failed to fetch master entities',
				log: (e) => console.error('[quality.fetchMasterEntities]', e),
				run: async () => {
					const response = await axios.get(
						`${API_BASE}/objects/${encodeURIComponent(register)}/${encodeURIComponent(schema)}`,
						{ params },
					)
					const data = response.data ?? {}
					this.masterEntities = answeredItems(data)
					this.masterEntitiesTotal =
						data.total ?? this.masterEntities.length
					return data
				},
			})
		},

		/**
		 * Fetch a single master entity's golden record (including its
		 * materialised `attributeProvenance` map) for the detail panel.
		 *
		 * @param {{register: string|number, schema: string|number, id: string|number}} object
		 *     Register and schema references and the object id/uuid.
		 * @spec openspec/specs/mdm-frontend/spec.md#requirement-master-entity-list-with-golden-record-detail
		 */
		async fetchGoldenRecord({ register, schema, id }) {
			if (!register || !schema || !id) return null
			return sendRequest(this, {
				failure: 'Failed to fetch golden record',
				tag: '[quality.fetchGoldenRecord]',
				send: () =>
					axios.get(
						`${API_BASE}/objects/${refPath(register, schema, id)}`,
					),
				keep: (data) => {
					this.goldenRecord = data ?? null
					return this.goldenRecord
				},
			})
		},

		/**
		 * Fetch a master's resolved competing source records (embedded or
		 * reverse-FK), for the conflict-resolution modal. A reverse-FK master
		 * carries no embedded source array, so the modal cannot compute
		 * per-attribute conflicts without this server-resolved list.
		 *
		 * @param {string|number} id Master object id.
		 * @return {Promise<Array<object>>} Resolved source records (empty on failure).
		 * @spec openspec/specs/mdm-reverse-fk-source-resolution/spec.md
		 */
		async fetchMasterSources(id) {
			if (!id) return []
			try {
				const response = await axios.get(
					`${API_BASE}/objects/survivorship/${encodeURIComponent(id)}/sources`,
				)
				return response.data?.sources ?? []
			} catch (e) {
				console.error('[quality.fetchMasterSources]', e)
				return []
			}
		},

		/**
		 * Side-effect-free preview of a merge: projected survivor golden
		 * record, per-attribute provenance and reversal deadline. Thin
		 * wrapper over the merge engine's preview endpoint — no
		 * survivorship/conflict-resolution logic lives here (design.md).
		 *
		 * @param {string|number} from Merged-away object id.
		 * @param {string|number} into Surviving object id.
		 * @spec openspec/specs/mdm-merge-ui/spec.md#requirement-merge-wizard-previews-the-post-merge-golden-record-before-executing
		 */
		async previewMerge(from, into) {
			return sendRequest(this, {
				failure: 'Failed to preview merge',
				tag: '[quality.previewMerge]',
				send: () =>
					axios.post(`${API_BASE}/objects/merge/preview`, { from, into }),
			})
		},

		/**
		 * Execute an auditable merge: relink source records, recompute the
		 * survivor, and persist a `mergeOperation` row. Thin wrapper over the
		 * merge engine's execute endpoint.
		 *
		 * @param {{from: string|number, into: string|number, reason: string}} merge
		 *     The merged-away object id, the surviving object id and the
		 *     steward-supplied merge reason.
		 * @spec openspec/specs/mdm-merge-ui/spec.md#requirement-merge-wizard-captures-a-reason-and-executes-an-auditable-merge
		 */
		async executeMerge({ from, into, reason }) {
			return sendRequest(this, {
				failure: 'Failed to execute merge',
				tag: '[quality.executeMerge]',
				send: () =>
					axios.post(`${API_BASE}/objects/merge/execute`, {
						from,
						into,
						reason,
					}),
			})
		},

		/**
		 * List recent `mergeOperation` audit rows, read through the generic
		 * object-read surface (no dedicated merge-operations endpoint).
		 *
		 * @param {object} params { register, schema, limit, offset } — register/schema
		 *                        default to the mergeOperation register/schema (#B).
		 * @spec openspec/specs/mdm-merge-ui/spec.md#requirement-steward-reviews-recent-merge-operations-in-a-dedicated-view
		 */
		async fetchMergeOperations(params = {}) {
			const asked = {
				limit: params.limit ?? this.mergeOperationsLimit,
				offset: params.offset ?? this.mergeOperationsOffset,
			}
			return whileLoading(this, {
				failure: 'Failed to fetch merge operations',
				log: (e) => console.error('[quality.fetchMergeOperations]', e),
				run: async () => {
					// The generic objects endpoint treats `limit`/`offset` as data
					// FILTERS; pagination uses the underscored `_limit`/`_offset`.
					// Passing `limit` here filtered the list down to nothing.
					const response = await axios.get(
						`${API_BASE}/objects/merge-operation/mergeOperation`,
						{ params: { _limit: asked.limit, _offset: asked.offset } },
					)
					const data = response.data ?? {}
					keepMergeOperations(this, { data, asked })
					return data
				},
			})
		},

		/**
		 * Reverse a merge within its reversal window, restoring both objects
		 * and flipping the operation to non-reversible. Thin wrapper over
		 * the merge engine's reverse endpoint.
		 *
		 * @param {string|number} id `mergeOperation` uuid.
		 * @spec openspec/specs/mdm-merge-ui/spec.md#requirement-steward-reverses-a-merge-within-its-reversal-window
		 */
		async reverseMerge(id) {
			return sendRequest(this, {
				failure: 'Failed to reverse merge',
				tag: '[quality.reverseMerge]',
				send: () =>
					axios.post(`${API_BASE}/objects/merge/${refPath(id)}/reverse`),
			})
		},

		/**
		 * Set (with a value) or clear (with `clear: true`) one attribute
		 * override on a master object via the survivorship override endpoint
		 * (#E). The endpoint triggers a recompute server-side; the caller is
		 * responsible for refreshing the golden record afterwards.
		 *
		 * @param {string|number} id Master object id/uuid.
		 * @param {{attribute: string, value: unknown, rationale?: string}} override
		 *     The attribute name to override, the winning value to pin and an
		 *     optional steward rationale.
		 * @spec openspec/specs/mdm-conflict-resolution-ui/spec.md#scenario-setattributeoverride-posts-to-the-override-endpoint
		 */
		async setAttributeOverride(id, { attribute, value, rationale }) {
			return sendRequest(this, {
				failure: 'Failed to set the attribute override',
				tag: '[quality.setAttributeOverride]',
				send: () =>
					axios.post(
						`${API_BASE}/objects/survivorship/${refPath(id)}/override`,
						{ attribute, value, rationale },
					),
			})
		},

		/**
		 * Clear a previously-set attribute override, falling back to
		 * tier-based resolution for that attribute on recompute.
		 *
		 * @param {string|number} id   Master object id/uuid.
		 * @param {string} attribute   Attribute name whose override to clear.
		 * @spec openspec/specs/mdm-survivorship/spec.md#scenario-clearing-an-override-falls-back-to-trust-resolution
		 */
		async clearAttributeOverride(id, attribute) {
			return sendRequest(this, {
				failure: 'Failed to clear the attribute override',
				tag: '[quality.clearAttributeOverride]',
				send: () =>
					axios.post(
						`${API_BASE}/objects/survivorship/${refPath(id)}/override`,
						{ attribute, clear: true },
					),
			})
		},

		/**
		 * Persist a `trustConfiguration` row for an (entityType, attribute,
		 * sourceSystem) tuple via the generic `/api/objects` CRUD surface
		 * (ADR-022) — no bespoke trust-rule endpoint.
		 *
		 * @param {object} params              Trust-rule fields.
		 * @param {string} params.entityType   Entity type the rule applies to.
		 * @param {string} params.attribute    Attribute the rule applies to.
		 * @param {string} params.sourceSystem Source system the rule applies to.
		 * @param {string} params.trustTier    Winning trust tier for this tuple.
		 * @param {string} [params.rationale]  Optional steward rationale.
		 * @spec openspec/specs/mdm-conflict-resolution-ui/spec.md#scenario-persisttrustrule-creates-a-trust-configuration-object
		 */
		async persistTrustRule(rule) {
			const keys = TRUST_RULE_FIELDS
			const body = Object.fromEntries(keys.map((key) => [key, rule[key]]))
			const url = `${API_BASE}/objects/trust-configuration/trustConfiguration`
			return sendRequest(this, {
				failure: 'Failed to persist the trust rule',
				tag: '[quality.persistTrustRule]',
				send: () => axios.post(url, body),
			})
		},

		/**
		 * Touch-save a master object (empty PATCH) via the generic object
		 * CRUD surface (ADR-022) so its `SurvivorshipRecomputeListener`
		 * recompute runs against freshly-persisted trust rows. Used after a
		 * persistent trust-rule write, which does not itself touch the
		 * master object and therefore would not otherwise trigger a
		 * recompute of this object's golden record (design.md).
		 *
		 * @param {{register: string|number, schema: string|number, id: string|number}} object
		 *     Register and schema references and the object id/uuid.
		 * @spec openspec/specs/mdm-conflict-resolution-ui/spec.md#scenario-persistent-choice-writes-a-trust-configuration-row
		 */
		async touchObject({ register, schema, id }) {
			return sendRequest(this, {
				failure: 'Failed to recompute the master object',
				tag: '[quality.touchObject]',
				send: () =>
					axios.patch(
						`${API_BASE}/objects/${refPath(register, schema, id)}`,
						{},
					),
			})
		},

		/**
		 * Fetch webhook queue-health: the webhook list, per-webhook
		 * delivered/failed/pendingRetries stats, and recent failed
		 * deliveries. Consumes OR's EXISTING webhook read APIs
		 * (webhooks#index, webhooks#logStats, webhooks#allLogs) — no new
		 * backend endpoint (design.md D1).
		 *
		 * @spec openspec/specs/mdm-frontend/spec.md#requirement-queue-sync-health-view
		 */
		async fetchWebhookHealth() {
			return whileLoading(this, {
				failure: 'Failed to fetch webhook health',
				log: (e) => console.error('[quality.fetchWebhookHealth]', e),
				run: () => loadWebhookHealth(this),
			})
		},
	},
})

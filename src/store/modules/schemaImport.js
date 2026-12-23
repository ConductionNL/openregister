import { translate as t } from '@nextcloud/l10n'
/**
 * Schema import from providers: the list of providers, browsing one, the
 * preview of a mapped schema and the import itself. The upload path (pasted
 * or uploaded Turtle, JSON-LD or JSON) uses the same preview and import shape
 * on its own routes.
 *
 * Every failure keeps the server's error model `{ error, message, detail }`
 * on the thrown error, so the wizard can show "Line 42: ..." for a parse
 * error and the reference list for `reference_plan_required`.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
 */
import { defineStore } from 'pinia'

const API_URL = '/index.php/apps/openregister/api'

/** The three ways the wizard can handle a reference. */
export const PLAN_MODES = ['imported', 'bound', 'inline']

/**
 * An error that carries the server's error model.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
 */
export class SchemaImportError extends Error {
	/**
	 * @param {object} body The answer body `{ error, message, detail }`.
	 * @param {number} status The HTTP status.
	 * @param {string} failure The message when the body names none.
	 */
	constructor(body, status, failure) {
		super(body?.message || failure)
		this.name = 'SchemaImportError'
		this.code = body?.error || 'unknown'
		this.detail = body?.detail || {}
		this.status = status
	}
}

/**
 * Send a request and read the JSON answer; a 207 counts as an answer.
 *
 * @param {string} url The request URL.
 * @param {{method?: string, body?: object, failure: string}} request The method, body and fallback message.
 * @return {Promise<object>} The answer body.
 * @throws {SchemaImportError} When the answer is not ok.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
 */
export async function importRequest(url, request) {
	const response = await fetch(url, {
		method: request.method || 'GET',
		headers: {
			'Content-Type': 'application/json',
			requesttoken: OC.requestToken,
		},
		...(request.body === undefined
			? {}
			: { body: JSON.stringify(request.body) }),
	})
	const body = await response.json().catch(() => ({}))
	if (!response.ok) {
		throw new SchemaImportError(body, response.status, request.failure)
	}
	return body
}

/**
 * The plan a reference starts with: its suggestion, bound to the suggested schema.
 *
 * @param {object} reference A reference-list entry of the preview.
 * @return {{mode: string, schema?: string}} The starting decision.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
 */
export function suggestedDecision(reference) {
	const mode = PLAN_MODES.includes(reference?.suggested)
		? reference.suggested
		: 'imported'
	if (mode === 'bound') {
		return reference.boundTo
			? { mode, schema: String(reference.boundTo) }
			: { mode: null }
	}
	return { mode }
}

/**
 * Whether a decision is complete: a known mode, and a schema when bound.
 *
 * @param {object|undefined} decision The decision.
 * @return {boolean} True when the import may use it.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
 */
export function decisionComplete(decision) {
	if (!decision || !PLAN_MODES.includes(decision.mode)) {
		return false
	}
	return (
		decision.mode !== 'bound'
		|| (typeof decision.schema === 'string' && decision.schema !== '')
	)
}

/**
 * The key a reference is planned under: its property name, else its URL.
 *
 * @param {object} reference A reference-list entry.
 * @return {string} The plan key.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
 */
export function planKey(reference) {
	return String(
		reference?.property || reference?.resolvedUrl || reference?.ref || '',
	)
}

/**
 * The text of a parse error the way the wizard shows it under the field.
 *
 * @param {SchemaImportError|Error} error The error.
 * @return {string} "Line 42: ..." for a parse error with a line, else the message.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
 */
export function parseErrorText(error) {
	const line = error?.detail?.line
	const message = error?.detail?.message || error?.message || ''
	if (error?.code === 'rdf_parse_failed' && line) {
		// Rendered as text by Vue, so the parser's quotes must not be HTML-escaped here.
		return t(
			'openregister',
			'Line {line}: {message}',
			{ line, message },
			undefined,
			{ escape: false },
		)
	}
	return message
}

export const useSchemaImportStore = defineStore('schemaImport', {
	state: () => ({
		providers: [],
		providersLoading: false,
		browseResult: { items: [], hasMore: false, page: 1, q: '', path: '' },
		browseLoading: false,
		preview: null,
		previewLoading: false,
		result: null,
		importing: false,
		updateCheck: null,
	}),

	actions: {
		/**
		 * Load the providers the current user may import from.
		 *
		 * @return {Promise<Array>} The providers.
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
		 */
		async loadProviders() {
			this.providersLoading = true
			try {
				const body = await importRequest(`${API_URL}/schema-providers`, {
					failure: t('openregister', 'The providers could not be loaded.'),
				})
				this.providers = Array.isArray(body.results) ? body.results : []
				return this.providers
			} finally {
				this.providersLoading = false
			}
		},

		/**
		 * Browse or search one provider.
		 *
		 * @param {string} providerId The provider id.
		 * @param {{q?: string, path?: string, page?: number}} query The search, folder and page.
		 * @return {Promise<object>} The browse result.
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
		 */
		async browse(providerId, query = {}) {
			const params = new URLSearchParams()
			if (query.q) params.set('q', query.q)
			if (query.path) params.set('path', query.path)
			if (query.page && query.page > 1) params.set('page', String(query.page))
			const suffix = params.toString() ? `?${params.toString()}` : ''
			this.browseLoading = true
			try {
				const body = await importRequest(
					`${API_URL}/schema-providers/${encodeURIComponent(providerId)}/browse${suffix}`,
					{
						failure: t(
							'openregister',
							'This provider could not be searched.',
						),
					},
				)
				this.browseResult = {
					items: Array.isArray(body.items) ? body.items : [],
					hasMore: body.hasMore === true,
					page: body.page || 1,
					q: body.q || '',
					path: body.path || '',
					upstreamVersion: body.upstreamVersion || null,
				}
				return this.browseResult
			} finally {
				this.browseLoading = false
			}
		},

		/**
		 * Preview the mapping of one reference. Writes nothing.
		 *
		 * @param {string} providerId The provider id.
		 * @param {object} payload `{ reference, include?, slug?, title?, targetRegister? }`.
		 * @return {Promise<object>} The draft schema with warnings, references and counts.
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-004
		 */
		async loadPreview(providerId, payload) {
			this.previewLoading = true
			try {
				this.preview = await importRequest(
					`${API_URL}/schema-providers/${encodeURIComponent(providerId)}/preview`,
					{
						method: 'POST',
						body: payload,
						failure: t('openregister', 'The preview could not be made.'),
					},
				)
				return this.preview
			} finally {
				this.previewLoading = false
			}
		},

		/**
		 * Import one reference with its plan.
		 *
		 * @param {string} providerId The provider id.
		 * @param {object} payload `{ reference, include, referencePlan, slug, title, targetRegister }`.
		 * @return {Promise<object>} The count-in, count-out result.
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-004
		 */
		async importSchema(providerId, payload) {
			this.importing = true
			try {
				this.result = await importRequest(
					`${API_URL}/schema-providers/${encodeURIComponent(providerId)}/import`,
					{
						method: 'POST',
						body: payload,
						failure: t(
							'openregister',
							'The schema could not be imported.',
						),
					},
				)
				return this.result
			} finally {
				this.importing = false
			}
		},

		/**
		 * Preview a pasted or uploaded document. Writes nothing.
		 *
		 * @param {object} payload `{ content, fileName?, format?, reference?, targetRegister? }`.
		 * @return {Promise<object>} The draft, as for a provider.
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
		 */
		async loadUploadPreview(payload) {
			this.previewLoading = true
			try {
				this.preview = await importRequest(
					`${API_URL}/schema-import/upload/preview`,
					{
						method: 'POST',
						body: payload,
						failure: t('openregister', 'The file could not be read.'),
					},
				)
				return this.preview
			} finally {
				this.previewLoading = false
			}
		},

		/**
		 * Import a pasted or uploaded document.
		 *
		 * @param {object} payload The upload preview payload plus `include`, `referencePlan`, `slug`, `title`.
		 * @return {Promise<object>} The count-in, count-out result.
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
		 */
		async importUpload(payload) {
			this.importing = true
			try {
				this.result = await importRequest(
					`${API_URL}/schema-import/upload/import`,
					{
						method: 'POST',
						body: payload,
						failure: t(
							'openregister',
							'The schema could not be imported.',
						),
					},
				)
				return this.result
			} finally {
				this.importing = false
			}
		},

		/**
		 * Check one imported schema against its source. Writes only `lastCheck`.
		 *
		 * @param {number|string} schemaId The schema id.
		 * @return {Promise<object>} `{ upstream, diff, classification, breaking }`.
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
		 */
		async checkSourceUpdate(schemaId) {
			this.updateCheck = await importRequest(
				`${API_URL}/schemas/${encodeURIComponent(schemaId)}/source-update`,
				{ failure: t('openregister', 'The source could not be checked.') },
			)
			return this.updateCheck
		},

		/**
		 * Merge the source into a schema. Without `apply` it answers the
		 * classified diff and writes nothing.
		 *
		 * @param {number|string} schemaId The schema id.
		 * @param {object} body `{ apply?, acknowledgeBreaking?, changeNotice?, resolvedConflicts?, addProperties?, relink? }`.
		 * @return {Promise<object>} The diff, or `{ schema }` once applied.
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		async reimport(schemaId, body = {}) {
			return importRequest(
				`${API_URL}/schemas/${encodeURIComponent(schemaId)}/reimport`,
				{
					method: 'POST',
					body,
					failure: t(
						'openregister',
						'The schema could not be updated from its source.',
					),
				},
			)
		},

		/**
		 * Forget the preview and the result, for "Import another".
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		reset() {
			this.browseResult = {
				items: [],
				hasMore: false,
				page: 1,
				q: '',
				path: '',
			}
			this.preview = null
			this.result = null
		},
	},
})

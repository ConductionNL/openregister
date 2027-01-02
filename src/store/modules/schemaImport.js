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
	 * @param {object} body The answer body `{ error, message, detail }`; `message` already holds the fallback.
	 * @param {number} status The HTTP status.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
	 */
	constructor(body, status) {
		const { message = '', error = 'unknown', detail = {} } = body || {}
		super(message)
		this.name = 'SchemaImportError'
		this.code = error
		this.detail = detail
		this.status = status
	}
}

/**
 * The fetch options of a request: method, JSON headers with the request token, and the body when there is one.
 *
 * @param {{method?: string, body?: object}} request The method and body.
 * @return {object} The fetch options.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
 */
function requestInit(request) {
	const init = {
		method: request.method || 'GET',
		headers: {
			'Content-Type': 'application/json',
			requesttoken: OC.requestToken,
		},
	}
	if (request.body !== undefined) {
		init.body = JSON.stringify(request.body)
	}
	return init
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
	const response = await fetch(url, requestInit(request))
	const body = await response.json().catch(() => ({}))
	if (!response.ok) {
		throw new SchemaImportError(
			{ ...body, message: body.message || request.failure },
			response.status,
		)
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
 * A parse error's message with its line in front, when the parser gave one.
 *
 * @param {number|undefined} line The line, if any.
 * @param {string} message The parser's message.
 * @return {string} "Line 42: ..." with a line, else the message.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
 */
function lineMessage(line, message) {
	if (!line) {
		return message
	}
	// Rendered as text by Vue, so the parser's quotes must not be HTML-escaped here.
	return t(
		'openregister',
		'Line {line}: {message}',
		{ line, message },
		undefined,
		{ escape: false },
	)
}

/**
 * The text of an error, per error code that has its own text.
 * A lookup that failed is not a refusal of the address: it says so in the reader's language.
 */
const ERROR_TEXT = new Map([
	[
		'host_unresolved',
		() => t(
			'openregister',
			'This address could not be looked up. Try again in a moment.',
		),
	],
	['rdf_parse_failed', lineMessage],
])

/**
 * The text of a parse error the way the wizard shows it under the field.
 *
 * @param {SchemaImportError|Error} error The error.
 * @return {string} "Line 42: ..." for a parse error with a line, the lookup message for an unresolved host, else the message.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
 */
export function parseErrorText(error) {
	const message = error?.detail?.message || error?.message || ''
	const text = ERROR_TEXT.get(error?.code)
	if (text) {
		return text(error?.detail?.line, message)
	}
	// A route that does not exist is a missing function, not a file the reader got wrong.
	if (error?.status === 404) {
		return t('openregister', 'Not available')
	}
	return message
}

/** The browse result before any browse. */
const EMPTY_BROWSE = { items: [], hasMore: false, page: 1, q: '', path: '' }

/**
 * The URL of one provider's action.
 *
 * @param {string} providerId The provider id.
 * @param {string} action `browse`, `preview` or `import`.
 * @return {string} The URL.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
 */
function providerUrl(providerId, action) {
	return `${API_URL}/schema-providers/${encodeURIComponent(providerId)}/${action}`
}

/**
 * The query string of a browse: search, folder and page past the first, without empty parts.
 *
 * @param {{q?: string, path?: string, page?: number}} query The search, folder and page.
 * @return {string} The query string with its `?`, or an empty string.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
 */
export function browseSuffix(query = {}) {
	const page = query.page > 1 ? String(query.page) : ''
	const parts = Object.entries({ q: query.q, path: query.path, page }).filter(
		([, value]) => value,
	)
	const text = new URLSearchParams(parts).toString()
	return text ? `?${text}` : ''
}

/**
 * A browse answer as store state: the known fields, with their defaults where the answer has none.
 *
 * @param {object} body The browse answer.
 * @return {object} `{ items, hasMore, page, q, path, upstreamVersion }`.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
 */
export function browseState(body) {
	const known = Object.entries(body).filter(
		([key, value]) => key in EMPTY_BROWSE && value,
	)
	return {
		...EMPTY_BROWSE,
		upstreamVersion: body.upstreamVersion || null,
		...Object.fromEntries(known),
		items: Array.isArray(body.items) ? body.items : [],
		hasMore: body.hasMore === true,
	}
}

/**
 * A JSON POST request with its fallback message.
 *
 * @param {object} body The request body.
 * @param {string} failure The message when the answer names none.
 * @return {object} The request for `importRequest`.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
 */
function post(body, failure) {
	return { method: 'POST', body, failure }
}

export const useSchemaImportStore = defineStore('schemaImport', {
	state: () => ({
		providers: [],
		providersLoading: false,
		browseResult: { ...EMPTY_BROWSE },
		browseLoading: false,
		preview: null,
		previewLoading: false,
		result: null,
		importing: false,
		updateCheck: null,
	}),

	actions: {
		/**
		 * Run a request with one loading flag set, and clear it afterwards whatever happens.
		 *
		 * @param {string} flag The state key of the loading flag.
		 * @param {() => Promise<*>} run The request.
		 * @return {Promise<*>} What the request returned.
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		async whileFlag(flag, run) {
			this[flag] = true
			try {
				return await run()
			} finally {
				this[flag] = false
			}
		},

		/**
		 * Load the providers the current user may import from.
		 *
		 * @return {Promise<Array>} The providers.
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
		 */
		loadProviders() {
			return this.whileFlag('providersLoading', async () => {
				const failure = t(
					'openregister',
					'The providers could not be loaded.',
				)
				const body = await importRequest(`${API_URL}/schema-providers`, {
					failure,
				})
				this.providers = Array.isArray(body.results) ? body.results : []
				return this.providers
			})
		},

		/**
		 * Browse or search one provider.
		 *
		 * @param {string} providerId The provider id.
		 * @param {{q?: string, path?: string, page?: number}} query The search, folder and page.
		 * @return {Promise<object>} The browse result.
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
		 */
		browse(providerId, query = {}) {
			return this.whileFlag('browseLoading', async () => {
				const failure = t(
					'openregister',
					'This provider could not be searched.',
				)
				const body = await importRequest(
					providerUrl(providerId, 'browse') + browseSuffix(query),
					{ failure },
				)
				this.browseResult = browseState(body)
				return this.browseResult
			})
		},

		/**
		 * Preview the mapping of one reference. Writes nothing.
		 *
		 * @param {string} providerId The provider id.
		 * @param {object} payload `{ reference, include?, slug?, title?, targetRegister? }`.
		 * @return {Promise<object>} The draft schema with warnings, references and counts.
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-004
		 */
		loadPreview(providerId, payload) {
			return this.whileFlag('previewLoading', async () => {
				const failure = t('openregister', 'The preview could not be made.')
				this.preview = await importRequest(
					providerUrl(providerId, 'preview'),
					post(payload, failure),
				)
				return this.preview
			})
		},

		/**
		 * Import one reference with its plan.
		 *
		 * @param {string} providerId The provider id.
		 * @param {object} payload `{ reference, include, referencePlan, slug, title, targetRegister }`.
		 * @return {Promise<object>} The count-in, count-out result.
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-004
		 */
		importSchema(providerId, payload) {
			return this.importAt(providerUrl(providerId, 'import'), payload)
		},

		/**
		 * Preview a pasted or uploaded document. Writes nothing.
		 *
		 * @param {object} payload `{ content, fileName?, format?, reference?, targetRegister? }`.
		 * @return {Promise<object>} The draft, as for a provider.
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
		 */
		loadUploadPreview(payload) {
			return this.whileFlag('previewLoading', async () => {
				const failure = t('openregister', 'The file could not be read.')
				this.preview = await importRequest(
					`${API_URL}/schema-import/upload/preview`,
					post(payload, failure),
				)
				return this.preview
			})
		},

		/**
		 * Import a pasted or uploaded document.
		 *
		 * @param {object} payload The upload preview payload plus `include`, `referencePlan`, `slug`, `title`.
		 * @return {Promise<object>} The count-in, count-out result.
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
		 */
		importUpload(payload) {
			return this.importAt(`${API_URL}/schema-import/upload/import`, payload)
		},

		/**
		 * Send an import to its route and keep the count-in, count-out result.
		 *
		 * @param {string} url The import route.
		 * @param {object} payload The import body.
		 * @return {Promise<object>} The count-in, count-out result.
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-004
		 */
		importAt(url, payload) {
			return this.whileFlag('importing', async () => {
				const failure = t(
					'openregister',
					'The schema could not be imported.',
				)
				this.result = await importRequest(url, post(payload, failure))
				return this.result
			})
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
			this.browseResult = { ...EMPTY_BROWSE }
			this.preview = null
			this.result = null
		},
	},
})

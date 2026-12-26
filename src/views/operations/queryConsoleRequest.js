/**
 * The plain parts of a query console request: reading the variables, naming a
 * downloaded file and reading the message out of a failed request.
 *
 * @spec openspec/specs/admin-query-console/spec.md
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

/** The `filename` a Content-Disposition header names. */
const FILENAME = /filename="?([^";]+)"?/

/**
 * The variables a request carries: the parsed JSON object, an empty object for
 * empty text, or null when the text is not a JSON object.
 *
 * @param {string} text The variables as typed
 * @return {object|null} The variables
 */
export function parseVariables(text) {
	const trimmed = text.trim()
	if (trimmed === '') {
		return {}
	}
	let variables
	try {
		variables = JSON.parse(trimmed)
	} catch {
		return null
	}
	return isPlainObject(variables) ? variables : null
}

/**
 * Whether a parsed JSON value is an object, not null or a list.
 *
 * @param {unknown} value The value
 * @return {boolean} True for an object
 */
function isPlainObject(value) {
	return value !== null && typeof value === 'object' && !Array.isArray(value)
}

/**
 * The message a failed request or a result carries.
 *
 * @param {object|null} payload The response body or GraphQL result
 * @return {string} The message, empty when there is none
 */
export function messageOf(payload) {
	const first = firstError(payload)
	if (first !== null) {
		return String(first?.message ?? '')
	}

	return String(payload?.message ?? payload?.error ?? '')
}

/**
 * The first GraphQL error of a result, or null when it carries none.
 *
 * @param {object|null} payload The response body or GraphQL result
 * @return {object|null|undefined} The first error, null when there is none
 */
function firstError(payload) {
	const errors = payload?.errors
	return Array.isArray(errors) && errors.length > 0 ? errors[0] : null
}

/**
 * The name to save a download under: the one the server named, else `query.<format>`.
 *
 * @param {object} response The axios response
 * @param {string} format `csv` or `json`
 * @return {string} The file name
 */
export function downloadName(response, format) {
	const disposition = String(response?.headers?.['content-disposition'] ?? '')
	const named = disposition.match(FILENAME)
	return named !== null ? named[1] : `query.${format}`
}

/**
 * The body of a failed request; a blob body (a download) is read as JSON, and
 * one that is not JSON counts as no body.
 *
 * @param {object} failure The axios failure
 * @return {Promise<object|null>} The body
 */
async function failureBody(failure) {
	const payload = failure?.response?.data
	if (typeof payload?.text !== 'function') {
		return payload
	}
	try {
		return JSON.parse(await payload.text())
	} catch {
		return null
	}
}

/**
 * What went wrong with a failed request: the server's message, else the failure's own.
 *
 * @param {object} failure The axios failure
 * @return {Promise<string>} The message
 */
export async function failureMessage(failure) {
	return messageOf(await failureBody(failure)) || String(failure?.message ?? '')
}

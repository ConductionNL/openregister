/**
 * The token grant as the grant editor edits it: a form of strings and
 * booleans, and the grant object the API stores (scoped-api-tokens 3.1).
 *
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

/**
 * The verbs a token may be granted. `manage` is never grantable (design D-3).
 *
 * @type {string[]}
 */
export const GRANTABLE_VERBS = ['read', 'create', 'update', 'delete', 'share']

/**
 * A comma-separated list of slugs, or null when empty (empty means "all").
 *
 * @param {string} text - the field value
 * @return {string[]|null} the slugs
 */
function slugs(text) {
	const list = String(text || '')
		.split(',')
		.map((slug) => slug.trim())
		.filter((slug) => slug !== '')
	return list.length === 0 ? null : [...new Set(list)]
}

/**
 * The editor form for a stored grant, or an empty form when there is none.
 *
 * @spec openspec/specs/auth-system/spec.md#requirement-a-token-or-consumer-may-carry-a-grant-narrower-than-its-user
 * @param {object|null} grant - the stored grant
 * @return {{verbs: string[], registers: string, schemas: string, match: string, expiresAt: string, rateLimit: string}} the form
 */
export function formFromGrant(grant) {
	const g = isObject(grant) ? grant : {}
	return {
		verbs: Array.isArray(g.verbs)
			? g.verbs.filter((verb) => GRANTABLE_VERBS.includes(verb))
			: ['read'],
		registers: listText(g.registers),
		schemas: listText(g.schemas),
		match: isObject(g.match) ? JSON.stringify(g.match, null, 2) : '',
		expiresAt: dateText(g.expiresAt),
		rateLimit: Number.isInteger(g.rateLimit) ? String(g.rateLimit) : '',
	}
}

/**
 * Whether a value is a non-null object (arrays included).
 *
 * @param {unknown} value - the value
 * @return {boolean} true for an object
 */
function isObject(value) {
	return Boolean(value) && typeof value === 'object'
}

/**
 * A stored slug list as the comma-separated field text, empty when there is none.
 *
 * @param {unknown} list - the stored list
 * @return {string} the field text
 */
function listText(list) {
	return Array.isArray(list) ? list.join(', ') : ''
}

/**
 * A stored end date as the date field text (YYYY-MM-DD), empty when there is none.
 *
 * @param {unknown} expiresAt - the stored end date
 * @return {string} the field text
 */
function dateText(expiresAt) {
	return typeof expiresAt === 'string' ? expiresAt.slice(0, 10) : ''
}

/**
 * Whether a field holds nothing but whitespace.
 *
 * @param {string} text - the field value
 * @return {boolean} true when blank
 */
function isBlank(text) {
	return String(text || '').trim() === ''
}

/**
 * A parsed JSON value when it is an object and not an array, else undefined.
 *
 * @param {string} text - the JSON text
 * @return {object|undefined} the object
 */
function parseJsonObject(text) {
	try {
		const value = JSON.parse(text)
		return isObject(value) && !Array.isArray(value) ? value : undefined
	} catch {
		return undefined
	}
}

/**
 * The row condition a form holds: null when empty, undefined when it is not a JSON object.
 *
 * @param {string} text - the field value
 * @return {object|null|undefined} the condition
 */
function matchOf(text) {
	return isBlank(text) ? null : parseJsonObject(text)
}

/**
 * The rate limit a form holds: null when empty, undefined when it is not a positive whole number.
 *
 * @param {string} text - the field value
 * @return {number|null|undefined} the limit
 */
function rateLimitOf(text) {
	if (isBlank(text)) return null
	const limit = Number(text)
	return Number.isInteger(limit) && limit >= 1 ? limit : undefined
}

/**
 * The grant a form describes, or the reasons it cannot be saved.
 *
 * The end date is required (REQ-SAT-003) and is taken as the end of that day
 * in UTC. The server validates again; these checks only spare a round trip.
 *
 * @spec openspec/specs/auth-system/spec.md#requirement-a-token-carries-a-required-end-date-and-is-warned-before-it-lapses-req-sat-003
 * @param {object} form - the editor form
 * @return {{grant: object|null, errors: string[]}} the grant, or null with error codes (`verbs`, `expiresAt`, `match`, `rateLimit`)
 */
export function grantFromForm(form) {
	const verbs = GRANTABLE_VERBS.filter((verb) => (form.verbs || []).includes(verb))
	const date = String(form.expiresAt || '').trim()
	const match = matchOf(form.match)
	const rateLimit = rateLimitOf(form.rateLimit)

	const errors = formErrors({ verbs, date, match, rateLimit })
	if (errors.length > 0) return { grant: null, errors }

	const base = { verbs, expiresAt: `${date}T23:59:59+00:00` }
	return {
		grant: { ...base, ...optionalScope(form, { match, rateLimit }) },
		errors: [],
	}
}

/**
 * The error codes of a form's checked values, in the order the form shows them.
 *
 * @param {{verbs: string[], date: string, match: object|null|undefined, rateLimit: number|null|undefined}} values - the checked values
 * @return {string[]} the error codes; empty when the form is valid
 */
function formErrors(values) {
	return [
		values.verbs.length === 0 ? 'verbs' : null,
		/^\d{4}-\d{2}-\d{2}$/.test(values.date) ? null : 'expiresAt',
		values.match === undefined ? 'match' : null,
		values.rateLimit === undefined ? 'rateLimit' : null,
	].filter((error) => error !== null)
}

/**
 * The scope, row condition and rate limit a grant carries when the form set them.
 *
 * @param {object} form - the editor form
 * @param {{match: object|null, rateLimit: number|null}} parsed - the parsed condition and limit
 * @return {object} the optional grant fields that are set
 */
function optionalScope(form, parsed) {
	const optional = {
		registers: slugs(form.registers),
		schemas: slugs(form.schemas),
		match: parsed.match,
		rateLimit: parsed.rateLimit,
	}
	return Object.fromEntries(
		Object.entries(optional).filter(([, value]) => value !== null),
	)
}

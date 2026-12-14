// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2
/**
 * What the external-register card shows for an answer of the leaf endpoint
 * (external-register-view-leaf, task 2.2): the URL it reads, the sentence for
 * each state (ExternalRegisterDegrade) and the record's fields.
 *
 * Only `not-found` says the register holds nothing. `source-absent` and
 * `not-configured` are for an administrator; `unreachable` and `refused` say
 * why we could not look; `no-key` says there is nothing to look up.
 *
 * @spec openspec/changes/external-register-view-leaf/tasks.md#2-leaf
 */

/**
 * The leaf endpoint path for a key, or null when there is no key to look up.
 *
 * @param {{register: string, schema: string, key: (string|number|null|undefined)}} lookup
 *   The register and sourced schema, and the host's key value.
 * @param {boolean} refresh Whether to bypass the cache.
 * @return {string|null} The path under the app, or null.
 */
export function externalRegisterUrl({ register, schema, key }, refresh) {
	const value = keyText(key)
	if (value === '' || !register || !schema) {
		return null
	}
	const path =
		'/apps/openregister/api/v1/external-register/'
		+ [register, schema, value].map(encodeURIComponent).join('/')
	return refresh ? path + '?refresh=1' : path
}

/**
 * A key value as trimmed text; '' for null or undefined.
 *
 * @param {string|number|null|undefined} key The key value.
 * @return {string} The text.
 */
function keyText(key) {
	return key === null || key === undefined ? '' : String(key).trim()
}

/**
 * The sentence per state that has one; any other state but `ok` and ''
 * did not get an answer.
 *
 * @param {(app: string, text: string) => string} t The translate function.
 * @return {object} The sentence per state.
 */
function stateSentences(t) {
	const unavailable = t(
		'openregister',
		'This register is not available here yet. An administrator can set it up.',
	)
	return {
		ok: '',
		'': '',
		'no-key': t('openregister', 'There is nothing to look up yet.'),
		'not-found': t('openregister', 'The register holds no record for this key.'),
		'source-absent': unavailable,
		'not-configured': unavailable,
		refused: t('openregister', 'The register refused this request.'),
	}
}

/**
 * The sentence for a state, or '' when the record shows.
 *
 * @param {string} state The state the endpoint answered.
 * @param {(app: string, text: string) => string} t The translate function.
 * @return {string} The sentence.
 */
export function externalRegisterMessage(state, t) {
	const sentences = stateSentences(t)
	return Object.hasOwn(sentences, state)
		? sentences[state]
		: t('openregister', 'The register did not answer. Try again later.')
}

/**
 * The record's fields to show: the named ones in their order, else every
 * scalar field. A value that is not text is shown as JSON.
 *
 * @param {object|null} record The record.
 * @param {Array<string>} display The fields to show; all when empty.
 * @return {Array<{name: string, value: string}>} The fields.
 */
export function externalRegisterFields(record, display) {
	if (!record || typeof record !== 'object' || Array.isArray(record)) {
		return []
	}
	return fieldNames(record, display)
		.map((name) => ({ name, value: valueAt(record, name) }))
		.filter((field) => field.value !== undefined)
		.map(({ name, value }) => ({ name, value: textOf(value) }))
}

/**
 * The names of the fields to show: the named ones, else every own scalar
 * field that is not metadata (`@` or `_`).
 *
 * @param {object} record The record.
 * @param {Array<string>} display The fields to show; all when empty.
 * @return {Array<string>} The names.
 */
function fieldNames(record, display) {
	if (Array.isArray(display) && display.length) {
		return display.filter((name) => typeof name === 'string' && name !== '')
	}
	return Object.keys(record).filter(
		(name) => !isMetadata(name) && isShown(record[name]),
	)
}

/**
 * Whether a field name is metadata, not data.
 *
 * @param {string} name The field name.
 * @return {boolean}
 */
function isMetadata(name) {
	return name.startsWith('@') || name.startsWith('_')
}

/**
 * Whether a value is shown when no fields are named: scalars only.
 *
 * @param {unknown} value The value.
 * @return {boolean}
 */
function isShown(value) {
	return ['string', 'number', 'boolean'].includes(typeof value)
}

/**
 * The value at a dot path, or undefined.
 *
 * @param {object} record The record.
 * @param {string} path The dot path.
 * @return {unknown}
 */
function valueAt(record, path) {
	return path
		.split('.')
		.reduce(
			(at, part) => (at && typeof at === 'object' ? at[part] : undefined),
			record,
		)
}

/**
 * A value as text.
 *
 * @param {unknown} value The value.
 * @return {string}
 */
function textOf(value) {
	if (value === null) {
		return ''
	}
	return typeof value === 'object' ? JSON.stringify(value) : String(value)
}

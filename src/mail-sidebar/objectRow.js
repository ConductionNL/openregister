/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What a row in the mail panel shows of an object, as the picker boards draw
 * it (WpPickerStates): its record number and one line under its name.
 *
 * @spec openspec/specs/mail-sidebar/spec.md
 */

/**
 * The object's record number: its `identifier`, `number` or `reference`, or ''.
 *
 * @param {object|null} obj The object, as a search result or a connection.
 * @return {string}
 */
export function objectIdentifier(obj) {
	for (const key of ['identifier', 'number', 'reference']) {
		const value = obj?.[key]
		if (
			(typeof value === 'string' || typeof value === 'number')
			&& String(value) !== ''
		) {
			return String(value)
		}
	}
	return ''
}

/**
 * The line under the object's name: its description, or ''.
 *
 * @param {object|null} obj The object, as a search result or a connection.
 * @return {string}
 */
export function objectSubline(obj) {
	const description = obj?.['@self']?.description ?? obj?.description
	return typeof description === 'string' ? description : ''
}

const UUID_RE = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i

const STATUS_KEYS = ['statusLabel', 'statusPublicLabel', 'statusName', 'status']

/**
 * The object's status as a reader names it: the name of an extended status
 * object, its `statusLabel`, `statusPublicLabel` or `statusName`, else a
 * `status` that is not a reference id, or ''.
 *
 * @param {object|null} obj The object, as a search result or a connection.
 * @return {string}
 */
export function objectStatus(obj) {
	const name = extendedStatusName(obj?.status)
	if (name !== '') return name
	const key = STATUS_KEYS.find((candidate) => isReadableStatus(obj?.[candidate]))
	return key === undefined ? '' : obj[key]
}

/**
 * The name of a status read with _extend=status, which is the status object itself, or ''.
 *
 * @param {object|string|null|undefined} status The object's `status`.
 * @return {string}
 */
function extendedStatusName(status) {
	if (!status || typeof status !== 'object') return ''
	const name = status.name ?? status.title
	return typeof name === 'string' ? name : ''
}

/**
 * Whether a value names a status a reader can read: a non-empty string that is not a reference id.
 *
 * @param {string|object|null|undefined} value The candidate.
 * @return {boolean}
 */
function isReadableStatus(value) {
	return typeof value === 'string' && value !== '' && !UUID_RE.test(value)
}

/**
 * The user id of the object's handler: its `assignee` or `handler`, or ''.
 *
 * @param {object|null} obj The object, as a search result or a connection.
 * @return {string}
 */
export function objectHandler(obj) {
	for (const key of ['assignee', 'handler']) {
		const value = obj?.[key]
		if (typeof value === 'string' && value !== '') {
			return value
		}
	}
	return ''
}

/**
 * The text split around the first match of the typed words, for marking it.
 *
 * @param {string} text The text shown.
 * @param {string} term The typed words.
 * @return {{before: string, match: string, after: string}}
 */
/**
 * Where `needle` first occurs in `source`, ignoring case; -1 when absent or empty.
 *
 * @param {string} source The text
 * @param {string} needle The trimmed term
 * @return {number} The index
 */
function termIndex(source, needle) {
	if (needle === '') {
		return -1
	}
	return source.toLocaleLowerCase().indexOf(needle.toLocaleLowerCase())
}

export function markParts(text, term) {
	const source = String(text || '')
	const needle = String(term || '').trim()
	const at = termIndex(source, needle)
	if (at < 0) {
		return { before: source, match: '', after: '' }
	}
	const end = at + needle.length
	return {
		before: source.slice(0, at),
		match: source.slice(at, end),
		after: source.slice(end),
	}
}

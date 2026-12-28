/**
 * The reason a person gave for a change, as an audit row carries it: the
 * `_reason` key of the row's `changed` map, next to the field changes.
 *
 * @spec openspec/specs/content-versioning/spec.md#requirement-version-metadata-must-capture-comprehensive-context
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

/**
 * The key the reason is stored under in an audit row's `changed` map.
 */
export const REASON_KEY = '_reason'

/**
 * The reason of an audit row, when it has one.
 *
 * @param {object|null|undefined} row The audit trail row.
 * @return {string|null} The reason, or null.
 */
export function changeReasonOf(row) {
	const reason = row?.changed?.[REASON_KEY]
	return typeof reason === 'string' && reason.trim() !== '' ? reason : null
}

/**
 * The field changes of an audit row, without its reason.
 *
 * @param {object|null|undefined} row The audit trail row.
 * @return {object} The changes by field name.
 */
export function fieldChangesOf(row) {
	const changed = row?.changed
	if (changed === null || typeof changed !== 'object' || Array.isArray(changed)) {
		return {}
	}
	return Object.fromEntries(Object.entries(changed).filter(([key]) => key !== REASON_KEY))
}

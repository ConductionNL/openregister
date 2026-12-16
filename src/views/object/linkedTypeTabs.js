/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

/**
 * The integrations a schema's `configuration.linkedTypes` governs, by the id
 * the integration registry gives them. A schema may still name two of them by
 * their legacy linked-type id (`mail`, `todos`).
 */
const GOVERNED = [
	'files',
	'email',
	'contacts',
	'notes',
	'tasks',
	'calendar',
	'talk',
	'deck',
]
const LEGACY = { mail: 'email', todos: 'tasks' }

/**
 * The registry ids a schema switched on, or null when the schema does not
 * declare `linkedTypes` (then every integration shows, as before).
 *
 * @param {object|null} schema The record's schema.
 * @return {string[]|null}
 * @spec openspec/specs/integration-calendar/spec.md
 */
export function schemaLinkedTypes(schema) {
	const declared = schema?.configuration?.linkedTypes
	if (!Array.isArray(declared) || declared.length === 0) {
		return null
	}
	return declared
		.filter((id) => typeof id === 'string')
		.map((id) => LEGACY[id] ?? id)
}

/**
 * Whether an integration's surface shows on the record: always for an
 * integration linkedTypes does not govern (activity, xwiki, the leaves), and
 * for a governed one only when the schema lists it.
 *
 * @param {string} id The integration's registry id.
 * @param {string[]|null} linkedTypes What schemaLinkedTypes() answered.
 * @return {boolean}
 * @spec openspec/specs/integration-calendar/spec.md
 */
export function linkedTypeShown(id, linkedTypes) {
	if (linkedTypes === null || !GOVERNED.includes(id)) {
		return true
	}
	return linkedTypes.includes(id)
}

/**
 * The ids the Integrations widget may show as tabs, or null for all of them.
 *
 * @param {object[]} providers The registered integrations.
 * @param {string[]|null} linkedTypes What schemaLinkedTypes() answered.
 * @return {string[]|null}
 * @spec openspec/specs/integration-calendar/spec.md
 */
export function integrationInclude(providers, linkedTypes) {
	if (linkedTypes === null) {
		return null
	}
	return (providers || [])
		.map((provider) => provider.id)
		.filter((id) => linkedTypeShown(id, linkedTypes))
}

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The dashboard register list joined with the schema list, as the full read sent it.
 *
 * GET /api/dashboard embedded every schema of every register in full, while the page
 * reads the same schemas from GET /api/schemas (2.2 MB on a fleet install). The store
 * now asks for `_schemas=stats`, which keeps each schema as its id and its dashboard
 * statistics; this puts the schema objects back in place.
 *
 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-the-dashboard-read-can-carry-schema-ids-with-their-statistics-only
 */

/** Keys the schema store adds to a list item that the dashboard answer does not carry. */
const STORE_ONLY_KEYS = ['@self', 'showProperties']

/**
 * The schema list by id.
 *
 * @param {Array<object>} schemas The schema list.
 * @return {Map<string, object>} The schemas by id.
 */
function schemasById(schemas) {
	const byId = new Map()
	for (const schema of schemas) {
		if (schema?.id !== undefined && schema?.id !== null) {
			byId.set(String(schema.id), schema)
		}
	}
	return byId
}

/**
 * One schema as the full dashboard read carried it: the list item with the entry's statistics.
 *
 * @param {object} schema The schema list item.
 * @param {object} stats The schema's dashboard statistics.
 * @return {object} The schema entry.
 */
function fullSchemaEntry(schema, stats) {
	const entry = { ...schema }
	for (const key of STORE_ONLY_KEYS) {
		delete entry[key]
	}
	entry.stats = stats
	return entry
}

/**
 * The dashboard entries with each `{ id, stats }` schema replaced by the list's schema.
 *
 * Returns null when an entry names a schema the list does not hold (one the reader's
 * schema list does not show, an orphan id, a list narrowed by a search): the caller
 * then reads the full answer, which keeps such entries exactly as before.
 *
 * @param {Array<object>} registers The dashboard entries, schemas as `{ id, stats }`.
 * @param {Array<object>} schemas The schema list.
 * @return {Array<object>|null} The entries as the full read sent them, or null.
 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-the-dashboard-read-can-carry-schema-ids-with-their-statistics-only
 */
export function joinDashboardSchemas(registers, schemas) {
	if (!Array.isArray(registers) || !Array.isArray(schemas)) {
		return null
	}
	const byId = schemasById(schemas)
	const joined = []
	for (const register of registers) {
		if (!Array.isArray(register?.schemas)) {
			joined.push(register)
			continue
		}
		const entries = []
		for (const lean of register.schemas) {
			const schema = byId.get(String(lean?.id))
			if (schema === undefined) {
				return null
			}
			entries.push(fullSchemaEntry(schema, lean.stats))
		}
		joined.push({ ...register, schemas: entries })
	}
	return joined
}

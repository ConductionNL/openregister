/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What the Tables page hands CnIndexPage's built-in bulk edit: which
 * properties a user may set on many records at once, and the list's own
 * query for "Select all N matching".
 *
 * @module views/search/tableBulkEdit
 */

/** Property types one value can be written to in bulk. */
const SCALAR_TYPES = ['string', 'number', 'integer', 'boolean']

/** The paging and render keys a list request carries and a bulk selection must not. */
const NOT_A_FILTER = ['register', 'schema', 'filters', '_limit', '_page', '_offset', '_extend', '_fields']

/**
 * The bulk edit config for the selected schema: its writable scalar
 * properties, in the schema's order. Null when there are none, so the page
 * offers no Change a field.
 *
 * @param {object|null} schema The selected schema, inherited properties merged.
 * @return {{fields: Array<string>}|null} The config.
 * @spec openspec/changes/tables-bulk-jobs-and-file-search/specs/bulk-action-jobs/spec.md#requirement-the-tables-page-runs-bulk-actions-as-jobs
 */
export function tableBulkEdit(schema) {
	const properties = schema && schema.properties && typeof schema.properties === 'object' ? schema.properties : {}
	const fields = Object.entries(properties)
		.filter(([key, property]) => property && typeof property === 'object'
			&& !key.startsWith('@') && key !== 'id'
			&& property.readOnly !== true && property.visible !== false
			&& property.writeBack !== false
			&& SCALAR_TYPES.includes(property.type))
		.sort(([, a], [, b]) => (Number(a.order) || 0) - (Number(b.order) || 0))
		.map(([key]) => key)
	return fields.length > 0 ? { fields } : null
}

/**
 * The records list's query as a bulk job selects by it: the search, the
 * sort and every filter, flattened the way the list request sends them,
 * without register, schema, paging or render keys.
 *
 * @param {object|null} searchParams The records list's search parameters.
 * @return {object} The query.
 * @spec openspec/changes/tables-bulk-jobs-and-file-search/specs/bulk-action-jobs/spec.md#requirement-the-tables-page-runs-bulk-actions-as-jobs
 */
export function tableListQuery(searchParams) {
	const query = {}
	const params = searchParams || {}
	for (const [key, value] of Object.entries(params)) {
		if (!NOT_A_FILTER.includes(key) && value !== undefined && value !== null && value !== '') {
			query[key] = value
		}
	}
	if (params.filters && typeof params.filters === 'object') {
		for (const [field, values] of Object.entries(params.filters)) {
			if (Array.isArray(values) ? values.length > 0 : Boolean(values)) {
				query[field] = values
			}
		}
	}
	return query
}

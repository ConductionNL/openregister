/**
 * The Tables page's bulk edit (tables-bulk-jobs-and-file-search, task 2.1):
 * which properties "Change a field" offers, and the list query "Select all N
 * matching" hands to the bulk job.
 *
 * CnIndexPage owns the dialogs, the preview and the job; it only shows an
 * action the instance lists in `/api/bulk-actions`. The page decides which
 * fields a person may set on many rows at once and passes its own query.
 *
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 * @spec openspec/changes/archive/2026-12-05-tables-bulk-jobs-and-file-search/design.md
 */

/** Property types whose one value can be set on many rows with the form's own control. */
const SETTABLE_TYPES = ['string', 'number', 'integer', 'boolean']

/** String formats that identify one record or hold a file, never one value for forty rows. */
const PER_ROW_FORMATS = ['uuid', 'uri', 'url', 'email', 'file', 'binary', 'password']

/**
 * The properties of one schema that "Change a field" offers.
 *
 * A property is offered when it holds a single plain value (string, number,
 * integer, boolean, or an enum of those), is not read-only, is not hidden from
 * the form, and is not a per-row identity (a uuid, url, e-mail or file format).
 * Arrays, objects and relations are left out: one value for every selected row
 * would overwrite what each row holds.
 *
 * @param {object|null} schema The schema the page lists, with its properties
 * @return {Array<string>} The property keys, in the schema's own order
 * @spec openspec/changes/archive/2026-12-05-tables-bulk-jobs-and-file-search/specs/bulk-action-jobs/spec.md
 */
export function bulkEditFields(schema) {
	const properties = schema && typeof schema.properties === 'object' && schema.properties !== null ? schema.properties : {}
	const entries = Object.entries(properties)
		.filter(([, property]) => isSettable(property))
		.sort(([, a], [, b]) => orderOf(a) - orderOf(b))
	return entries.map(([key]) => key)
}

/**
 * Whether one property can take one value for every selected row.
 *
 * @param {object} property A JSON Schema property
 * @return {boolean} True when the property is offered
 */
function isSettable(property) {
	if (!property || typeof property !== 'object') {
		return false
	}
	if (property.readOnly === true || property.hideOnForm === true || property.immutable === true) {
		return false
	}
	if (property.$ref || property.relation || property.inversedBy) {
		return false
	}
	const type = Array.isArray(property.type) ? property.type.find((t) => t !== 'null') : property.type
	if (!SETTABLE_TYPES.includes(type)) {
		return false
	}
	return !(typeof property.format === 'string' && PER_ROW_FORMATS.includes(property.format))
}

/**
 * The property's form order, unordered ones last.
 *
 * @param {object} property A JSON Schema property
 * @return {number} The order
 */
function orderOf(property) {
	const order = Number(property.order)
	return Number.isFinite(order) ? order : Number.MAX_SAFE_INTEGER
}

/**
 * The bulk edit config CnIndexPage takes: `{ fields }` for a page listing one
 * register and schema with at least one settable property, else null (no
 * "Change a field").
 *
 * @param {object|null} schema The listed schema
 * @param {boolean} oneSchemaListed Whether a register and a schema are chosen
 * @return {{fields: Array<string>}|null} The config
 * @spec openspec/changes/archive/2026-12-05-tables-bulk-jobs-and-file-search/specs/bulk-action-jobs/spec.md
 */
export function bulkEditConfig(schema, oneSchemaListed) {
	if (!oneSchemaListed) {
		return null
	}
	const fields = bulkEditFields(schema)
	return fields.length > 0 ? { fields } : null
}

/**
 * The list query the page searches with, for a job that selects every
 * matching row, in the shape the objects API reads it: the search params with
 * empty values dropped, without `register` and `schema` (the job carries those
 * and the API reads them from the path, never as property filters), and with
 * `filters` flattened into one key per field, as the search store sends it.
 * CnIndexPage drops the paging keys itself.
 *
 * @param {object|null} searchParams The page's search params
 * @return {object|null} The query, or null when no register and schema are chosen
 * @spec openspec/changes/archive/2026-12-05-tables-bulk-jobs-and-file-search/specs/bulk-action-jobs/spec.md
 */
export function bulkListQuery(searchParams) {
	if (!searchParams || searchParams.register === null || searchParams.register === undefined
		|| searchParams.schema === null || searchParams.schema === undefined) {
		return null
	}
	const params = { ...searchParams }
	const filters = params.filters
	delete params.register
	delete params.schema
	delete params.filters
	if (filters && typeof filters === 'object') {
		for (const [field, values] of Object.entries(filters)) {
			if ((Array.isArray(values) && values.length > 0) || (values && !Array.isArray(values))) {
				params[field] = values
			}
		}
	}
	const query = {}
	for (const [key, value] of Object.entries(params)) {
		if (value === null || value === undefined || value === '') {
			continue
		}
		query[key] = value
	}
	return query
}

/**
 * Where a bulk job that keeps running after its dialog closed can be followed:
 * the Operations page (design D-3). CnIndexPage links "1 job running" here.
 *
 * @param {object|null} router The app's router
 * @return {string} The page's address, or '' when the router has no such page
 * @spec openspec/changes/archive/2026-12-05-tables-bulk-jobs-and-file-search/design.md
 */
export function bulkJobsHref(router) {
	if (!router || typeof router.resolve !== 'function') {
		return ''
	}
	try {
		const resolved = router.resolve({ name: 'operationsConsole' })
		return (resolved && resolved.matched && resolved.matched.length > 0 && resolved.href) || ''
	} catch {
		return ''
	}
}

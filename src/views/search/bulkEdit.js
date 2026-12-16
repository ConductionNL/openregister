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
	const properties = schema && isObject(schema.properties) ? schema.properties : {}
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
	return (
		isObject(property)
		&& isEditableOnForm(property)
		&& !isRelation(property)
		&& SETTABLE_TYPES.includes(valueType(property))
		&& !isPerRowFormat(property)
	)
}

/**
 * Whether a value is a non-null object.
 *
 * @param {unknown} value Any value
 * @return {boolean} True for an object or an array
 */
function isObject(value) {
	return Boolean(value) && typeof value === 'object'
}

/**
 * Whether the form lets a person write the property: not read-only, hidden or immutable.
 *
 * @param {object} property A JSON Schema property
 * @return {boolean} True when the form offers it for writing
 */
function isEditableOnForm(property) {
	return (
		property.readOnly !== true
		&& property.hideOnForm !== true
		&& property.immutable !== true
	)
}

/**
 * Whether the property points at other records.
 *
 * @param {object} property A JSON Schema property
 * @return {boolean} True for a $ref, a relation or an inverse relation
 */
function isRelation(property) {
	return Boolean(property.$ref || property.relation || property.inversedBy)
}

/**
 * The property's value type, the first non-null one of a type list.
 *
 * @param {object} property A JSON Schema property
 * @return {string|undefined} The type
 */
function valueType(property) {
	return Array.isArray(property.type)
		? property.type.find((t) => t !== 'null')
		: property.type
}

/**
 * Whether the property's format holds a per-row identity or a file.
 *
 * @param {object} property A JSON Schema property
 * @return {boolean} True for a uuid, url, e-mail, file or password format
 */
function isPerRowFormat(property) {
	return (
		typeof property.format === 'string'
		&& PER_ROW_FORMATS.includes(property.format)
	)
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
	if (!hasRegisterAndSchema(searchParams)) {
		return null
	}
	const params = { ...searchParams }
	delete params.register
	delete params.schema
	delete params.filters
	Object.assign(params, filledFilters(searchParams.filters))
	return Object.fromEntries(
		Object.entries(params).filter(([, value]) => !isEmptyParam(value)),
	)
}

/**
 * Whether the search params name a register and a schema.
 *
 * @param {object|null} searchParams The page's search params
 * @return {boolean} True when both are set
 */
function hasRegisterAndSchema(searchParams) {
	return (
		Boolean(searchParams)
		&& !isUnset(searchParams.register)
		&& !isUnset(searchParams.schema)
	)
}

/**
 * The filters that hold a value: a non-empty list or any other truthy value.
 *
 * @param {unknown} filters The page's filters, one entry per field
 * @return {object} The filled filters, in their own order
 */
function filledFilters(filters) {
	if (!isObject(filters)) {
		return {}
	}
	return Object.fromEntries(
		Object.entries(filters).filter(([, values]) => hasFilterValue(values)),
	)
}

/**
 * Whether one filter holds a value.
 *
 * @param {unknown} values The filter's value or values
 * @return {boolean} True for a non-empty list or a truthy value
 */
function hasFilterValue(values) {
	return Array.isArray(values) ? values.length > 0 : Boolean(values)
}

/**
 * Whether a value is null or undefined.
 *
 * @param {unknown} value Any value
 * @return {boolean} True when unset
 */
function isUnset(value) {
	return value === null || value === undefined
}

/**
 * Whether a search param is left out of the query: unset or the empty string.
 *
 * @param {unknown} value The param's value
 * @return {boolean} True when it is dropped
 */
function isEmptyParam(value) {
	return isUnset(value) || value === ''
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
		return matchedHref(router.resolve({ name: 'operationsConsole' }))
	} catch {
		return ''
	}
}

/**
 * The address of a resolved route, or '' when it matched nothing.
 *
 * @param {object|null} resolved What the router resolved
 * @return {string} The address
 */
function matchedHref(resolved) {
	const matched = Boolean(
		resolved && resolved.matched && resolved.matched.length > 0,
	)
	return (matched && resolved.href) || ''
}

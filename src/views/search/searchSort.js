/**
 * The Tables page's column sort as the object list query reads it.
 *
 * A header click used to be stored as `sortKey` / `sortOrder` in the search
 * params, and the search store sends every param it holds to
 * `GET /api/objects/{register}/{schema}`. The API does not know those two
 * names, reads them as property filters, and answers an EMPTY list: clicking a
 * column header emptied the table. The API sorts on `_order` (sent as
 * `_order={"title":"asc"}`), so the sort is stored as that, and the header
 * state is read back from it.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-ordering-on-a-string-property-ignores-letter-case-on-every-supported-database-req-cio-001
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

/**
 * The search params for a header sort: `_order` with one column, or none.
 *
 * @param {string|null} key The column key, or null for the default order.
 * @param {string} order `asc` or `desc`; anything else sorts ascending.
 * @return {{_order: object|null}} The params to merge into the search.
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-ordering-on-a-string-property-ignores-letter-case-on-every-supported-database-req-cio-001
 */
export function orderParams(key, order) {
	if (!key) {
		return { _order: null }
	}

	return { _order: { [key]: order === 'desc' ? 'desc' : 'asc' } }
}

/**
 * The header state that matches the `_order` the search holds.
 *
 * @param {object} params The search params.
 * @return {{sortKey: string|null, sortOrder: string}} The header state.
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-ordering-on-a-string-property-ignores-letter-case-on-every-supported-database-req-cio-001
 */
export function headerSortOf(params) {
	const order = orderObjectOf(params?._order)
	if (!order) {
		return { sortKey: null, sortOrder: 'asc' }
	}

	const [key, direction] = Object.entries(order)[0] || [null, 'asc']
	return {
		sortKey: key,
		sortOrder: String(direction).toLowerCase() === 'desc' ? 'desc' : 'asc',
	}
}

/**
 * The `_order` the search holds as an object: JSON text is parsed, anything
 * that is not a plain object afterwards counts as no order.
 *
 * @param {object|string|null} order The `_order` search param.
 * @return {object|null} The order object, or null.
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-ordering-on-a-string-property-ignores-letter-case-on-every-supported-database-req-cio-001
 */
function orderObjectOf(order) {
	const parsed = typeof order === 'string' ? parsedJson(order) : order
	if (!parsed || typeof parsed !== 'object' || Array.isArray(parsed)) {
		return null
	}
	return parsed
}

/**
 * JSON text parsed, or null when it is not JSON.
 *
 * @param {string} text The text.
 * @return {object|string|number|boolean|null} The parsed value, or null.
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-ordering-on-a-string-property-ignores-letter-case-on-every-supported-database-req-cio-001
 */
function parsedJson(text) {
	try {
		return JSON.parse(text)
	} catch {
		return null
	}
}

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * geoSearch — the records of a schema inside a drawn area.
 *
 * Posts the records list's own search parameters, flattened the way the
 * search store sends them, together with `geometry.within`, to
 * `POST /api/objects/{register}/{schema}/geo-search` (objects#geoSearch).
 * The server runs the ordinary listing with those filters and keeps the
 * records whose geometry lies inside the area.
 *
 * @spec openspec/specs/geo-metadata-kaart/spec.md#requirement-req-geomap-002-records-with-a-geometry-can-be-seen-and-searched-on-a-map
 */

import { generateUrl } from '@nextcloud/router'
import { withRequestToken } from '../requestToken.js'

/**
 * Whether a search parameter holds a value worth sending.
 *
 * @param {unknown} value The parameter's value.
 * @return {boolean} Whether it is set.
 */
function isSet(value) {
	return value !== undefined && value !== null && value !== ''
}

/**
 * Whether a field filter selects anything: a non-empty list, or a truthy value.
 *
 * @param {unknown} values The filter's values.
 * @return {boolean} Whether it is active.
 */
function isActiveFilter(values) {
	return Array.isArray(values) ? values.length > 0 : Boolean(values)
}

/**
 * The entries of an object that pass a test, in their order.
 *
 * @param {object} source The object.
 * @param {(value: unknown) => boolean} keep The test on each value.
 * @return {object} The kept entries.
 */
function entriesWhere(source, keep) {
	return Object.fromEntries(
		Object.entries(source).filter(([, value]) => keep(value)),
	)
}

/**
 * The request body: the active search parameters without register and
 * schema, the `filters` object spread into field filters, and the area.
 *
 * @param {object} searchParams The records list's search parameters.
 * @param {{area: object, property: (string|null|undefined)}} within The area (a GeoJSON Polygon or MultiPolygon) and the geometry property to test, if any.
 * @return {object} The body.
 * @spec openspec/specs/geo-metadata-kaart/spec.md#requirement-req-geomap-002-records-with-a-geometry-can-be-seen-and-searched-on-a-map
 */
export function geoSearchBody(searchParams, within) {
	// eslint-disable-next-line no-unused-vars -- register and schema travel in the URL, not the body
	const { register, schema, filters, ...rest } = searchParams || {}
	const body = {
		...entriesWhere(rest, isSet),
		...activeFieldFilters(filters),
		geometry: { within: within.area },
	}
	if (within.property) body.property = within.property
	return body
}

/**
 * The active entries of the `filters` object, spread into field filters.
 *
 * @spec exclude Request body helper for the geo search.
 * @param {*} filters The `filters` search parameter.
 * @return {object} The active field filters.
 */
function activeFieldFilters(filters) {
	return filters && typeof filters === 'object'
		? entriesWhere(filters, isActiveFilter)
		: {}
}

/**
 * The records of a geo-search answer.
 *
 * @param {Response} response The server's answer.
 * @return {Promise<Array<object>>} The records inside.
 * @throws {Error} When the server refused the search.
 */
async function resultsOf(response) {
	const data = await response.json().catch(() => ({}))
	if (!response.ok) {
		throw new Error(data.error || `Geo search failed (${response.status})`)
	}
	return Array.isArray(data.results) ? data.results : []
}

/**
 * Ask the server for the records inside an area.
 *
 * @param {object} searchParams The records list's search parameters (with register and schema).
 * @param {{area: object, property: (string|null|undefined)}} within The area (a GeoJSON Polygon or MultiPolygon) and the geometry property to test, if any.
 * @return {Promise<Array<object>>} The records inside.
 * @throws {Error} When the server refuses the search.
 * @spec openspec/specs/geo-metadata-kaart/spec.md#requirement-req-geomap-002-records-with-a-geometry-can-be-seen-and-searched-on-a-map
 */
export async function searchWithinArea(searchParams, within) {
	const { register, schema } = searchParams || {}
	const url = generateUrl(
		'/apps/openregister/api/v1/objects/{register}/{schema}/geo-search',
		{ register, schema },
	)
	const body = JSON.stringify(geoSearchBody(searchParams, within))
	const init = withRequestToken({
		method: 'POST',
		headers: { 'Content-Type': 'application/json' },
		body,
	})
	return resultsOf(await fetch(url, init))
}

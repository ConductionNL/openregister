/**
 * The first list of a GraphQL result as a table, the way the export route flattens it.
 *
 * Mirrors AdminQueryExport::tableOf(): the first value of `data` that is a
 * connection (`edges[].node`), a plain list, or a `groupBy` connection's
 * `groups` buckets is the table; each record is
 * flattened to dotted paths, and a list value is written as its JSON.
 *
 * @spec openspec/specs/admin-query-console/spec.md
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

/**
 * Whether a value is a scalar: null or anything that is not an object.
 *
 * @param {object|Array|string|number|boolean|null} value The value
 * @return {boolean} True for a scalar
 */
function isScalar(value) {
	return value === null || typeof value !== 'object'
}

/**
 * The node of one connection edge, or the edge itself when it carries none.
 *
 * @param {object|string|number|boolean|null} edge The edge
 * @return {object|string|number|boolean|null} The node
 */
function nodeOf(edge) {
	return !isScalar(edge) && 'node' in edge ? edge.node : edge
}

/**
 * The records one value of `data` holds as a list, or null when it is not one.
 *
 * A connection's `edges` win over its `groupBy` buckets; a connection asked only
 * for its `groups` buckets answers with the buckets.
 *
 * @param {object|Array|string|number|boolean|null} value One value of the result's `data`
 * @return {Array|null} The records
 */
function listOf(value) {
	if (isScalar(value)) {
		return null
	}

	if (Array.isArray(value.edges)) {
		return value.edges.map(nodeOf)
	}

	if (Array.isArray(value)) {
		return value
	}

	return Array.isArray(value.groups) ? value.groups : null
}

/**
 * The records of the first list in a result's `data`, or null when there is none.
 *
 * @param {object|null} data The result's `data`
 * @return {Array|null} The records
 */
export function firstList(data) {
	if (isScalar(data)) {
		return null
	}

	for (const value of Object.values(data)) {
		const list = listOf(value)
		if (list !== null) {
			return list
		}
	}

	return null
}

/**
 * A record flattened to `path => scalar`, a list written as its JSON.
 *
 * @param {object|Array|string|number|boolean|null} value The value
 * @param {string} prefix The dotted path so far
 * @return {object} The flattened record
 */
export function flatten(value, prefix = '') {
	if (isScalar(value)) {
		return { [prefix]: value }
	}

	if (Array.isArray(value)) {
		return { [prefix]: JSON.stringify(value) }
	}

	let flat = {}
	for (const [key, nested] of Object.entries(value)) {
		flat = { ...flat, ...flatten(nested, childPath(prefix, key)) }
	}

	return flat
}

/**
 * The dotted path of a key under a prefix.
 *
 * @param {string} prefix The dotted path so far, empty at the top
 * @param {string} key The key
 * @return {string} The path
 */
function childPath(prefix, key) {
	return prefix === '' ? key : `${prefix}.${key}`
}

/**
 * The table of a result: its columns in first-seen order and its flattened rows.
 *
 * @param {object} result The GraphQL result
 * @return {{columns: Array<string>, rows: Array<object>}|null} The table, or null without a list
 */
export function tableOf(result) {
	const records = firstList(result?.data)
	if (records === null) {
		return null
	}

	const columns = []
	const rows = records.map((record) => {
		const flat = flatten(record)
		for (const column of Object.keys(flat)) {
			if (!columns.includes(column)) {
				columns.push(column)
			}
		}
		return flat
	})

	return { columns, rows }
}

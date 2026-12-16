/**
 * The schema operations of a register, read from its OpenAPI description
 * (api-explorer-in-the-app, REQ-APIX-001).
 *
 * Pure functions: from the document `GET /api/registers/{id}/oas` answers to
 * the list the API page shows, and from an operation and the values a reader
 * typed to the request the page sends.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/graphql-api/spec.md#requirement-req-apix-001-the-api-can-be-tried-from-inside-the-app
 */

/** The methods the page lists, in the order it lists them. */
export const LISTED_METHODS = ['get', 'post', 'put', 'patch', 'delete']

/** The methods whose call carries a JSON body. */
export const BODY_METHODS = ['post', 'put', 'patch']

/** Where a schema's object paths start in the register's document. */
const OBJECT_PATH_PREFIX = '/objects/'

/**
 * The `{name}` parameters of a path, in order.
 *
 * @spec openspec/specs/graphql-api/spec.md#requirement-req-apix-001-the-api-can-be-tried-from-inside-the-app
 * @param {string} path The path, such as `/objects/{register}/{schema}/{id}`.
 * @return {Array<string>} The parameter names.
 */
export function pathParameters(path) {
	return [...String(path).matchAll(/{(\w+)}/g)].map((match) => match[1])
}

/**
 * The schema operations of a register's OpenAPI document, grouped by the
 * schema (the operation's first tag) in document order.
 *
 * Only paths under `/objects/` are listed: the list, read, create, update,
 * patch and delete operations of each schema and the schema's own object
 * routes. The JSON-LD contexts and the like are left out.
 *
 * @spec openspec/specs/graphql-api/spec.md#requirement-req-apix-001-the-api-can-be-tried-from-inside-the-app
 * @param {object} oas The OpenAPI document.
 * @return {Array<{tag: string, operations: Array<object>}>} The groups.
 */
export function operationsFromOas(oas) {
	const listed = Object.entries(oas?.paths ?? {})
		.filter(([path, item]) => isObjectPathItem(path, item))
		.flatMap(([path, item]) => pathOperations(path, item))
	return [...groupByTag(listed).entries()].map(([tag, operations]) => ({
		tag,
		operations,
	}))
}

/**
 * The operations per tag, the tags in the order they first appear.
 *
 * @param {Array<{tag: string, operation: object}>} listed The operations with their tag.
 * @return {Map<string, Array<object>>} The groups.
 */
function groupByTag(listed) {
	const groups = new Map()
	for (const { tag, operation } of listed) {
		if (!groups.has(tag)) {
			groups.set(tag, [])
		}
		groups.get(tag).push(operation)
	}
	return groups
}

/**
 * Whether a path of the document is one of a schema's object paths.
 *
 * @param {string} path The path.
 * @param {unknown} item The path item.
 * @return {boolean} True for an object path item.
 */
function isObjectPathItem(path, item) {
	return (
		path.startsWith(OBJECT_PATH_PREFIX)
		&& item !== null
		&& typeof item === 'object'
	)
}

/**
 * The listed operations of one path item, in method order, each with the tag
 * it is grouped under (its first tag, or the path when it has none).
 *
 * @param {string} path The path.
 * @param {object} item The path item.
 * @return {Array<{tag: string, operation: object}>} The operations.
 */
function pathOperations(path, item) {
	return LISTED_METHODS.filter((method) => item[method]).map((method) => ({
		tag: item[method].tags?.[0] ?? path,
		operation: {
			...methodFields(method, path),
			summary: item[method].summary ?? '',
			operationId: item[method].operationId ?? '',
		},
	}))
}

/**
 * What the API page shows of an operation's method and path.
 *
 * @param {string} method The lower-case method.
 * @param {string} path The path.
 * @return {object} Key, method, path, path parameters and whether it takes a body.
 */
function methodFields(method, path) {
	return {
		key: method + ' ' + path,
		method: method.toUpperCase(),
		path,
		pathParams: pathParameters(path),
		hasBody: BODY_METHODS.includes(method),
	}
}

/**
 * The base URL the samples address, from the document's first server, or
 * the given fallback when the document names none.
 *
 * @spec openspec/specs/graphql-api/spec.md#requirement-req-apix-001-the-api-can-be-tried-from-inside-the-app
 * @param {object} oas The OpenAPI document.
 * @param {string} fallback The URL to use without a server.
 * @return {string} The base URL.
 */
export function serverUrl(oas, fallback) {
	const url = oas?.servers?.[0]?.url
	return typeof url === 'string' && url !== '' ? url : fallback
}

/**
 * The body a reader typed, parsed; `undefined` for an empty field.
 *
 * @spec openspec/specs/graphql-api/spec.md#requirement-req-apix-001-the-api-can-be-tried-from-inside-the-app
 * @param {string} text The typed JSON.
 * @return {{ok: boolean, value: *}} The parsed value, or ok false when it is not JSON.
 */
export function parseBody(text) {
	if (String(text ?? '').trim() === '') {
		return { ok: true, value: undefined }
	}
	try {
		return { ok: true, value: JSON.parse(text) }
	} catch {
		return { ok: false, value: undefined }
	}
}

/**
 * Whether every path parameter of an operation has a value.
 *
 * @spec openspec/specs/graphql-api/spec.md#requirement-req-apix-001-the-api-can-be-tried-from-inside-the-app
 * @param {object} operation The operation.
 * @param {object} values The typed values per parameter.
 * @return {boolean} True when the call can be made.
 */
export function isComplete(operation, values) {
	return operation.pathParams.every(
		(name) => String(values?.[name] ?? '').trim() !== '',
	)
}

/**
 * Pure helpers of the configuration preview modal: which rows a preview
 * offers, which are picked by default, and the selection the import
 * endpoint (`POST /api/configurations/{id}/import`) takes.
 *
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-configuration-preview-names-what-an-import-would-change
 */

const KINDS = ['registers', 'schemas', 'objects']

/**
 * The selection key of one preview row: a register or schema by its slug, an
 * object by `register:schema:slug`. Null when the row lacks what the key needs.
 *
 * @param {string} kind 'registers', 'schemas' or 'objects'
 * @param {object} row  The preview row
 * @return {string|null} The key
 * @spec openspec/specs/data-import-export/spec.md#scenario-a-remote-object-can-be-selected-from-its-row
 */
export function rowKey(kind, row) {
	if (!hasSlug(row)) {
		return null
	}
	return kind === 'objects' ? objectKey(row) : row.slug
}

/**
 * Whether a preview row carries a non-empty slug.
 *
 * @param {object} row The preview row
 * @return {boolean} True when it has one
 */
function hasSlug(row) {
	return Boolean(row) && typeof row.slug === 'string' && row.slug !== ''
}

/**
 * The key of an object row, `register:schema:slug`; null without a register or schema.
 *
 * @param {object} row The preview row, with a slug
 * @return {string|null} The key
 */
function objectKey(row) {
	if (!row.register || !row.schema) {
		return null
	}
	return `${row.register}:${row.schema}:${row.slug}`
}

/**
 * Whether a row can be imported: it creates or updates and has a key.
 *
 * @param {string} kind 'registers', 'schemas' or 'objects'
 * @param {object} row  The preview row
 * @return {boolean} True when selectable
 */
export function isSelectable(kind, row) {
	return (
		(row?.action === 'create' || row?.action === 'update')
		&& rowKey(kind, row) !== null
	)
}

/**
 * The preview's rows per kind, each with its key and whether it can be picked.
 *
 * @param {object|null} preview The preview document
 * @return {Array<{kind: string, rows: Array<object>}>} One group per kind that has rows
 */
export function previewGroups(preview) {
	if (!preview || typeof preview !== 'object') {
		return []
	}
	return KINDS.map((kind) => ({
		kind,
		rows: (Array.isArray(preview[kind]) ? preview[kind] : []).map((row) => ({
			...row,
			key: rowKey(kind, row),
			selectable: isSelectable(kind, row),
			changes: Array.isArray(row.changes) ? row.changes : [],
		})),
	})).filter((group) => group.rows.length > 0)
}

/**
 * The keys picked when the preview opens: every create and update row.
 *
 * @param {Array<object>} groups From previewGroups()
 * @return {object} `{ registers: [], schemas: [], objects: [] }`
 */
export function defaultSelection(groups) {
	const selection = { registers: [], schemas: [], objects: [] }
	for (const group of groups) {
		for (const row of group.rows) {
			if (row.selectable) {
				selection[group.kind].push(row.key)
			}
		}
	}
	return selection
}

/**
 * How many keys a selection names.
 *
 * @param {object} selection The selection
 * @return {number} The count
 */
export function selectionCount(selection) {
	return KINDS.reduce(
		(sum, kind) =>
			sum + (Array.isArray(selection?.[kind]) ? selection[kind].length : 0),
		0,
	)
}

/**
 * A change value as one line of text.
 *
 * @param {unknown} value The value
 * @return {string} The text; empty for null or undefined
 */
export function changeText(value) {
	if (value === null || value === undefined) {
		return ''
	}
	return typeof value === 'object' ? JSON.stringify(value) : String(value)
}

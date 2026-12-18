/**
 * The Tables page's export as a bulk job (tables-bulk-jobs-and-file-search,
 * task 2.2): the selected rows, or every row the current filter matches, go to
 * one CSV in the user's Files under Exports, written on Nextcloud's background
 * jobs by the `openregister:export-selection` action.
 *
 * @spec openspec/changes/archive/2026-12-05-tables-bulk-jobs-and-file-search/specs/bulk-action-jobs/spec.md#requirement-the-tables-page-runs-bulk-actions-as-jobs
 */
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

/** The bulk action that writes one row of a selection to the job's CSV. */
export const EXPORT_ACTION = 'openregister:export-selection'

/** The paging keys a list query carries and a query selection must not. */
const PAGING_KEYS = ['_limit', '_page', '_offset', 'limit', 'page', 'offset']

/**
 * A file name the action accepts (letters, digits, dash, underscore): the
 * schema's slug or title and the moment of the export.
 *
 * @param {object|null} schema The listed schema
 * @param {Date} now The moment of the export
 * @return {string} The file name, without extension
 */
export function exportFileName(schema, now = new Date()) {
	const base =
		String(schema?.slug || schema?.title || 'export')
			.normalize('NFKD')
			.replace(/[^A-Za-z0-9_-]+/g, '-')
			.replace(/^[^A-Za-z0-9]+|-+$/g, '')
			.slice(0, 60) || 'export'
	const stamp = now
		.toISOString()
		.slice(0, 19)
		.replace(/[-:]/g, '')
		.replace('T', '-')
	return `${base}-${stamp}`
}

/**
 * The job's selection: the ticked ids, or the page's query (without paging)
 * when the user selected all matching rows or ticked nothing.
 *
 * @param {object} options The selection
 * @param {Array<string|number>} [options.ids] The ticked row ids
 * @param {object|null} [options.query] The page's list query
 * @param {boolean} [options.allMatching] Whether "Select all N matching" is on
 * @return {{ids: Array<string>}|{query: object}|null} The selection, or null when there is none
 */
export function exportSelection({ ids, query, allMatching }) {
	if (usesTickedIds(ids, allMatching)) {
		return { ids: ids.map(String) }
	}
	return isListQuery(query) ? { query: withoutPaging(query) } : null
}

/**
 * Whether the job exports the ticked rows rather than the page's query.
 *
 * @param {Array<string|number>} [ids] The ticked row ids
 * @param {boolean} [allMatching] Whether "Select all N matching" is on
 * @return {boolean} True when rows are ticked and "all matching" is off
 */
function usesTickedIds(ids = [], allMatching = false) {
	return !allMatching && ids.length > 0
}

/**
 * Whether a list query was given.
 *
 * @param {object|null} query The page's list query
 * @return {boolean} True for an object
 */
function isListQuery(query) {
	return Boolean(query) && typeof query === 'object'
}

/**
 * A list query without its paging keys, the other keys in their order.
 *
 * @param {object} query The page's list query
 * @return {object} The query without paging
 */
function withoutPaging(query) {
	return Object.fromEntries(
		Object.entries(query).filter(([key]) => !PAGING_KEYS.includes(key)),
	)
}

/**
 * The body that creates an export job.
 *
 * @spec exclude Request plumbing of the export job.
 * @param {object} options The export, as startExportJob takes it
 * @return {object} The request body
 */
function exportJobBody({ selection, register, schema, fileName }) {
	return {
		action: EXPORT_ACTION,
		parameters: { fileName },
		selection,
		register: Number(register),
		schema: Number(schema),
	}
}

/**
 * Create the export job and start it: one preview, then the commit, so the
 * file fills in the background while the user keeps working.
 *
 * @param {object} options The export
 * @param {object} options.selection From exportSelection()
 * @param {string|number} options.register The listed register id
 * @param {string|number} options.schema The listed schema id
 * @param {string} options.fileName From exportFileName()
 * @return {Promise<{job: object, path: string}>} The committed job and the file's path in Files
 */
export async function startExportJob({ selection, register, schema, fileName }) {
	const created = await axios.post(
		generateUrl('/apps/openregister/api/bulk-jobs'),
		exportJobBody({ selection, register, schema, fileName }),
	)
	const job = created.data
	const committed = await axios.post(
		generateUrl('/apps/openregister/api/bulk-jobs/{id}/commit', { id: job.id }),
	)
	return { job: committed.data || job, path: `Exports/${fileName}.csv` }
}

/**
 * The sentence an error from the bulk job API carries.
 *
 * @param {Error} error The axios error
 * @return {string} The message
 */
export function exportErrorMessage(error) {
	const body = error?.response?.data
	return String(body?.message || body?.error || error?.message || '')
}

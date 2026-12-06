/**
 * The whole-base import: what the screen sends and how it reads the job.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-006
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
 */

/**
 * The product tiles of the board, in its order. `reads` says whether a base
 * from that product can be read today, `connects` that it can also be read over
 * its connection with a base id and a personal token; the file tile goes to the
 * one-file import.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
 */
export const BASE_PRODUCTS = [
	{ id: 'airtable', label: 'Airtable', reads: true },
	{ id: 'baserow', label: 'Baserow', reads: true },
	{ id: 'nocodb', label: 'NocoDB', reads: true, connects: true },
	{ id: 'nextcloud-tables', label: 'Nextcloud Tables', reads: false },
	{ id: 'microsoft-lists', label: 'Microsoft Lists', reads: false },
]

/**
 * How many rows per table a trial import writes (BaseImportRun::TRIAL_ROWS).
 */
export const TRIAL_ROWS = 100

/**
 * The conflict policy behind the board's checkbox "update existing records
 * with the same key instead of creating duplicates".
 *
 * @param {boolean} updateExisting Whether the box is ticked
 * @return {string} The policy the server takes
 */
export function policyFor(updateExisting) {
	return updateExisting ? 'upsert' : 'create-only'
}

/**
 * One row per source table for step 2: the type it becomes, its rows and
 * the remarks (each link field becomes a relation, attachments become files).
 *
 * @param {object} plan The plan proposeBase answered
 * @return {Array<{table: string, type: string, isNew: boolean, rows: number, links: Array<string>, attachments: {count: number, bytes: number}}>} The rows, in load order
 */
export function planRows(plan) {
	const schemas = plan?.proposal?.schemas || {}
	const tableBySlug = {}
	for (const [table, schema] of Object.entries(schemas)) {
		tableBySlug[schema.slug] = table
	}
	const links = {}
	for (const relation of plan?.proposal?.relations || []) {
		const table = tableBySlug[relation.schema]
		if (table === undefined) {
			continue
		}
		const columns = schemas[table].columns || {}
		const column = Object.keys(columns).find((name) => columns[name] === relation.property) || relation.property
		links[table] = [...(links[table] || []), column]
	}
	const order = plan?.order || Object.keys(schemas)
	const history = Object.entries(plan?.history || {}).map(([table, entry]) => ({
		table,
		type: '',
		isNew: false,
		rows: entry.rows || 0,
		links: [],
		attachments: { count: 0, bytes: 0 },
		historyOf: schemas[entry.parent]?.title || entry.parent,
	}))
	return [...order.map((table) => ({
		table,
		type: schemas[table]?.title || table,
		isNew: true,
		rows: plan?.tables?.[table] || 0,
		links: links[table] || [],
		attachments: {
			count: plan?.attachments?.[table]?.count || 0,
			bytes: plan?.attachments?.[table]?.bytes || 0,
		},
	})), ...history]
}

/**
 * The status of every table of a running or finished job, in load order:
 * `done` with its records, `running` for the table being written, `waiting`.
 *
 * @param {object} plan The plan the job was confirmed from
 * @param {object} job The bulk job as /api/bulk-jobs/{id} answers it
 * @return {Array<{table: string, status: string, records: number, failed: number, files: number, filesTooLarge: number, filesNotWritten: number}>} One row per table
 */
export function jobTables(plan, job) {
	const done = {}
	for (const row of tableOutcomes(job)) {
		if (row.pass !== 'rows') {
			continue
		}
		done[row.table] = row
	}
	let runningGiven = isFinished(job)
	return (plan?.order || []).map((table) => {
		const row = done[table]
		if (row !== undefined) {
			return {
				table,
				status: 'done',
				records: row.created + row.updated,
				failed: row.refused + row.failed,
				files: row.files,
				filesTooLarge: row.filesTooLarge,
				filesNotWritten: row.filesSkipped - row.filesTooLarge,
			}
		}
		const status = runningGiven ? 'waiting' : 'running'
		runningGiven = true
		return { table, status, records: 0, failed: 0, files: 0, filesTooLarge: 0, filesNotWritten: 0 }
	}).concat(historyOutcomes(plan, job, runningGiven))
}

/**
 * The outcome of each history table: its rows become audit trail entries on the parent's records.
 *
 * @param {object|null} plan The plan.
 * @param {object|null} job The job.
 * @param {boolean} anyRunning Whether a table before it is still running.
 * @return {Array<object>} One row per history table
 */
function historyOutcomes(plan, job, anyRunning) {
	const schemas = plan?.proposal?.schemas || {}
	const written = {}
	for (const row of job?.report?.history || []) {
		written[row.table] = row
	}
	return Object.entries(plan?.history || {}).map(([table, entry]) => {
		const row = written[table]
		const historyOf = schemas[entry.parent]?.title || entry.parent
		if (row === undefined) {
			return { table, status: isFinished(job) || anyRunning ? 'waiting' : 'running', records: 0, failed: 0, files: 0, filesTooLarge: 0, filesNotWritten: 0, historyOf }
		}
		return { table, status: 'done', records: row.entries ?? 0, failed: row.skipped ?? 0, files: 0, filesTooLarge: 0, filesNotWritten: 0, historyOf }
	})
}

/**
 * The job's progress line: tables and rows done of their totals.
 *
 * @param {object} plan The plan
 * @param {object} job The bulk job
 * @return {{tablesDone: number, tablesTotal: number, rowsDone: number, rowsTotal: number}} The counts
 */
export function jobProgress(plan, job) {
	const tables = jobTables(plan, job)
	return {
		tablesDone: tables.filter((row) => row.status === 'done').length,
		tablesTotal: tables.length,
		rowsDone: job?.processed ?? 0,
		rowsTotal: job?.total ?? 0,
	}
}

/**
 * How many days after its end a base import can be rolled back (BaseImportRollback::DAYS).
 */
export const ROLLBACK_DAYS = 7

/**
 * Whether a finished base import can still be rolled back.
 *
 * @param {object} job The bulk job
 * @param {Date} now The moment to judge at
 * @return {boolean} True for a completed import, not rolled back, that finished less than ROLLBACK_DAYS ago
 */
export function canRollBack(job, now = new Date()) {
	const finishedAt = job?.report?.finishedAt
	if (job?.state !== 'completed' || job?.report?.rolledBack || typeof finishedAt !== 'string') {
		return false
	}
	const until = new Date(finishedAt).getTime() + ROLLBACK_DAYS * 24 * 60 * 60 * 1000
	return now.getTime() <= until
}

/**
 * The job states after which nothing changes any more.
 */
export const FINISHED_STATES = ['completed', 'failed', 'cancelled']

/**
 * The per-table outcome a job reports, in the order the tables ran.
 *
 * @param {object} job The bulk job as /api/bulk-jobs/{id} answers it
 * @return {Array<object>} One row per table and pass
 */
export function tableOutcomes(job) {
	return (job?.report?.tables || []).map((table) => ({
		table: table.table,
		pass: table.pass,
		created: table.created ?? 0,
		updated: table.updated ?? 0,
		skipped: table.skipped ?? 0,
		refused: table.refused ?? 0,
		failed: table.failed ?? 0,
		files: table.files ?? 0,
		filesSkipped: table.filesSkipped ?? 0,
		filesTooLarge: table.filesTooLarge ?? 0,
	}))
}

/**
 * A size in bytes as people read it: B, KB, MB or GB, one decimal from MB up.
 *
 * @param {number} bytes The size
 * @return {string} The size with its unit
 */
export function readableSize(bytes) {
	const units = ['B', 'KB', 'MB', 'GB']
	let size = Math.max(0, Number(bytes) || 0)
	let unit = 0
	while (size >= 1024 && unit < units.length - 1) {
		size = size / 1024
		unit++
	}
	const digits = unit >= 2 ? 1 : 0
	return size.toLocaleString(undefined, { minimumFractionDigits: digits, maximumFractionDigits: digits }) + ' ' + units[unit]
}

/**
 * Whether a job has stopped changing.
 *
 * @param {object} job The bulk job
 * @return {boolean} True when it finished, failed or was cancelled
 */
export function isFinished(job) {
	return FINISHED_STATES.includes(job?.state)
}

/**
 * How many record views a read base holds, over all its tables.
 *
 * @param {object|null} plan The plan /api/import-previews/base answers
 * @return {number} The count
 */
export function viewCount(plan) {
	return Object.values(plan?.views || {}).reduce((sum, names) => sum + (Array.isArray(names) ? names.length : 0), 0)
}

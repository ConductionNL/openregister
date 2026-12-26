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
	const context = { plan, schemas, links: linkColumnsByTable(plan, schemas) }
	const order = plan?.order || Object.keys(schemas)
	return [
		...order.map((table) => newTableRow(context, table)),
		...historyRows(plan, schemas),
	]
}

/**
 * The source table of each proposed schema, keyed by the schema's slug.
 *
 * @param {object} schemas The proposed schemas, keyed by source table
 * @return {object} The source table per schema slug
 */
function tableBySlug(schemas) {
	const tables = {}
	for (const [table, schema] of Object.entries(schemas)) {
		tables[schema.slug] = table
	}
	return tables
}

/**
 * The link fields of each source table: the columns that become a relation.
 *
 * @param {object|null} plan The plan
 * @param {object} schemas The proposed schemas, keyed by source table
 * @return {object} The link columns per source table
 */
function linkColumnsByTable(plan, schemas) {
	const tables = tableBySlug(schemas)
	const links = {}
	for (const relation of plan?.proposal?.relations || []) {
		const table = tables[relation.schema]
		if (table !== undefined) {
			links[table] = [
				...(links[table] || []),
				linkColumn(schemas[table], relation),
			]
		}
	}
	return links
}

/**
 * The source column a relation was read from, or the relation's property when no column maps to it.
 *
 * @param {object} schema The proposed schema of the table
 * @param {object} relation The proposed relation
 * @return {string} The column name
 */
function linkColumn(schema, relation) {
	const columns = schema.columns || {}
	return (
		Object.keys(columns).find((name) => columns[name] === relation.property)
		|| relation.property
	)
}

/**
 * The step 2 row of one table that becomes a new type.
 *
 * @param {{plan: object, schemas: object, links: object}} context The plan, its schemas and the link columns per table
 * @param {string} table The source table
 * @return {object} The row
 */
function newTableRow(context, table) {
	return {
		table,
		type: context.schemas[table]?.title || table,
		isNew: true,
		rows: context.plan?.tables?.[table] || 0,
		links: context.links[table] || [],
		attachments: attachmentsOf(context.plan, table),
	}
}

/**
 * The attachments a table holds: how many and their total size.
 *
 * @param {object|null} plan The plan
 * @param {string} table The source table
 * @return {{count: number, bytes: number}} The attachments
 */
function attachmentsOf(plan, table) {
	const attachments = plan?.attachments?.[table]
	return { count: attachments?.count || 0, bytes: attachments?.bytes || 0 }
}

/**
 * The step 2 rows of the history tables, which become the audit trail of their parent.
 *
 * @param {object|null} plan The plan
 * @param {object} schemas The proposed schemas, keyed by source table
 * @return {Array<object>} One row per history table
 */
function historyRows(plan, schemas) {
	return Object.entries(plan?.history || {}).map(([table, entry]) => ({
		table,
		type: '',
		isNew: false,
		rows: entry.rows || 0,
		links: [],
		attachments: { count: 0, bytes: 0 },
		historyOf: historyParent(schemas, entry),
	}))
}

/**
 * The type a history table's rows belong to: its parent's title, or the parent table.
 *
 * @param {object} schemas The proposed schemas, keyed by source table
 * @param {object} entry The history entry of the plan
 * @return {string} The parent
 */
function historyParent(schemas, entry) {
	return schemas[entry.parent]?.title || entry.parent
}

/**
 * The outcome of every table whose rows the job has written, keyed by table.
 *
 * @param {object} job The bulk job as /api/bulk-jobs/{id} answers it
 * @return {object} The `rows` outcome per table
 */
function rowOutcomesByTable(job) {
	const done = {}
	for (const row of tableOutcomes(job)) {
		if (row.pass === 'rows') {
			done[row.table] = row
		}
	}
	return done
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
	const done = rowOutcomesByTable(job)
	let runningGiven = isFinished(job)
	return (plan?.order || [])
		.map((table) => {
			if (done[table] !== undefined) {
				return doneTableRow(table, done[table])
			}
			const status = runningGiven ? 'waiting' : 'running'
			runningGiven = true
			return pendingRow(table, status)
		})
		.concat(
			historyOutcomes(plan, {
				job,
				pending: runningGiven ? 'waiting' : 'running',
			}),
		)
}

/**
 * The status row of a table the job has written.
 *
 * @param {string} table The source table
 * @param {object} row Its outcome, as tableOutcomes reads it
 * @return {object} The status row
 */
function doneTableRow(table, row) {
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

/**
 * The status row of a table the job has not written yet.
 *
 * @param {string} table The source table
 * @param {string} status `running` or `waiting`
 * @return {object} The status row
 */
function pendingRow(table, status) {
	return {
		table,
		status,
		records: 0,
		failed: 0,
		files: 0,
		filesTooLarge: 0,
		filesNotWritten: 0,
	}
}

/**
 * The outcome of each history table: its rows become audit trail entries on the parent's records.
 *
 * @param {object|null} plan The plan.
 * @param {{job: object|null, pending: string}} progress The job, and the status of a history table it has not written yet.
 * @return {Array<object>} One row per history table
 */
function historyOutcomes(plan, progress) {
	const schemas = plan?.proposal?.schemas || {}
	const written = {}
	for (const row of progress.job?.report?.history || []) {
		written[row.table] = row
	}
	return Object.entries(plan?.history || {}).map(([table, entry]) => {
		const row = written[table]
		const outcome =
			row === undefined
				? pendingRow(table, progress.pending)
				: {
						...pendingRow(table, 'done'),
						records: row.entries ?? 0,
						failed: row.skipped ?? 0,
					}
		return { ...outcome, historyOf: historyParent(schemas, entry) }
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
	if (
		job?.state !== 'completed'
		|| job?.report?.rolledBack
		|| typeof finishedAt !== 'string'
	) {
		return false
	}
	const until =
		new Date(finishedAt).getTime() + ROLLBACK_DAYS * 24 * 60 * 60 * 1000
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
	return (job?.report?.tables || []).map(tableOutcome)
}

/**
 * The counters of one table's outcome that default to zero, in the order the outcome lists them.
 */
const OUTCOME_COUNTS = [
	'created',
	'updated',
	'skipped',
	'refused',
	'failed',
	'files',
	'filesSkipped',
	'filesTooLarge',
]

/**
 * One table's outcome, every counter defaulting to zero.
 *
 * @param {object} table The table as the job report lists it
 * @return {object} The outcome
 */
function tableOutcome(table) {
	const outcome = { table: table.table, pass: table.pass }
	for (const count of OUTCOME_COUNTS) {
		outcome[count] = table[count] ?? 0
	}
	return outcome
}

/** The units a size is shown in, smallest first. */
const SIZE_UNITS = ['B', 'KB', 'MB', 'GB']

/**
 * A size in bytes scaled down to the largest unit that keeps it above one.
 *
 * @spec exclude Display formatting of the whole-base dialog.
 * @param {number} bytes The size
 * @return {{size: number, unit: number}} The scaled size and the index into SIZE_UNITS
 */
function scaleBytes(bytes) {
	let size = Math.max(0, Number(bytes) || 0)
	let unit = 0
	while (size >= 1024 && unit < SIZE_UNITS.length - 1) {
		size = size / 1024
		unit++
	}
	return { size, unit }
}

/**
 * A size in bytes as people read it: B, KB, MB or GB, one decimal from MB up.
 *
 * @param {number} bytes The size
 * @return {string} The size with its unit
 */
export function readableSize(bytes) {
	const { size, unit } = scaleBytes(bytes)
	const digits = unit >= 2 ? 1 : 0
	return (
		size.toLocaleString(undefined, {
			minimumFractionDigits: digits,
			maximumFractionDigits: digits,
		})
		+ ' '
		+ SIZE_UNITS[unit]
	)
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
	return Object.values(plan?.views || {}).reduce(
		(sum, names) => sum + (Array.isArray(names) ? names.length : 0),
		0,
	)
}

/**
 * The whole-base import: what the screen sends and how it reads the job.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-006
 */

/**
 * The products a whole base can come from, as the server names them.
 */
export const BASE_FORMATS = [
	{ id: 'baserow', label: 'Baserow' },
	{ id: 'airtable', label: 'Airtable' },
	{ id: 'nocodb', label: 'NocoDB' },
]

/**
 * The conflict policies, upsert first because it is the default.
 */
export const BASE_POLICIES = ['upsert', 'create-only', 'update-only', 'refuse-on-conflict']

/**
 * The job states after which nothing changes any more.
 */
export const FINISHED_STATES = ['completed', 'failed', 'cancelled']

/**
 * The editable copy of a plan's register and schema names.
 *
 * @param {object} plan The plan proposeBase answered
 * @return {{register: {title: string, slug: string}, schemas: Object<string, {title: string, slug: string}>}} The editable names
 */
export function editableNames(plan) {
	const schemas = {}
	for (const [table, schema] of Object.entries(plan?.proposal?.schemas || {})) {
		schemas[table] = { title: schema.title, slug: schema.slug }
	}
	return {
		register: {
			title: plan?.proposal?.register?.title || '',
			slug: plan?.proposal?.register?.slug || '',
		},
		schemas,
	}
}

/**
 * Only the names the administrator changed, as confirmBase takes them.
 *
 * @param {object} plan The plan proposeBase answered
 * @param {object} names The edited names
 * @return {object} The changes: `register` and `schemas` with only what differs
 */
export function proposalChanges(plan, names) {
	const original = editableNames(plan)
	const changes = {}
	const register = changed(original.register, names.register)
	if (register) {
		changes.register = register
	}
	for (const [table, schema] of Object.entries(names.schemas || {})) {
		const diff = changed(original.schemas[table] || {}, schema)
		if (diff) {
			changes.schemas = { ...(changes.schemas || {}), [table]: diff }
		}
	}
	return changes
}

/**
 * The title and slug fields that differ from the original, trimmed, or null.
 *
 * @param {object} original The proposed names
 * @param {object} edited The edited names
 * @return {object|null} The differing fields
 */
function changed(original, edited) {
	const diff = {}
	for (const key of ['title', 'slug']) {
		const value = String(edited?.[key] ?? '').trim()
		if (value !== '' && value !== original[key]) {
			diff[key] = value
		}
	}
	return Object.keys(diff).length > 0 ? diff : null
}

/**
 * The relations of a plan, one line each: `taken.project -> projecten`.
 *
 * @param {object} plan The plan
 * @return {Array<string>} The lines
 */
export function relationLines(plan) {
	return (plan?.proposal?.relations || []).map(
		(relation) => `${relation.schema}.${relation.property} → ${relation.target}`,
	)
}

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
	}))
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

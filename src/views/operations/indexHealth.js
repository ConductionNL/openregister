/**
 * The search index section of the operations console: which findings are the
 * index probes, the reindex request body, and a run's progress.
 *
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

/** The reindex job, as the run log names it. */
export const REINDEX_JOB = 'OCA\\OpenRegister\\BackgroundJob\\ReindexSelectionJob'

/**
 * The five index probes of a consistency answer (slugs starting `index-`).
 *
 * @param {object} answer The `GET /api/operations/consistency` answer
 * @return {Array<object>}
 * @spec openspec/changes/archive/2026-12-05-search-quality-operators-and-facets/tasks.md#8.4
 */
export function indexFindings(answer) {
	return (answer?.findings || []).filter((finding) =>
		String(finding.slug || '').startsWith('index-'),
	)
}

/**
 * The reindex body: a list of ids when the form names any, else a register
 * and schema. The server refuses a half or double selection with its reason.
 *
 * @param {object} form The form
 * @param {string} form.register The register id
 * @param {string} form.schema The schema id
 * @param {string} form.ids Object ids, separated by commas, spaces or lines
 * @return {object}
 * @spec openspec/changes/archive/2026-12-05-search-quality-operators-and-facets/tasks.md#8.4
 */
export function reindexBody({ register, schema, ids }) {
	const list = String(ids || '')
		.split(/[\s,]+/)
		.map((id) => id.trim())
		.filter((id) => id !== '')
	if (list.length > 0) {
		return { ids: list }
	}

	return {
		register: String(register || '').trim(),
		schema: String(schema || '').trim(),
	}
}

/**
 * A run's progress from its details, falling back to the total the start
 * answered while the job has not run yet.
 *
 * @param {object|null} details The run row's details
 * @param {object|null} started The start answer (`run`, `kind`, `total`)
 * @return {{processed: number, total: number, failed: number}}
 * @spec openspec/changes/archive/2026-12-05-search-quality-operators-and-facets/tasks.md#8.4
 */
export function runProgress(details, started) {
	return {
		processed: Number(details?.processed ?? 0),
		total: Number(details?.total ?? started?.total ?? 0),
		failed: Number(details?.failed ?? 0),
	}
}

/**
 * A repair plan in one line: the server's action and the rows it touches.
 *
 * @param {object|null} plan The `GET /api/operations/repair-plan` answer
 * @return {string}
 * @spec openspec/changes/archive/2026-12-05-search-quality-operators-and-facets/tasks.md#8.4
 */
export function planLine(plan) {
	if (!plan) {
		return ''
	}

	return `${plan.action || ''} (${Number(plan.count ?? 0)})`.trim()
}

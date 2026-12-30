/*!
 * The flow runs that changed an object, read from the object's own audit
 * trail rows (flow-object-attribution): every row a run wrote names the run,
 * the node and the step. A run that has since been pruned still has these
 * identifiers on the rows, so it is listed from them rather than looked up.
 *
 * @spec openspec/changes/archive/2026-11-30-flow-object-attribution/tasks.md#7-frontend
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

/**
 * A value when it is text, else the empty string.
 *
 * @param {unknown} value The value.
 * @return {string} The text.
 */
function textOf(value) {
	return typeof value === 'string' ? value : ''
}

/**
 * Record the node an audit row names at its step, unless the run already
 * changed the object in that node (the first step is kept). A row without a
 * step sorts last.
 *
 * @param {Map<string, number>} steps The run's nodes with their step.
 * @param {object} row The audit trail row.
 * @return {void}
 */
function addStep(steps, row) {
	const node = textOf(row.flowNode)
	if (node !== '' && !steps.has(node)) {
		steps.set(
			node,
			Number.isInteger(row.flowStep) ? row.flowStep : Number.MAX_SAFE_INTEGER,
		)
	}
}

/**
 * Count an audit row towards the run it names, if any.
 *
 * @param {Map<string, object>} runs The runs so far, by run id.
 * @param {object} row The audit trail row.
 * @return {void}
 */
function addRow(runs, row) {
	const run = textOf(row?.flowRun).trim()
	if (run === '') {
		return
	}
	const entry = runs.get(run) || { run, steps: new Map(), lastAt: '', changes: 0 }
	entry.changes += 1
	addStep(entry.steps, row)
	const created = textOf(row.created)
	if (created > entry.lastAt) {
		entry.lastAt = created
	}
	runs.set(run, entry)
}

/**
 * A run as it is listed: its nodes in step order.
 *
 * @param {{run: string, steps: Map<string, number>, lastAt: string, changes: number}} entry The counted run.
 * @return {{run: string, nodes: Array<string>, lastAt: string, changes: number}} The listed run.
 */
function listed({ run, steps, lastAt, changes }) {
	return {
		run,
		nodes: [...steps.entries()]
			.sort((a, b) => a[1] - b[1])
			.map(([node]) => node),
		lastAt,
		changes,
	}
}

/**
 * Sort order for runs: the one changed last first, ties kept in place.
 *
 * @param {{lastAt: string}} a A run.
 * @param {{lastAt: string}} b Another run.
 * @return {number} The comparison.
 */
function newestFirst(a, b) {
	if (a.lastAt === b.lastAt) {
		return 0
	}
	return a.lastAt < b.lastAt ? 1 : -1
}

/**
 * The runs among audit rows, newest first, each with the nodes it changed the
 * object in (in step order) and when it last did.
 *
 * @param {Array<object>|undefined} rows The audit trail rows.
 * @return {Array<{run: string, nodes: Array<string>, lastAt: string, changes: number}>} The runs.
 */
export function flowRunsOf(rows) {
	const runs = new Map()
	for (const row of Array.isArray(rows) ? rows : []) {
		addRow(runs, row)
	}
	return [...runs.values()].map(listed).sort(newestFirst)
}

/**
 * A listed run with what its own record says, or marked as no longer kept
 * when the run cannot be read (retention removed it).
 *
 * @param {{run: string, nodes: Array<string>, lastAt: string, changes: number}} entry The listed run.
 * @param {{record: object|null, flow: object|null}} read The run record and its flow record, each null when unreadable.
 * @return {object} The run with `kept`, `status` and `flowName`.
 * @spec openspec/changes/archive/2026-11-30-flow-object-attribution/tasks.md#7-frontend
 */
function described(entry, { record, flow }) {
	return {
		...entry,
		kept: record !== null,
		status: textOf(record?.status),
		flowName: textOf(flow?.name),
	}
}

/**
 * Describe the runs flowRunsOf() listed: each run's status and its flow's
 * name, read once per flow. A run whose record is gone stays listed, marked
 * as no longer kept.
 *
 * @param {Array<{run: string, nodes: Array<string>, lastAt: string, changes: number}>} runs The listed runs.
 * @param {{run: function(string): Promise<object|null>, flow: function(string): Promise<object|null>}} read Readers for a run and a flow; each answers null when unreadable.
 * @return {Promise<Array<object>>} The runs in the same order, described.
 * @spec openspec/changes/archive/2026-11-30-flow-object-attribution/tasks.md#7-frontend
 */
export function describeFlowRuns(runs, read) {
	const flows = new Map()
	const flowOf = (id) => {
		if (!flows.has(id)) {
			flows.set(id, read.flow(id))
		}
		return flows.get(id)
	}
	return Promise.all(runs.map(async (entry) => {
		const record = await read.run(entry.run)
		const flow = record?.flowId ? await flowOf(String(record.flowId)) : null
		return described(entry, { record: record || null, flow: flow || null })
	}))
}

/**
 * The first value that is set, as text.
 *
 * @param {...unknown} values Candidates, most preferred first.
 * @return {string} The value, or the empty string.
 * @spec openspec/changes/archive/2026-11-30-flow-object-attribution/tasks.md#7-frontend
 */
function firstSet(...values) {
	return String(values.find(Boolean) || '')
}

/**
 * Where an object lives, from a detail page's section context: its id,
 * register and schema, falling back on the object's own `@self`.
 *
 * @param {object|null} context The section context.
 * @return {{objectId: string, register: string, schema: string}} The address.
 * @spec openspec/changes/archive/2026-11-30-flow-object-attribution/tasks.md#7-frontend
 */
export function objectAddress(context) {
	const self = context?.object?.['@self'] || {}
	return {
		objectId: firstSet(context?.objectId, self.id),
		register: firstSet(context?.register, self.register),
		schema: firstSet(context?.schema, self.schema),
	}
}

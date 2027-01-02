/*!
 * What the flow overview and the run page derive from the flow and run
 * records: step order, the failed step, durations and run counts.
 *
 * Plain functions over API payloads, kept out of the two views so they are
 * tested without mounting a page. Nothing here fetches.
 *
 * @spec openspec/specs/flow-and-run-detail-pages/spec.md
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import { getCanonicalLocale, translate as t } from '@nextcloud/l10n'

/**
 * Statuses a run still advances from: what "running" means to a person.
 * Mirrors FlowRun::ACTIVE on the server.
 */
export const RUN_ACTIVE_STATUSES = [
	'queued',
	'running',
	'suspended',
	'awaiting_consent',
]

/**
 * Statuses the retry endpoint accepts. Mirrors FlowRun::TERMINAL.
 */
export const RUN_TERMINAL_STATUSES = [
	'completed',
	'stopped',
	'dead_letter',
	'failed',
]

/**
 * Statuses that count as a failure.
 */
export const RUN_FAILED_STATUSES = ['failed', 'dead_letter']

/**
 * The badge variant of each status that has one.
 */
const STATUS_VARIANTS = new Map([
	['completed', 'success'],
	['published', 'success'],
	['enabled', 'success'],
	['failed', 'error'],
	['dead_letter', 'error'],
	['suspended', 'warning'],
	['awaiting_consent', 'warning'],
	['draft', 'warning'],
	['queued', 'info'],
	['running', 'info'],
])

/**
 * The badge variant for a run or lifecycle status.
 *
 * @param {string} status The status.
 * @return {string} A CnStatusBadge variant.
 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
 */
export function statusVariant(status) {
	return STATUS_VARIANTS.get(status) || 'default'
}

/**
 * The words for each known status, translated when they are read.
 */
const STATUS_LABELS = new Map([
	['completed', () => t('openregister', 'Completed')],
	['failed', () => t('openregister', 'Failed')],
	['dead_letter', () => t('openregister', 'Gave up')],
	['stopped', () => t('openregister', 'Stopped')],
	['suspended', () => t('openregister', 'Waiting')],
	['awaiting_consent', () => t('openregister', 'Waiting for consent')],
	['queued', () => t('openregister', 'Queued')],
	['running', () => t('openregister', 'Running')],
	['published', () => t('openregister', 'Published')],
	['draft', () => t('openregister', 'Draft')],
	['deprecated', () => t('openregister', 'Deprecated')],
])

/**
 * The words for a run or lifecycle status.
 *
 * @param {string} status The status.
 * @return {string} The translated label, or the raw status when unknown.
 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
 */
export function statusLabel(status) {
	const label = STATUS_LABELS.get(status)
	return label ? label() : String(status || '')
}

/**
 * The sentence for each known trigger, translated when it is read.
 */
const TRIGGER_LABELS = new Map([
	['object.created', () => t('openregister', 'An object is created')],
	['object.updated', () => t('openregister', 'An object changes')],
	['object.deleted', () => t('openregister', 'An object is deleted')],
	['schedule', () => t('openregister', 'On a schedule')],
	['manual', () => t('openregister', 'Someone starts it')],
	['test', () => t('openregister', 'A test run')],
	['sub-flow', () => t('openregister', 'Started by another flow')],
	['retry', () => t('openregister', 'A retry of an earlier run')],
	['scheduled', () => t('openregister', 'On a schedule')],
	['object.transitioned', () => t('openregister', 'An object changes state')],
	['transition', () => t('openregister', 'An object changes state')],
	['created', () => t('openregister', 'An object is created')],
	['updated', () => t('openregister', 'An object changes')],
	['deleted', () => t('openregister', 'An object is deleted')],
])

/**
 * What starts a flow, or what started a run, in words.
 *
 * @param {string} trigger The flow or run `trigger`.
 * @return {string} The translated sentence, or the raw trigger when unknown.
 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-flow-has-an-overview-page-that-the-index-opens
 */
export function triggerLabel(trigger) {
	const label = TRIGGER_LABELS.get(trigger)
	return label ? label() : String(trigger || '')
}

/**
 * The node catalogue as a map from node type to its display name.
 *
 * @param {Array<object>} catalog Rows from `GET /api/flow/node-catalog`.
 * @return {Object<string, string>} Type to display name.
 */
export function catalogNames(catalog) {
	const names = {}
	for (const entry of Array.isArray(catalog) ? catalog : []) {
		if (entry?.id && entry?.displayName) {
			names[entry.id] = entry.displayName
		}
	}
	return names
}

/**
 * The label a person reads for one node.
 *
 * @param {object} node The flow node.
 * @param {Object<string, string>} names Type to display name.
 * @return {string} The label.
 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
 */
export function nodeLabel(node, names = {}) {
	return node?.label || node?.name || typeLabel(node, names)
}

/**
 * The label of a node that names none itself: its type's display name,
 * else its type, else its id.
 *
 * @param {object} node The flow node.
 * @param {Object<string, string>} names Type to display name.
 * @return {string} The label.
 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
 */
function typeLabel(node, names) {
	return names[node?.type] || node?.type || node?.id || ''
}

/**
 * The second line under a node: what it reads or writes, else its id.
 *
 * @param {object} node The flow node.
 * @return {string} `register › schema`, or the node id.
 */
export function nodeDetail(node) {
	const register = node?.config?.register
	const schema = node?.config?.schema
	if (register && schema) {
		return `${register} › ${schema}`
	}
	return node?.id || ''
}

/**
 * The nodes in graph order: start at the nodes nothing points at, then
 * follow the edges breadth first. Nodes the walk never reaches keep their
 * stored order at the end, so nothing silently disappears.
 *
 * @param {Array<object>} nodes The flow's nodes.
 * @param {Array<object>} edges The flow's edges (`from`/`to`, or `source`/`target`).
 * @return {Array<object>} The nodes, ordered.
 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
 */
export function orderedNodes(nodes, edges) {
	const list = Array.isArray(nodes) ? nodes.filter((node) => node?.id) : []
	const links = graphLinks(edges)
	const pointedAt = new Set(links.map((edge) => edge.to))
	const walked = breadthFirst(
		{ byId: new Map(list.map((node) => [node.id, node])), links },
		list.filter((node) => !pointedAt.has(node.id)).map((node) => node.id),
	)
	const seen = new Set(walked.map((node) => node.id))
	return [...walked, ...list.filter((node) => !seen.has(node.id))]
}

/**
 * The edges as `from`/`to` pairs, without the edges that miss an end.
 *
 * @param {Array<object>} edges The flow's edges (`from`/`to`, or `source`/`target`).
 * @return {Array<{from: string, to: string}>} The links.
 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
 */
function graphLinks(edges) {
	return (Array.isArray(edges) ? edges : [])
		.map((edge) => ({
			from: edge?.from ?? edge?.source,
			to: edge?.to ?? edge?.target,
		}))
		.filter((edge) => edge.from && edge.to)
}

/**
 * The nodes a breadth-first walk reaches from the start ids, each once.
 *
 * @param {{byId: Map<string, object>, links: Array<{from: string, to: string}>}} graph The nodes by id and the links.
 * @param {Array<string>} queue The start ids; the walk appends to it.
 * @return {Array<object>} The reached nodes, in walk order.
 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
 */
function breadthFirst(graph, queue) {
	const seen = new Set()
	const walked = []
	while (queue.length > 0) {
		const id = queue.shift()
		if (seen.has(id) || !graph.byId.has(id)) {
			continue
		}
		seen.add(id)
		walked.push(graph.byId.get(id))
		queue.push(...targetsOf(graph.links, id).filter((to) => !seen.has(to)))
	}
	return walked
}

/**
 * The ids the links lead to from one node, in link order.
 *
 * @param {Array<{from: string, to: string}>} links The links.
 * @param {string} id The node id.
 * @return {Array<string>} The target ids.
 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
 */
function targetsOf(links, id) {
	return links.filter((edge) => edge.from === id).map((edge) => edge.to)
}

/**
 * A run's log entries, or none when the run has no log.
 *
 * @param {object} run The run record.
 * @return {Array<object>} The log entries.
 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
 */
function runLog(run) {
	return Array.isArray(run?.log) ? run.log : []
}

/**
 * The summed durations of a run's recorded steps: the time spent working,
 * not the time between start and end.
 *
 * @param {object} run The run record.
 * @return {number|null} Milliseconds, or null when no step recorded one.
 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
 */
export function runStepTime(run) {
	let total = null
	for (const entry of runLog(run)) {
		if (typeof entry?.durationMs === 'number') {
			total = (total ?? 0) + entry.durationMs
		}
	}
	return total
}

/**
 * A run's duration: the wall-clock time from its start to its end for a
 * finished run, else the summed step durations.
 *
 * A parent run waits for its sub-runs, so the step sum alone said 4.8 s for a
 * run that took four minutes.
 *
 * @param {object} run The run record.
 * @return {number|null} Milliseconds, or null when neither is known.
 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-the-overview-summarises-the-run-history-it-loaded
 */
export function runDuration(run) {
	return wallClock(run) ?? runStepTime(run)
}

/**
 * A finished run's time from start to end.
 *
 * @param {object} run The run record.
 * @return {number|null} Milliseconds, or null for a run still going or without both times.
 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
 */
function wallClock(run) {
	if (!RUN_TERMINAL_STATUSES.includes(run?.status)) {
		return null
	}
	// NaN when either time is missing, which fails the comparison below.
	// A run finished before `finishedAt` existed falls back to its last update.
	const elapsed = Date.parse(run.finishedAt ?? run.updated) - Date.parse(run.created)
	return elapsed >= 0 ? elapsed : null
}

/**
 * The write outcomes the server counts, in the order a person reads them.
 * Mirrors FlowWriteOutcomes::ALL.
 */
const OUTCOME_LABELS = [
	['created', () => t('openregister', 'Created')],
	['updated', () => t('openregister', 'Updated')],
	['unchanged', () => t('openregister', 'Unchanged')],
	['kept', () => t('openregister', 'Kept')],
	['deleted', () => t('openregister', 'Deleted')],
	['skipped', () => t('openregister', 'Skipped')],
	['failed', () => t('openregister', 'Failed')],
]

/**
 * Outcome counts as labelled rows; a count of zero stays, so "wrote nothing"
 * reads as created 0, updated 0.
 *
 * @param {object} counts Outcome key to count.
 * @return {Array<{key: string, label: string, count: number}>} The rows.
 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
 */
function outcomeRows(counts) {
	return OUTCOME_LABELS.map(([key, label]) => ({
		key,
		label: label(),
		count: Number(counts?.[key] ?? 0),
	})).filter(
		(row) =>
			row.count > 0
			|| ['created', 'updated', 'unchanged', 'failed'].includes(row.key),
	)
}

/**
 * What a run's writes did: the totals of `summary.outcomes` and the same
 * counts per write step from `summary.steps`.
 *
 * @param {object} run The run record.
 * @return {{total: Array<object>, steps: Object<string, Array<object>>}|null} The outcomes, or null when the run wrote through no write step.
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-run-outcome-summary/spec.md#requirement-a-run-rolls-up-the-outcomes-of-its-steps-req-fesr-020
 */
export function runWriteOutcomes(run) {
	const summary = run?.summary
	const steps = Object(summary?.steps ?? {})
	if (!summary?.outcomes || Object.keys(steps).length === 0) {
		return null
	}
	const perStep = {}
	for (const [nodeId, step] of Object.entries(steps)) {
		perStep[nodeId] = outcomeRows(step?.outcomes)
	}
	return { total: outcomeRows(summary.outcomes), steps: perStep }
}

/**
 * The mean duration over the runs that recorded one.
 *
 * @param {Array<object>} runs The runs.
 * @return {number|null} Milliseconds, or null when none recorded a duration.
 */
export function averageDuration(runs) {
	const durations = (Array.isArray(runs) ? runs : [])
		.map(runDuration)
		.filter((ms) => ms !== null)
	if (durations.length === 0) {
		return null
	}
	return Math.round(durations.reduce((sum, ms) => sum + ms, 0) / durations.length)
}

/**
 * A duration in words a person reads at a glance.
 *
 * @param {number|null} ms Milliseconds.
 * @return {string} The duration, or an empty string for null.
 */
export function formatDuration(ms) {
	if (typeof ms !== 'number') {
		return ''
	}
	const locale = getCanonicalLocale()
	if (ms < 1000) {
		return unitFormat(locale, { unit: 'millisecond', digits: 0 }).format(ms)
	}
	if (ms < 60000) {
		return unitFormat(locale, { unit: 'second', digits: 1 }).format(ms / 1000)
	}
	const minutes = Math.floor(ms / 60000)
	const seconds = Math.round((ms % 60000) / 1000)
	return `${unitFormat(locale, { unit: 'minute', digits: 0 }).format(minutes)} ${unitFormat(locale, { unit: 'second', digits: 0 }).format(seconds)}`
}

/**
 * A short unit formatter. The browser localises the unit, so a duration
 * needs no catalogue key per language.
 *
 * @param {string} locale The BCP 47 locale.
 * @param {{unit: string, digits: number}} shape An Intl unit identifier and the most fraction digits to show.
 * @return {Intl.NumberFormat} The formatter.
 */
function unitFormat(locale, shape) {
	return new Intl.NumberFormat(locale, {
		style: 'unit',
		unit: shape.unit,
		unitDisplay: 'short',
		maximumFractionDigits: shape.digits,
	})
}

/**
 * The status a run reads as: how it ended, which for a clean End is
 * `completed` although the engine stored `stopped`.
 *
 * @param {object} run The run.
 * @return {string} The status to show.
 * @spec openspec/specs/flow-engine/spec.md#requirement-a-run-says-how-it-ended
 */
export function shownStatus(run) {
	return run?.outcome || run?.status || ''
}

/**
 * How many of the runs ended which way.
 *
 * @param {Array<object>} runs The runs.
 * @return {{total: number, completed: number, failed: number, stopped: number, active: number}} The counts.
 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-the-overview-summarises-the-run-history-it-loaded
 */
export function runCounts(runs) {
	const counts = { total: 0, completed: 0, failed: 0, stopped: 0, active: 0 }
	for (const run of Array.isArray(runs) ? runs : []) {
		counts.total++
		const outcome = runOutcome(shownStatus(run))
		if (outcome) {
			counts[outcome]++
		}
	}
	return counts
}

/**
 * The count a run status adds to.
 *
 * @param {string} status The run status.
 * @return {string|null} completed, failed, stopped or active; null for none.
 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-the-overview-summarises-the-run-history-it-loaded
 */
function runOutcome(status) {
	if (status === 'completed') {
		return 'completed'
	}
	if (RUN_FAILED_STATUSES.includes(status)) {
		return 'failed'
	}
	if (status === 'stopped') {
		return 'stopped'
	}
	return RUN_ACTIVE_STATUSES.includes(status) ? 'active' : null
}

// The run statuses each runs-table filter keeps. A filter not listed keeps
// every run.
const RUN_FILTERS = new Map([
	['failed', (status) => RUN_FAILED_STATUSES.includes(status)],
	['completed', (status) => status === 'completed'],
	['running', (status) => RUN_ACTIVE_STATUSES.includes(status)],
])

/**
 * Whether a run matches a runs-table filter.
 *
 * @param {object} run The run.
 * @param {string} filter One of all, failed, completed, running.
 * @return {boolean} True when the run belongs in the filtered list.
 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-the-overview-summarises-the-run-history-it-loaded
 */
export function matchesRunFilter(run, filter) {
	const matches = RUN_FILTERS.get(filter)
	return matches ? matches(shownStatus(run)) : true
}

/**
 * The step a failed run stopped at.
 *
 * Reads the LAST failed log entry: a run that loops can fail a node it
 * passed before, and the last failure is the one that ended it. The
 * position is the node's place in the flow's graph order when the node is
 * known, so it matches the steps a person sees on the overview.
 *
 * @param {object} run The run record.
 * @param {{ordered?: Array<object>, names?: Object<string, string>}} flow The flow's nodes in graph order and the type to display name map.
 * @return {{nodeId: string, position: number|null, label: string, error: string}|null} The failed step, or null.
 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
 */
export function failedStep(run, flow = {}) {
	const entry = [...runLog(run)]
		.reverse()
		.find((candidate) => candidate?.status === 'failed')
	return entry ? failedStepOf(entry, { run, ...flowShape(flow) }) : null
}

/**
 * A flow description with its defaults filled in.
 *
 * @param {{ordered?: Array<object>, names?: Object<string, string>}} flow The flow's nodes in graph order and the type names.
 * @return {{ordered: Array<object>, names: Object<string, string>}} The same, never missing a field.
 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
 */
function flowShape(flow) {
	return { ordered: flow?.ordered ?? [], names: flow?.names ?? {} }
}

/**
 * The failed step one failed log entry names.
 *
 * @param {object} entry The failed log entry.
 * @param {{run: object, ordered: Array<object>, names: Object<string, string>}} context The run, its nodes in graph order and the type names.
 * @return {{nodeId: string, position: number|null, label: string, error: string}} The failed step.
 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
 */
function failedStepOf(entry, context) {
	const index = context.ordered.findIndex((node) => node.id === entry.transition)
	return {
		nodeId: entry.transition || '',
		position: index >= 0 ? index + 1 : null,
		label: nodeLabel(nodeFor(entry, context.ordered), context.names),
		error: entry.error || context.run?.error || '',
	}
}

/**
 * The node a log entry belongs to, or a stand-in made from the entry when
 * the flow no longer has it.
 *
 * @param {object} entry The log entry.
 * @param {Array<object>} ordered The flow's nodes in graph order.
 * @return {object} The node.
 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
 */
function nodeFor(entry, ordered) {
	return (
		ordered.find((node) => node.id === entry.transition) || {
			id: entry.transition,
			type: entry.type,
		}
	)
}

/**
 * The named fields of a log entry, null where the entry has none.
 *
 * @param {object} entry The log entry.
 * @param {Array<string>} keys The field names.
 * @return {object} The fields, in the order given.
 */
function entryFields(entry, keys) {
	return Object.fromEntries(keys.map((key) => [key, entry[key] ?? null]))
}

/**
 * The time a node took so far: the earlier total plus this entry's, or the
 * earlier total when this entry names no number.
 *
 * @param {object} entry The log entry.
 * @param {object|undefined} previous The node's row so far.
 * @return {number|null} Milliseconds, or null when no entry named any.
 */
function summedDuration(entry, previous) {
	if (typeof entry.durationMs === 'number') {
		return (previous?.durationMs ?? 0) + entry.durationMs
	}
	return previous?.durationMs ?? null
}

/**
 * The row of a node after one more of its log entries.
 *
 * @param {object} entry The log entry.
 * @param {{nodeId: string, label: string, previous: object|undefined}} step The node, its label and its row so far.
 * @return {object} The row.
 */
function loggedStepRow(entry, step) {
	return {
		nodeId: step.nodeId,
		label: step.label,
		status: stepStatus(entry),
		times: (step.previous?.times ?? 0) + 1,
		...entryFields(entry, ['itemsIn', 'itemsOut']),
		durationMs: summedDuration(entry, step.previous),
		...entryFields(entry, ['input', 'output']),
		error: entry.error || entry.reason || '',
		reached: true,
	}
}

/**
 * The status a step row shows: an End step that stopped the run finished it,
 * a stop from an oversight check did not.
 *
 * @param {object} entry The log entry.
 * @return {string} The status.
 * @spec openspec/specs/flow-engine/spec.md#requirement-a-run-says-how-it-ended
 */
function stepStatus(entry) {
	return entry.status === 'stopped' && !entry.checkId
		? 'completed'
		: entry.status || ''
}

/**
 * The row of a node the run never logged.
 *
 * @param {string} nodeId The node id.
 * @param {string} label The node label.
 * @return {object} The row.
 */
function unreachedStepRow(nodeId, label) {
	return {
		nodeId,
		label,
		status: '',
		times: 0,
		itemsIn: null,
		itemsOut: null,
		durationMs: null,
		input: null,
		output: null,
		error: '',
		reached: false,
	}
}

/**
 * The run's steps, one row per node.
 *
 * The log can hold the same node many times (a loop, or a run that woke
 * and parked again on every worker pass), so rows merge per node: the
 * LAST entry wins, and `times` counts the entries. Nodes the run never
 * logged follow in graph order as not reached.
 *
 * @param {object} run The run record.
 * @param {{ordered?: Array<object>, names?: Object<string, string>}} flow The flow's nodes in graph order and the type to display name map.
 * @return {Array<object>} Rows: nodeId, label, status, times, itemsIn, itemsOut, durationMs, input, output, error, reached.
 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
 */
export function stepRows(run, flow = {}) {
	const { ordered, names } = flowShape(flow)
	const rows = loggedStepRows(run, { ordered, names })
	const unreached = ordered
		.filter((node) => !rows.has(node.id))
		.map((node) => unreachedStepRow(node.id, nodeLabel(node, names)))
	return [...rows.values(), ...unreached]
}

/**
 * The rows of the nodes the run logged, by node id, the last entry winning.
 *
 * @param {object} run The run record.
 * @param {{ordered: Array<object>, names: Object<string, string>}} flow The flow's nodes in graph order and the type names.
 * @return {Map<string, object>} The rows, in first-logged order.
 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
 */
function loggedStepRows(run, flow) {
	const rows = new Map()
	for (const entry of runLog(run).filter((logged) => logged?.transition)) {
		const nodeId = entry.transition
		rows.set(
			nodeId,
			loggedStepRow(entry, {
				nodeId,
				label: nodeLabel(nodeFor(entry, flow.ordered), flow.names),
				previous: rows.get(nodeId),
			}),
		)
	}
	return rows
}

/**
 * A short form of a uuid for a table cell.
 *
 * @param {string|null} uuid The uuid.
 * @return {string} The first eight characters, or an empty string.
 */
export function shortUuid(uuid) {
	return uuid ? String(uuid).slice(0, 8) : ''
}

/**
 * A timestamp in the viewer's locale.
 *
 * @param {string|null} iso An ISO 8601 timestamp.
 * @return {string} The date and time, or an empty string.
 */
export function formatDateTime(iso) {
	if (!iso) {
		return ''
	}
	const date = new Date(iso)
	if (Number.isNaN(date.getTime())) {
		return String(iso)
	}
	return date.toLocaleString(getCanonicalLocale(), {
		dateStyle: 'medium',
		timeStyle: 'medium',
	})
}

/**
 * A run's touched objects split into what it changed and what it only read:
 * an audit row with the action `read` is not a change.
 *
 * @param {Array<{node: string, objects: Array<object>}>} groups The touched-objects answer, per node.
 * @return {{changed: Array<{node: string, objects: Array<object>}>, read: Array<object>}} The changed groups (nodes that only read are dropped) and the reads.
 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
 */
export function splitReads(groups) {
	const changed = []
	const read = []
	for (const group of Array.isArray(groups) ? groups : []) {
		const objects = Array.isArray(group?.objects) ? group.objects : []
		const writes = objects.filter((object) => object?.action !== 'read')
		read.push(...objects.filter((object) => object?.action === 'read'))
		if (writes.length > 0) {
			changed.push({ ...group, objects: writes })
		}
	}
	return { changed, read }
}

/**
 * Where an object lives, by name: "Register › Schema", falling back to the
 * id for a register or schema whose name could not be read.
 *
 * @param {{register: (string|number), schema: (string|number)}} object The object row.
 * @param {{registers: Object<string, string>, schemas: Object<string, string>}} names Id to name.
 * @return {string} The place, or "" when the row names neither.
 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
 */
export function placeLabel(object, names = {}) {
	return [
		nameOf(names.registers, object?.register),
		nameOf(names.schemas, object?.schema),
	]
		.filter(Boolean)
		.join(' › ')
}

/**
 * The name an id maps to, or the id itself.
 *
 * @param {Object<string, string>|undefined} names Id to name.
 * @param {string|number|null|undefined} id The id.
 * @return {string} The name, the id, or "" without an id.
 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
 */
function nameOf(names, id) {
	if (id === undefined || id === null || id === '') {
		return ''
	}
	return names?.[String(id)] || String(id)
}

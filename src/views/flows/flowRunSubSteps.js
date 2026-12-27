/**
 * The sub-steps a run's steps recorded, per step, for the run page.
 *
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

/**
 * The sub-steps of every step in a run log, by node id. A step that ran more
 * than once (in a loop, on several streams) shows the sub-steps of every run,
 * in log order, and the counts of what was left out are added up.
 *
 * @param {object} run The run record.
 * @return {Map<string, {substeps: Array<object>, omitted: {count: number, failed: number}|null}>} The sub-steps by node id.
 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-run-substeps/spec.md#requirement-the-run-page-shows-sub-steps-as-nested-rows-req-frsp-006
 */
export function subStepsByNode(run) {
	const byNode = new Map()
	const log = Array.isArray(run?.log) ? run.log : []
	for (const entry of log.filter(subStepReport)) {
		const report = entry.report
		const known = byNode.get(entry.transition) ?? { substeps: [], omitted: null }
		byNode.set(entry.transition, {
			substeps: [...known.substeps, ...report.substeps],
			omitted: addOmitted(known.omitted, report.substepsOmitted),
		})
	}
	return byNode
}

/**
 * The report of a log entry that recorded sub-steps, or null.
 *
 * @param {object} entry The log entry.
 * @return {object|null} The report.
 */
function subStepReport(entry) {
	const report = entry?.report
	if (!entry?.transition || !Array.isArray(report?.substeps)) {
		return null
	}
	return report
}

/**
 * Two omitted counts added up; null when neither left anything out.
 *
 * @param {{count: number, failed: number}|null} left One count.
 * @param {{count: number, failed: number}|undefined} right The other.
 * @return {{count: number, failed: number}|null} The sum.
 */
function addOmitted(left, right) {
	if (!right?.count) {
		return left
	}
	return {
		count: (left?.count ?? 0) + right.count,
		failed: (left?.failed ?? 0) + (right.failed ?? 0),
	}
}

/**
 * Whether a sub-step, or any sub-step under it, failed.
 *
 * @param {Array<object>} substeps The sub-steps.
 * @return {boolean} True when one failed.
 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-run-substeps/spec.md#requirement-the-run-page-shows-sub-steps-as-nested-rows-req-frsp-006
 */
export function anySubStepFailed(substeps) {
	return (substeps ?? []).some(
		(substep) =>
			substep?.status === 'failed'
			|| anySubStepFailed(substep?.substeps)
			|| (substep?.substepsOmitted?.failed ?? 0) > 0,
	)
}

/**
 * The counts of a sub-step as "name: value" texts.
 *
 * @param {object} substep The sub-step.
 * @return {Array<string>} The texts, in recorded order.
 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-run-substeps/spec.md#requirement-the-run-page-shows-sub-steps-as-nested-rows-req-frsp-006
 */
export function subStepCounts(substep) {
	const counts = substep?.counts
	if (!counts || typeof counts !== 'object') {
		return []
	}
	return Object.entries(counts).map(([name, value]) => `${name}: ${value}`)
}

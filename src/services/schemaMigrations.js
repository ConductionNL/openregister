/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A schema's migration runs: list them, preview a plan, run it and roll a run back.
 *
 * @spec openspec/changes/archive/2026-12-05-modelling-rename-without-loss/tasks.md#3.1
 */

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

const BASE = '/apps/openregister/api/v1/schemas/{id}'

/**
 * Read `GET /api/schemas/{id}/runs`, newest first.
 *
 * @param {number} id The schema id.
 * @return {Promise<Array<object>>} The runs.
 */
export async function fetchSchemaRuns(id) {
	const { data } = await axios.get(generateUrl(`${BASE}/runs`, { id }))
	const runs = Array.isArray(data?.results) ? data.results : []

	return [...runs].sort((a, b) => (b.id ?? 0) - (a.id ?? 0))
}

/**
 * Preview a plan: `POST /api/schemas/{id}/migrations/preview`.
 *
 * @param {number} id The schema id.
 * @param {Array<object>} plan The transform chain.
 * @return {Promise<{results: Array<object>, warnings: Array<object>}>} The sample and what still names the old name.
 */
export async function previewSchemaMigration(id, plan) {
	const { data } = await axios.post(
		generateUrl(`${BASE}/migrations/preview`, { id }),
		{ plan },
	)

	return {
		results: Array.isArray(data?.results) ? data.results : [],
		warnings: Array.isArray(data?.warnings) ? data.warnings : [],
	}
}

/**
 * Run a plan: `POST /api/schemas/{id}/migrations`.
 *
 * @param {number} id The schema id.
 * @param {Array<object>} plan The transform chain.
 * @return {Promise<object>} The created run.
 */
export async function runSchemaMigration(id, plan) {
	const { data } = await axios.post(generateUrl(`${BASE}/migrations`, { id }), {
		plan,
	})

	return data
}

/**
 * Roll a run back: `POST /api/schemas/{id}/runs/{run}/rollback`.
 *
 * @param {number} id The schema id.
 * @param {number} run The run id.
 * @return {Promise<object>} The rolled-back run.
 */
export async function rollbackSchemaRun(id, run) {
	const { data } = await axios.post(
		generateUrl(`${BASE}/runs/{run}/rollback`, { id, run }),
	)

	return data
}

/**
 * The plan for one rename.
 *
 * @param {string} kind `field` or `schema`.
 * @param {string} from The current name.
 * @param {string} to The new name.
 * @return {Array<object>} A one-step plan.
 */
export function renamePlan(kind, from, to) {
	return [
		{
			op: kind === 'schema' ? 'renameSchema' : 'rename',
			from: from.trim(),
			to: to.trim(),
		},
	]
}

/**
 * How many records a preview says change.
 *
 * A record-type rename answers one entry carrying the object count; a field
 * rename answers before/after pairs, and a pair whose data did not change does
 * not count.
 *
 * @param {Array<object>} results The preview results.
 * @return {number} The count.
 */
export function affectedCount(results) {
	if (results.length === 1 && results[0]?.op === 'renameSchema') {
		return Number(results[0].objects) || 0
	}

	return results.filter((pair) =>
		typeof pair?.changed === 'boolean'
			? pair.changed
			: JSON.stringify(pair?.before) !== JSON.stringify(pair?.after),
	).length
}

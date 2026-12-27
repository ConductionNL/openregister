/**
 * Portable flows: export flows as a document, preview an import and import it,
 * through `/api/flows/export`, `/api/flows/import/preview` and `/api/flows/import`.
 *
 * The helpers that decide what the import dialog shows are pure, so they are
 * tested without a server.
 *
 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md
 */
import axios from '@nextcloud/axios'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'

/**
 * The export document of the given flows.
 *
 * @param {Array<string>} ids The flow uuids.
 * @return {Promise<object>} The document.
 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md
 */
export async function exportFlows(ids) {
	const response = await axios.get(
		generateUrl('/apps/openregister/api/flows/export'),
		{
			params: { ids: ids.join(',') },
		},
	)
	return response.data
}

/**
 * What an import of the document would do, writing nothing.
 *
 * @param {object|Array} document The export document, or a list of flows.
 * @return {Promise<{flows: Array<object>, summary: object}>} The report.
 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md
 */
export async function previewFlowImport(document) {
	const response = await axios.post(
		generateUrl('/apps/openregister/api/flows/import/preview'),
		{ document },
	)
	return response.data
}

/**
 * Import the document.
 *
 * @param {object|Array} document The export document, or a list of flows.
 * @return {Promise<{flows: Array<object>, summary: object}>} The report.
 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md
 */
export async function importFlows(document) {
	const response = await axios.post(
		generateUrl('/apps/openregister/api/flows/import'),
		{ document },
	)
	return response.data
}

/**
 * Offer a document to the browser as a JSON file.
 *
 * @param {object} document The document.
 * @param {string} filename The file name.
 * @return {void}
 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md
 */
export function downloadJson(document, filename) {
	const blob = new Blob([JSON.stringify(document, null, 2)], {
		type: 'application/json',
	})
	const url = URL.createObjectURL(blob)
	const link = window.document.createElement('a')
	link.href = url
	link.download = filename
	link.click()
	URL.revokeObjectURL(url)
}

/**
 * The file name of an export of a number of flows.
 *
 * @param {number} count The number of flows.
 * @param {Date} [now] The moment of the export.
 * @return {string} The file name.
 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md
 */
export function exportFilename(count, now = new Date()) {
	const day = now.toISOString().slice(0, 10)
	return count === 1 ? `flow-${day}.json` : `flows-${count}-${day}.json`
}

/**
 * What the import does with one flow, in words.
 *
 * @param {object} flow One entry of the preview or import report.
 * @return {string} The label.
 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md
 */
export function actionLabel(flow) {
	switch (flow.action) {
		case 'create':
			return t('openregister', 'New')
		case 'update':
			return t('openregister', 'Changed')
		case 'unchanged':
			return t('openregister', 'Unchanged')
		default:
			return t('openregister', 'Failed')
	}
}

/**
 * Which version the import leaves the flow on, in words.
 *
 * @param {object} flow One entry of the preview or import report.
 * @return {string} The outcome.
 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md
 */
export function versionOutcome(flow) {
	if (flow.action === 'failed') {
		return flow.message || ''
	}
	if (flow.action === 'create') {
		return t(
			'openregister',
			'Created as a disabled draft. Publish it to use it.',
		)
	}
	return draftOutcome(flow)
}

/**
 * Which version an import leaves a matched flow on, in words.
 *
 * @param {object} flow One entry of the preview or import report, not created and not failed.
 * @return {string} The outcome, empty when nothing changes.
 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md
 */
function draftOutcome(flow) {
	if (flow.draft === 'new') {
		return newDraftOutcome(flow)
	}
	if (flow.draft === 'existing') {
		return t('openregister', 'Updates draft version {version}.', {
			version: flow.draftVersion,
		})
	}
	return flow.action === 'update'
		? t('openregister', 'Details updated. The version stays the same.')
		: ''
}

/**
 * The outcome for a matched flow that gets a new draft version.
 *
 * @param {object} flow One entry of the preview or import report with a new draft.
 * @return {string} The outcome.
 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md
 */
function newDraftOutcome(flow) {
	return t(
		'openregister',
		'New draft version {version}. The published version keeps running until you publish the draft.',
		{ version: flow.draftVersion },
	)
}

/**
 * Whether an import of the previewed document would write anything.
 *
 * @param {{summary: object}|null} report The preview report.
 * @return {boolean}
 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md
 */
export function hasWork(report) {
	return Boolean(
		report && (report.summary?.create ?? 0) + (report.summary?.update ?? 0) > 0,
	)
}

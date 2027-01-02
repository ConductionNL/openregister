/*!
 * The template helpers the flow overview and the run page both expose, and
 * the version label they both show.
 *
 * Spread `flowPageHelpers` into a view's `methods` so its template can call
 * the formatters from flowDetail.js by name.
 *
 * @spec openspec/specs/flow-and-run-detail-pages/spec.md
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import {
	formatDateTime,
	formatDuration,
	shortUuid,
	shownStatus,
	statusLabel,
	statusVariant,
	triggerLabel,
} from './flowDetail.js'

export const flowPageHelpers = {
	formatDateTime,
	formatDuration,
	shortUuid,
	shownStatus,
	statusLabel,
	statusVariant,
	triggerLabel,
}

/**
 * The semantic version a run executed, read from the flow's version list.
 *
 * @param {Array<{version: number, semver: ?string}>} versions The flow's versions.
 * @param {number|null|undefined} version The run's numeric flow version.
 * @return {string} "v1.0.0", "v1" when the version is not listed, or "" without a version.
 * @spec openspec/specs/flow-and-run-detail-pages/spec.md#requirement-a-run-has-its-own-page
 */
export function flowVersionLabel(versions, version) {
	if (version === null || version === undefined) {
		return ''
	}
	const match = versions.find((row) => row.version === version)
	return 'v' + (match?.semver || version)
}

/**
 * The lifecycle status of the version a run is pinned to, when that version
 * no longer backs new runs.
 *
 * A run keeps running on the version it was queued on. When that version has
 * since been deprecated (or the run was a test of a draft), the run page marks
 * it, so "why does this run differ from the flow I am looking at" is
 * answerable without reading the database.
 *
 * @param {Array<{version: number, status: ?string}>} versions The flow's versions.
 * @param {number|null|undefined} version The run's numeric flow version.
 * @return {string} "deprecated" or "draft"; "" when the version is published or unknown.
 * @spec openspec/specs/flow-definition-versioning/spec.md#requirement-the-editor-states-which-version-it-is-showing-and-why-it-is-read-only
 */
export function flowVersionRetiredStatus(versions, version) {
	if (version === null || version === undefined) {
		return ''
	}
	return retiredStatusOf(versions.find((row) => row.version === version))
}

/**
 * The status of a version row when it no longer backs new runs.
 *
 * @param {{status: ?string}|undefined} row The version row, if known.
 * @return {string} Its status; "" when published, unknown or without one.
 */
function retiredStatusOf(row) {
	if (!row || !row.status || row.status === 'published') {
		return ''
	}
	return row.status
}

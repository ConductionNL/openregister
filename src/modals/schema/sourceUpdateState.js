/**
 * The logic of the "Update from source" dialog, kept out of the component:
 * the diff as table rows, when "Apply" is allowed, and the conflicts the
 * request confirms.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
 */

/** The diff buckets in the order the table lists them. */
export const DIFF_BUCKETS = [
	'conflicts',
	'removed',
	'changed',
	'added',
	'keptLocal',
	'excluded',
]

/**
 * The property a breaking change names.
 *
 * @param {object} change A breaking change from the classifier.
 * @return {string} The property name, or an empty string.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
 */
export function breakingProperty(change) {
	const name =
		change?.property ?? change?.field ?? change?.name ?? change?.path ?? ''
	return String(name)
		.replace(/^properties\./, '')
		.split('.')[0]
}

/**
 * The diff as one row per property and change, breaking rows marked.
 *
 * @param {object|null} preview The answer of the reimport preview or the source check.
 * @return {Array<{property: string, change: string, breaking: boolean}>} The rows.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
 */
export function diffRows(preview) {
	const breaking = new Set((preview?.breaking || []).map(breakingProperty))
	const rows = []
	for (const change of DIFF_BUCKETS) {
		for (const property of preview?.diff?.[change] || []) {
			rows.push({
				property: String(property),
				change,
				breaking: breaking.has(String(property)),
			})
		}
	}
	return rows
}

/**
 * Whether the update may be applied: every conflict decided and taken from
 * upstream (the server cannot keep a local version yet), and a breaking
 * update acknowledged. A relink may be applied without a change, since it
 * still binds the schema to the new reference.
 *
 * @param {object|null} preview The reimport preview.
 * @param {Object<string, string>} decisions Property to `local` or `upstream`.
 * @param {boolean} acknowledged Whether the breaking update is acknowledged.
 * @param {boolean} relinking Whether the update relinks to a new reference.
 * @return {boolean} True when "Apply" is allowed.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
 */
export function canApplyUpdate(preview, decisions, acknowledged, relinking = false) {
	if (!preview || (!relinking && diffRows(preview).length === 0)) {
		return false
	}
	const conflicts = preview.diff?.conflicts || []
	if (conflicts.some((property) => decisions?.[property] !== 'upstream')) {
		return false
	}
	return preview.classification !== 'breaking' || acknowledged === true
}

/**
 * The conflicting properties the user takes from upstream.
 *
 * @param {Object<string, string>} decisions Property to `local` or `upstream`.
 * @return {string[]} The names to send as `resolvedConflicts`.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
 */
export function resolvedConflicts(decisions) {
	return Object.entries(decisions || {})
		.filter(([, decision]) => decision === 'upstream')
		.map(([property]) => property)
}

/**
 * The state of an imported schema's source, for the Source panel.
 *
 * @param {object} importSource The schema's `configuration.importSource`.
 * @return {string} `none`, `not-found`, `update-available`, `error`, `up-to-date` or `unchecked`.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
 */
export function sourceState(importSource) {
	if (!importSource || !importSource.provider) {
		return 'none'
	}
	const check = importSource.lastCheck || {}
	if (check.error === 'reference_not_found') {
		return 'not-found'
	}
	if (check.updateAvailable === true) {
		return 'update-available'
	}
	if (check.error) {
		return 'error'
	}
	return check.at ? 'up-to-date' : 'unchecked'
}

/**
 * What the Source panel hands the wizard to relink a schema: the schema and
 * its provider, so the wizard opens at "Find" for that provider.
 *
 * @param {object} schema The schema, with its configuration.
 * @return {object|null} `{ id, provider }`, or null without a provider.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
 */
export function relinkTarget(schema) {
	const provider = schema?.configuration?.importSource?.provider
	if (!provider || schema.id === undefined || schema.id === null) {
		return null
	}
	return { id: schema.id, provider }
}

/**
 * The extra reimport body for a relink: the new reference, or nothing.
 *
 * @param {string|null} relink The reference picked in the wizard.
 * @return {object} `{ relink }` or an empty object.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
 */
export function relinkBody(relink) {
	return relink ? { relink: String(relink) } : {}
}

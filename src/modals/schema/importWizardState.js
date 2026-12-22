/**
 * The step logic of the schema import wizard, kept out of the component so it
 * can be tested without mounting: which step may move on, which properties
 * are included, the reference plan and the payload the import route reads.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
 */
import {
	decisionComplete,
	planKey,
	suggestedDecision,
} from '../../store/modules/schemaImport.js'

/** The five steps of design.md section 10. */
export const WIZARD_STEPS = ['provider', 'find', 'preview', 'target', 'result']

/** The pseudo provider id of the "Own file" card. */
export const UPLOAD_SOURCE = 'upload'

/**
 * Whether the wizard may leave the given step.
 *
 * @param {string} step The step id.
 * @param {object} state The wizard state.
 * @return {boolean} True when "Next" (or "Import" on the target step) is allowed.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
 */
export function canLeaveStep(step, state) {
	switch (step) {
		case 'provider':
			return Boolean(state.providerId)
		case 'find':
			if (state.providerId === UPLOAD_SOURCE) {
				return (
					typeof state.uploadContent === 'string'
					&& state.uploadContent.trim() !== ''
				)
			}
			return Boolean(state.reference)
		case 'preview':
			return (
				Boolean(state.preview)
				&& includedProperties(state.include).length > 0
				&& undecidedReferences(state.preview?.references, state.plan).length
					=== 0
			)
		case 'target':
			return (
				typeof state.slug === 'string'
				&& /^[a-z0-9][a-z0-9-]*$/.test(state.slug)
				&& !state.slugCollides
			)
		default:
			return false
	}
}

/**
 * The include map a preview starts with: every mapped property on.
 *
 * @param {object|null} preview The preview.
 * @return {Object<string, boolean>} Property name to included.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
 */
export function initialInclude(preview) {
	return Object.fromEntries(
		Object.keys(preview?.properties || {}).map((name) => [name, true]),
	)
}

/**
 * The names of the included properties, in preview order.
 *
 * @param {Object<string, boolean>} include The include map.
 * @return {string[]} The included names.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
 */
export function includedProperties(include) {
	return Object.entries(include || {})
		.filter(([, on]) => on === true)
		.map(([name]) => name)
}

/**
 * The plan a preview starts with: every reference on its suggestion.
 *
 * @param {Array} references The preview's reference list.
 * @return {Object<string, object>} Plan key to decision.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
 */
export function initialPlan(references) {
	return Object.fromEntries(
		(references || []).map((reference) => [
			planKey(reference),
			suggestedDecision(reference),
		]),
	)
}

/**
 * The references the plan does not decide yet.
 *
 * @param {Array} references The preview's reference list.
 * @param {Object<string, object>} plan The plan.
 * @return {Array} The undecided references.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
 */
export function undecidedReferences(references, plan) {
	return (references || []).filter(
		(reference) => !decisionComplete(plan?.[planKey(reference)]),
	)
}

/**
 * How many references the plan imports too.
 *
 * @param {Object<string, object>} plan The plan.
 * @return {number} The count of decisions set to `imported`.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
 */
export function importedReferenceCount(plan) {
	return Object.values(plan || {}).filter(
		(decision) => decision?.mode === 'imported',
	).length
}

/**
 * The plan as the import route reads it: complete decisions only. When the
 * user unticks "Also import the referenced schemas", every `imported`
 * decision is sent as `inline`, so nothing outside the chosen schema is created.
 *
 * @param {Object<string, object>} plan The plan.
 * @param {boolean} importReferences Whether referenced schemas are imported too.
 * @return {Object<string, object>} The plan to send.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
 */
export function planToSend(plan, importReferences) {
	return Object.fromEntries(
		Object.entries(plan || {})
			.filter(([, decision]) => decisionComplete(decision))
			.map(([key, decision]) => [
				key,
				decision.mode === 'imported' && !importReferences
					? { mode: 'inline' }
					: { ...decision },
			]),
	)
}

/**
 * The body of the import (or upload import) request.
 *
 * @param {object} state The wizard state.
 * @return {object} The request body.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-004
 */
export function importPayload(state) {
	const body = {
		include: includedProperties(state.include),
		referencePlan: planToSend(state.plan, state.importReferences !== false),
		slug: state.slug,
		title: state.title || undefined,
		targetRegister: state.targetRegister || undefined,
		labelLanguage: state.labelLanguage || undefined,
	}
	if (state.providerId === UPLOAD_SOURCE) {
		return { ...uploadPayload(state), ...body }
	}
	return { reference: state.reference, ...body }
}

/**
 * The body of the upload preview request.
 *
 * @param {object} state The wizard state.
 * @return {object} `{ content, fileName?, format, targetRegister? }`.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
 */
export function uploadPayload(state) {
	return {
		content: state.uploadContent,
		fileName: state.uploadFileName || undefined,
		format: uploadFormat(state.uploadFileName),
		targetRegister: state.targetRegister || undefined,
	}
}

/**
 * The format of an uploaded or pasted document: by file extension, else `auto`.
 *
 * @param {string|undefined} fileName The file name, when uploaded.
 * @return {string} `turtle`, `jsonld`, `json` or `auto`.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
 */
export function uploadFormat(fileName) {
	const name = String(fileName || '').toLowerCase()
	if (name.endsWith('.ttl')) return 'turtle'
	if (name.endsWith('.jsonld')) return 'jsonld'
	if (name.endsWith('.json')) return 'json'
	return 'auto'
}

/**
 * The rows of the result table: one per created, updated, skipped or dropped entry.
 *
 * @param {object|null} result The count-in, count-out result.
 * @return {Array<{outcome: string, name: string, reason: string, id: (number|string|undefined)}>} The rows.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-004
 */
export function resultRows(result) {
	const rows = []
	for (const outcome of ['created', 'updated', 'skipped', 'dropped']) {
		for (const entry of result?.[outcome] || []) {
			rows.push({
				outcome,
				name: String(
					entry.slug
						|| entry.title
						|| entry.reference
						|| entry.property
						|| '',
				),
				reason: String(entry.reason || ''),
				id: entry.id,
			})
		}
	}
	return rows
}

/**
 * A warning as one line: its path and its message.
 *
 * @param {object|string} warning A warning `{ path, message }` or a plain string.
 * @return {string} The line.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-004
 */
export function warningText(warning) {
	if (typeof warning === 'string') return warning
	return warning?.path
		? `${warning.path}: ${warning.message || ''}`
		: String(warning?.message || '')
}

/**
 * The warnings that concern one property, matched on the path's first segment.
 *
 * @param {Array} warnings The preview warnings.
 * @param {string} property The property name.
 * @return {string[]} The warning messages.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-004
 */
export function propertyWarnings(warnings, property) {
	return (warnings || [])
		.filter(
			(warning) =>
				typeof warning === 'object'
				&& String(warning?.path || '')
					.replace(/^properties\./, '')
					.split(/[./]/)[0] === property,
		)
		.map((warning) => String(warning.message || ''))
}

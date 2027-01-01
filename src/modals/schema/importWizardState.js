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
 * Whether the backend reads an own file (`POST /api/schema-import/upload/preview`). It does not exist yet
 * (ConductionNL/openregister#17260), so the wizard does not offer the card; set it to true when it lands.
 */
export const UPLOAD_AVAILABLE = false

/**
 * Whether the "Find" step has something to preview: pasted or uploaded
 * content for an own file, else a picked reference.
 *
 * @param {object} state The wizard state.
 * @return {boolean} True when the step is done.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
 */
function findDone(state) {
	if (state.providerId === UPLOAD_SOURCE) {
		return (
			typeof state.uploadContent === 'string'
			&& state.uploadContent.trim() !== ''
		)
	}
	return Boolean(state.reference)
}

/**
 * Whether the "Preview" step is done: a preview, at least one included
 * property, and every reference decided.
 *
 * @param {object} state The wizard state.
 * @return {boolean} True when the step is done.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
 */
function previewDone(state) {
	const references = state.preview ? state.preview.references : []
	return (
		Boolean(state.preview)
		&& includedProperties(state.include).length > 0
		&& undecidedReferences(references, state.plan).length === 0
	)
}

/**
 * Whether the "Target" step is done: a well-formed slug that is still free.
 *
 * @param {object} state The wizard state.
 * @return {boolean} True when the step is done.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
 */
function targetDone(state) {
	return (
		typeof state.slug === 'string'
		&& /^[a-z0-9][a-z0-9-]*$/.test(state.slug)
		&& !state.slugCollides
	)
}

/** The check that lets the wizard leave each step. */
const STEP_CHECKS = {
	provider: (state) => Boolean(state.providerId),
	find: findDone,
	preview: previewDone,
	target: targetDone,
}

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
	const check = STEP_CHECKS[step]
	return check ? check(state) : false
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

/** The outcomes of a batch import, in table order. */
const OUTCOMES = ['created', 'updated', 'skipped', 'dropped']

/**
 * The name a result entry is shown under: its slug, else its title, reference or property.
 *
 * @param {object} entry A created, updated, skipped or dropped entry.
 * @return {string} The name.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-004
 */
function entryName(entry) {
	return String(
		entry.slug || entry.title || entry.reference || entry.property || '',
	)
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
	return OUTCOMES.flatMap((outcome) =>
		((result && result[outcome]) || []).map((entry) => ({
			outcome,
			name: entryName(entry),
			reason: String(entry.reason || ''),
			id: entry.id,
		})),
	)
}

/**
 * The codes of the entries in a preview's `warnings` that are notes, not problems.
 * The wizard shows them in their own translated line and leaves them out of the warning count.
 */
export const NOTICE_CODES = ['served_from_repository']

/**
 * Whether a preview warning is a note that the import worked as intended.
 *
 * @param {object|string} warning A warning `{ code, path, message }` or a plain string.
 * @return {boolean} True for a note.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
 */
export function isNotice(warning) {
	return typeof warning === 'object'
		&& warning !== null
		&& NOTICE_CODES.includes(String(warning.code || ''))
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

/**
 * Where the wizard starts: at "Find" for the schema's provider when it relinks one, else at "Provider".
 *
 * @param {object} transfer The navigation transfer data (`relinkSchema`, `lockedRegister`).
 * @return {{relinkSchema: (object|null), stepIndex: number, providerId: (string|null)}} The start.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
 */
export function wizardStart(transfer) {
	const relinkSchema = transfer.relinkSchema ?? null
	return {
		relinkSchema,
		stepIndex: relinkSchema ? 1 : 0,
		providerId: relinkSchema ? relinkSchema.provider : null,
	}
}

/**
 * The empty state of the find and preview steps.
 *
 * @return {object} Search, pick, upload, include map and plan, all empty.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
 */
export function findFields() {
	return {
		query: '',
		searched: false,
		openFolder: null,
		reference: null,
		uploadContent: '',
		uploadFileName: '',
		uploadError: '',
		include: {},
		plan: {},
	}
}

/**
 * The start state of the target step.
 *
 * @param {number|string|null} locked The register the wizard was opened for, or null.
 * @return {object} Register (locked when given), slug, title, label language and the reference toggle.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
 */
export function targetFields(locked) {
	return {
		targetRegister: locked,
		registerLocked: locked !== null,
		slug: '',
		title: '',
		labelLanguage: 'nl',
		importReferences: true,
	}
}

/** The wizard fields the step checks and the payloads read. */
export const WIZARD_FIELDS = [
	'providerId',
	'reference',
	'uploadContent',
	'uploadFileName',
	'preview',
	'include',
	'plan',
	'slug',
	'slugCollides',
	'title',
	'targetRegister',
	'importReferences',
]

/**
 * The named fields of an object, as a plain object.
 *
 * @param {object} source The object (a component instance works).
 * @param {string[]} names The field names.
 * @return {object} Name to value.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
 */
export function pickFields(source, names) {
	return Object.fromEntries(names.map((name) => [name, source[name]]))
}

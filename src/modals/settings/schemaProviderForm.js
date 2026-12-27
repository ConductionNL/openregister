/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The add and edit form of a schema provider as data: which kinds an
 * administrator may pick, which configuration fields each kind asks for, the
 * form state built from a stored provider, and the request body built from the
 * form. A preset only takes its enabled state and credential; its other fields
 * are locked.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
 */

/** The kinds a custom provider may have, in menu order (SchemaProvider::CUSTOM_KINDS). */
export const CUSTOM_KINDS = Object.freeze([
	'json-schema-url',
	'json-schema-tree',
	'openapi-document',
	'objecttypen-api',
	'rdf-vocabulary',
])

/** The configuration fields per kind; `type` is text, list, select or switch. */
export const KIND_FIELDS = Object.freeze({
	'json-schema-url': [{ key: 'url', type: 'text' }],
	'json-schema-tree': [
		{ key: 'repository', type: 'text' },
		{ key: 'ref', type: 'text' },
		{ key: 'path', type: 'text' },
		{ key: 'fetchBase', type: 'text' },
	],
	'openapi-document': [{ key: 'url', type: 'text' }],
	'objecttypen-api': [{ key: 'url', type: 'text' }],
	'rdf-vocabulary': [
		{ key: 'url', type: 'text' },
		{ key: 'repository', type: 'text' },
		{ key: 'format', type: 'select', options: ['auto', 'turtle', 'jsonld'] },
		{ key: 'shapesUrl', type: 'text' },
		{ key: 'preferShapes', type: 'switch' },
		{ key: 'labelLanguages', type: 'list' },
	],
	'ggm-release': [],
	'rdf-upload': [],
})

/**
 * The label of a configuration field.
 *
 * @param {string} key The field key
 * @param {(app: string, text: string) => string} t The translate function
 * @return {string} The label
 */
export function fieldLabel(key, t) {
	const labels = {
		url: t('openregister', 'URL'),
		repository: t('openregister', 'Repository (owner/name)'),
		ref: t('openregister', 'Branch or tag'),
		path: t('openregister', 'Folder'),
		fetchBase: t('openregister', 'Raw file base URL'),
		format: t('openregister', 'Format'),
		shapesUrl: t('openregister', 'SHACL shapes URL'),
		preferShapes: t('openregister', 'Prefer shapes over classes'),
		labelLanguages: t('openregister', 'Label languages, comma separated'),
	}
	return labels[key] || key
}

/** SPDX ids the licence select offers; anything else is "Other". */
export const LICENCES = Object.freeze([
	'EUPL-1.2',
	'CC-BY-4.0',
	'CC-BY-SA-3.0',
	'CC0-1.0',
	'MIT',
	'Apache-2.0',
])

/**
 * The kind as a reader sees it.
 *
 * @param {string} kind The kind
 * @param {(app: string, text: string) => string} t The translate function
 * @return {string} The label
 */
export function kindLabel(kind, t) {
	const labels = {
		'json-schema-url': t('openregister', 'JSON Schema URL'),
		'json-schema-tree': t('openregister', 'JSON Schema, GitHub folder'),
		'openapi-document': t('openregister', 'OpenAPI document'),
		'objecttypen-api': t('openregister', 'Objecttypen API'),
		'rdf-vocabulary': t('openregister', 'RDF vocabulary'),
		'rdf-upload': t('openregister', 'RDF upload'),
		'ggm-release': t('openregister', 'GGM release'),
	}
	return labels[kind] || kind
}

/**
 * The form state for a stored provider, or an empty custom one.
 *
 * @param {object|null} provider The stored provider
 * @return {object} The form
 */
export function formFromProvider(provider) {
	const source = provider || {}
	return {
		...textFields(source, ['id', 'title', 'slugPrefix']),
		kind: source.kind || 'json-schema-url',
		enabled: source.enabled !== false,
		config: configForForm(source.config),
		license: licenceForForm(source.license),
		allowedHosts: (source.allowedHosts || []).join(', '),
		secret: '',
		replaceSecret: !source.hasSecret,
	}
}

/**
 * Text fields of a stored provider, an empty string where one is missing.
 *
 * @param {object} source The stored provider
 * @param {string[]} keys The field names
 * @return {object} The fields
 */
function textFields(source, keys) {
	return Object.fromEntries(keys.map((key) => [key, source[key] || '']))
}

/**
 * A stored provider's configuration as the form edits it: lists as text.
 *
 * @param {object|undefined} stored The stored configuration
 * @return {object} The form's configuration
 */
function configForForm(stored) {
	const config = { ...(stored || {}) }
	if (Array.isArray(config.labelLanguages)) {
		config.labelLanguages = config.labelLanguages.join(', ')
	}
	return config
}

/**
 * A stored provider's licence with every field the form shows.
 *
 * @param {object|undefined} stored The stored licence
 * @return {object} The form's licence
 */
function licenceForForm(stored) {
	return { spdx: '', name: '', url: '', attribution: '', ...(stored || {}) }
}

/**
 * Whether a field of the form can be changed: a preset only takes its enabled state and credential.
 *
 * @param {object|null} provider The stored provider
 * @param {string} field The field name
 * @return {boolean} Whether it is editable
 */
export function fieldEditable(provider, field) {
	if (!provider || !provider.preset) {
		return field !== 'id' || !provider
	}
	return field === 'enabled' || field === 'secret'
}

/**
 * Split a comma or newline separated list.
 *
 * @param {string} value The list
 * @return {string[]} The trimmed, non-empty items
 */
function splitList(value) {
	return String(value || '')
		.split(/[,\n]/)
		.map((item) => item.trim())
		.filter((item) => item !== '')
}

/**
 * The request body for the form. A preset sends only `enabled` and a new
 * credential; the credential is only sent when the admin typed one.
 *
 * @param {object} form The form
 * @param {object|null} provider The stored provider, null for a new one
 * @return {object} The body
 */
export function bodyFromForm(form, provider) {
	const body = { enabled: form.enabled, ...typedSecret(form) }
	if (provider && provider.preset) {
		return body
	}
	return {
		...body,
		...trimmedText(form, ['id', 'title', 'slugPrefix']),
		kind: form.kind,
		config: { ...hiddenConfig(form, provider), ...shownConfig(form) },
		license: trimmedLicence(form.license),
		allowedHosts: splitList(form.allowedHosts),
	}
}

/**
 * Text fields of the form, trimmed.
 *
 * @param {object} form The form
 * @param {string[]} keys The field names
 * @return {object} The fields
 */
function trimmedText(form, keys) {
	return Object.fromEntries(keys.map((key) => [key, form[key].trim()]))
}

/**
 * The credential, only when the admin typed a new one.
 *
 * @param {object} form The form
 * @return {object} `{ secret }` or nothing
 */
function typedSecret(form) {
	return form.replaceSecret && form.secret !== '' ? { secret: form.secret } : {}
}

/**
 * The configuration keys an existing provider keeps although the form does
 * not show them (idRewrite, checkBudget). A new provider has none.
 *
 * @param {object} form The form
 * @param {object|null} provider The stored provider, null for a new one
 * @return {object} The hidden keys
 */
function hiddenConfig(form, provider) {
	if (!provider) {
		return {}
	}
	const shown = new Set(
		Object.values(KIND_FIELDS)
			.flat()
			.map((field) => field.key),
	)
	return Object.fromEntries(
		Object.entries(form.config).filter(([key]) => !shown.has(key)),
	)
}

/**
 * The filled-in fields of the form's kind; a list field becomes an array.
 *
 * @param {object} form The form
 * @return {object} The shown keys
 */
function shownConfig(form) {
	const fields = (KIND_FIELDS[form.kind] || []).filter((field) =>
		isFilled(form.config[field.key]),
	)
	return Object.fromEntries(
		fields.map((field) => {
			const value = form.config[field.key]
			return [field.key, field.type === 'list' ? splitList(value) : value]
		}),
	)
}

/**
 * Whether a form value holds something to store.
 *
 * @param {string|boolean|null|undefined} value The value
 * @return {boolean} False for undefined, null and the empty string
 */
function isFilled(value) {
	return value !== undefined && value !== null && value !== ''
}

/**
 * The licence fields that hold text, trimmed.
 *
 * @param {object} license The form's licence
 * @return {object} The licence to store
 */
function trimmedLicence(license) {
	return Object.fromEntries(
		Object.entries(license)
			.filter(([, value]) => String(value || '').trim() !== '')
			.map(([key, value]) => [key, String(value).trim()]),
	)
}

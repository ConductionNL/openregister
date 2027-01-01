/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The calls the Drafts tab makes: the versions routes of one object and the
 * schema's `previewUrl` (records-draft-versions 5.1, 5.2).
 */

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

/**
 * The versions route of one object, optionally of one draft and an action on it.
 *
 * @param {{register: (string|number), schema: (string|number), id: string}} target The object.
 * @param {{key: (string|undefined), action: (string|undefined)}} [draft] A draft key, and `promote` or `preview`.
 * @spec openspec/changes/archive/2026-11-30-records-draft-versions
 * @return {string} The URL.
 */
export function versionsUrl(target, { key = '', action = '' } = {}) {
	const params = {
		register: target.register,
		schema: target.schema,
		id: target.id,
	}
	if (key) {
		params.key = key
	}
	return generateUrl(
		'/apps/openregister/api/v1/objects/{register}/{schema}/{id}/versions'
			+ draftPath(key, action),
		params,
	)
}

/**
 * The part of a versions route after `/versions`: the draft and the action on it,
 * nothing without a draft.
 *
 * @param {string} key A draft key, or empty.
 * @param {string} action An action, or empty.
 * @return {string} The path suffix.
 */
function draftPath(key, action) {
	if (!key) {
		return ''
	}
	return action ? '/{key}/' + action : '/{key}'
}

/**
 * The drafts of an object the caller may see.
 *
 * @param {object} target The object.
 * @spec openspec/specs/content-versioning/spec.md#requirement-drafts-are-managed-on-the-object-page
 * @return {Promise<Array<object>>} The draft summaries.
 */
export async function listDrafts(target) {
	const response = await axios.get(versionsUrl(target))
	return Array.isArray(response.data?.results) ? response.data.results : []
}

/**
 * One draft merged onto the published object.
 *
 * @param {object} target The object.
 * @param {string} key The draft key.
 * @spec openspec/changes/archive/2026-11-30-records-draft-versions
 * @return {Promise<object>} The merged object.
 */
export async function readDraft(target, key) {
	const response = await axios.get(versionsUrl(target, { key }))
	return response.data || {}
}

/**
 * Create a draft holding `changes`.
 *
 * @param {object} target The object.
 * @param {{key: string, name: string, changes: object}} draft The new draft.
 * @spec openspec/changes/archive/2026-11-30-records-draft-versions
 * @return {Promise<object>} The created draft's summary.
 */
export async function createDraft(target, draft) {
	const response = await axios.post(versionsUrl(target), {
		key: draft.key,
		name: draft.name,
		object: draft.changes,
	})
	return response.data
}

/**
 * Add changes to an existing draft.
 *
 * @param {object} target The object.
 * @param {{key: string, changes: object}} draft The draft key and the changed fields.
 * @spec openspec/changes/archive/2026-11-30-records-draft-versions
 * @return {Promise<object>} The saved draft's summary.
 */
export async function updateDraft(target, draft) {
	const response = await axios.put(versionsUrl(target, { key: draft.key }), {
		object: draft.changes,
	})
	return response.data
}

/**
 * Discard a draft; the published object is not touched.
 *
 * @param {object} target The object.
 * @param {string} key The draft key.
 * @spec openspec/changes/archive/2026-11-30-records-draft-versions
 * @return {Promise<void>}
 */
export async function discardDraft(target, key) {
	await axios.delete(versionsUrl(target, { key }))
}

/**
 * Promote a draft to the published version. A 409 rejects with the conflicts
 * on `error.response.data.conflicts`.
 *
 * @param {object} target The object.
 * @param {{key: string, force: (boolean|undefined)}} draft The draft key, and whether to overwrite
 *     conflicting fields (administrators only).
 * @spec openspec/changes/archive/2026-11-30-records-draft-versions
 * @return {Promise<object>} The published object.
 */
export async function promoteDraft(target, { key, force = false }) {
	const response = await axios.post(
		versionsUrl(target, { key, action: 'promote' }),
		force ? { force: true } : {},
	)
	return response.data
}

/**
 * Make a preview link for a draft; the answer carries the filled `previewUrl`.
 *
 * @param {object} target The object.
 * @param {string} key The draft key.
 * @spec openspec/specs/content-versioning/spec.md#requirement-a-draft-can-be-previewed-on-an-outside-site-through-an-expiring-link
 * @return {Promise<object>} The link.
 */
export async function previewDraft(target, key) {
	const response = await axios.post(
		versionsUrl(target, { key, action: 'preview' }),
		{},
	)
	return response.data || {}
}

/**
 * The schema's preview URL template, or null when it declares none or cannot be read.
 *
 * @param {string|number} schema The schema id or slug.
 * @spec openspec/changes/archive/2026-11-30-records-draft-versions
 * @return {Promise<string|null>} The template.
 */
export async function schemaPreviewUrl(schema) {
	try {
		const response = await axios.get(
			generateUrl('/apps/openregister/api/v1/schemas/{schema}', { schema }),
		)
		const template = response.data?.configuration?.previewUrl
		return typeof template === 'string' && template !== '' ? template : null
	} catch {
		return null
	}
}

/**
 * The rows of a compare: each changed field with its published and draft value.
 *
 * @param {Array<string>} fields The draft's changed fields.
 * @param {{published: object, merged: object}} versions The published object, and the draft merged onto it.
 * @spec openspec/changes/archive/2026-11-30-records-draft-versions
 * @return {Array<{field: string, published: string, draft: string}>} The rows.
 */
export function compareRows(fields, { published, merged }) {
	return (fields || []).map((field) => ({
		field,
		published: displayValue(published?.[field]),
		draft: displayValue(merged?.[field]),
	}))
}

/**
 * A value as it reads in the compare table.
 *
 * @param {(string|number|boolean|object|null|undefined)} value The value.
 * @spec exclude display formatting, UI plumbing
 * @return {string} The text.
 */
export function displayValue(value) {
	if (value === undefined || value === null) {
		return '—'
	}

	return typeof value === 'object' ? JSON.stringify(value) : String(value)
}

/**
 * Parse the changes typed in the draft form: a JSON object, or null when it is not one.
 *
 * @param {string} text The typed text.
 * @spec openspec/changes/archive/2026-11-30-records-draft-versions
 * @return {object|null} The changes.
 */
export function parseChanges(text) {
	try {
		const value = JSON.parse(text)
		return value !== null && typeof value === 'object' && !Array.isArray(value)
			? value
			: null
	} catch {
		return null
	}
}

/**
 * Access links: the owner side (mint, list, switch off, revoke) and the
 * holder side (open, comment, upload) of `/api/access-links` and
 * `/api/public/links/{anchor}`.
 *
 * The helpers that decide what a screen shows are pure, so they are tested
 * without a server.
 *
 * @spec openspec/specs/public-access-links/spec.md
 */
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

/** The capabilities a link can declare, in the order a form offers them. */
export const CAPABILITIES = ['read', 'comment', 'upload']

/** The header the holder's password rides in, so it never lands in a URL. */
export const LINK_CREDENTIAL_HEADER = 'X-OpenRegister-Link-Password'

/** @deprecated Former name of LINK_CREDENTIAL_HEADER, kept for existing importers. */
export const PASSWORD_HEADER = LINK_CREDENTIAL_HEADER

/**
 * The state a link is in, for the owner's list.
 *
 * @param {object} link A link as `GET /api/access-links` returns it.
 * @param {Date} now The moment to judge expiry against.
 * @return {'revoked'|'off'|'expired'|'active'} The state.
 */
export function linkState(link, now = new Date()) {
	if (link.revokedAt) {
		return 'revoked'
	}
	if (link.disabled) {
		return 'off'
	}
	if (hasExpired(link, now)) {
		return 'expired'
	}
	return 'active'
}

/**
 * Whether a link's expiry has passed; a link without one never expires.
 *
 * @param {object} link A link as `GET /api/access-links` returns it.
 * @param {Date} now The moment to judge expiry against.
 * @return {boolean} True once expired.
 */
function hasExpired(link, now) {
	return (
		Boolean(link.expiresAt)
		&& new Date(link.expiresAt).getTime() <= now.getTime()
	)
}

/**
 * The links over one subject, newest first. Revoked links are left out: they
 * can never answer again, and the owner has nothing left to do with them.
 *
 * @param {Array<object>} links Every link the caller minted.
 * @param {{subjectType: string, subjectId: string}} subject The subject: its
 *   type (`object`, `view` or `file`) and id.
 * @return {Array<object>} The matching links.
 */
export function linksForSubject(links, subject) {
	return (links || [])
		.filter((link) => isLiveLinkOver(link, subject))
		.sort((a, b) => createdOf(b).localeCompare(createdOf(a)))
}

/**
 * Whether a link is over the subject and not revoked.
 *
 * @param {object} link A link.
 * @param {{subjectType: string, subjectId: string}} subject The subject.
 * @return {boolean} True for a live link over the subject.
 */
function isLiveLinkOver(link, subject) {
	return (
		link.subjectType === subject.subjectType
		&& String(link.subjectId) === String(subject.subjectId)
		&& !link.revokedAt
	)
}

/**
 * When a link was minted, as sortable text; empty when unknown.
 *
 * @param {object} link A link.
 * @return {string} The creation timestamp.
 */
function createdOf(link) {
	return String(link.created || '')
}

/**
 * The body for `POST /api/access-links` from what the form holds.
 *
 * The expiry is a date picked in the form; the link stays open through that
 * whole day, so it is sent as the end of that day in the reader's time zone.
 *
 * @param {object} form The form values.
 * @param {string} form.subjectType The subject type.
 * @param {string} form.subjectId The subject id.
 * @param {Array<string>} form.capabilities The capabilities ticked.
 * @param {string} form.expiresOn The expiry date, `YYYY-MM-DD`.
 * @param {string} [form.password] An optional password.
 * @param {string} [form.label] An optional label.
 * @return {object} The request body.
 */
export function mintPayload(form) {
	const expiry = endOfDay(form.expiresOn)
	const body = {
		subjectType: form.subjectType,
		subjectId: String(form.subjectId),
		capabilities: offeredCapabilities(form.capabilities),
		expiresAt: expiry.toISOString(),
	}
	return Object.assign(body, givenSecrets(form))
}

/**
 * The optional password and label of a link, only when they are given.
 *
 * @param {object} form The form values.
 * @param {string} [form.password] An optional password.
 * @param {string} [form.label] An optional label.
 * @return {object} The fields to add.
 */
function givenSecrets({ password, label }) {
	const fields = {}
	if (password) {
		fields.password = password
	}
	if (label) {
		fields.label = label
	}
	return fields
}

/**
 * The last second of a picked day, in the reader's time zone.
 *
 * @param {string} expiresOn The date, `YYYY-MM-DD`.
 * @return {Date} The moment.
 */
function endOfDay(expiresOn) {
	const [year, month, day] = String(expiresOn || '')
		.split('-')
		.map(Number)
	return new Date(year, (month || 1) - 1, day || 1, 23, 59, 59)
}

/**
 * The ticked capabilities a link can declare, in the order a form offers them.
 *
 * @param {Array<string>|undefined} capabilities The capabilities ticked.
 * @return {Array<string>} The capabilities.
 */
function offeredCapabilities(capabilities) {
	return CAPABILITIES.filter((capability) =>
		(capabilities || []).includes(capability),
	)
}

/**
 * The query naming a subject, for the calls a publisher makes over every link
 * on it; empty without one.
 *
 * @param {{subjectType: string, subjectId: string}|undefined} subject The subject.
 * @return {object} The params.
 */
function subjectParams(subject) {
	return subject?.subjectType && subject?.subjectId
		? { subjectType: subject.subjectType, subjectId: String(subject.subjectId) }
		: {}
}

/**
 * The links on a subject, whoever minted them, when the caller may publish
 * it; without a subject, every link the caller minted.
 *
 * @param {{subjectType: string, subjectId: string}} [subject] The subject.
 * @return {Promise<Array<object>>} The links.
 */
export async function listAccessLinks(subject) {
	const response = await axios.get(
		generateUrl('/apps/openregister/api/v1/access-links'),
		{ params: subjectParams(subject) },
	)
	return response.data?.results || []
}

/**
 * Mint a link.
 *
 * @param {object} body The body from {@link mintPayload}.
 * @return {Promise<object>} The minted link, with `url` and `pageUrl`.
 */
export async function mintAccessLink(body) {
	const response = await axios.post(
		generateUrl('/apps/openregister/api/v1/access-links'),
		body,
	)
	return response.data
}

/**
 * Switch a link off, or back on.
 *
 * @param {number} id The link id.
 * @param {boolean} disabled True to switch it off.
 * @return {Promise<object>} The updated link.
 */
export async function setAccessLinkDisabled(id, disabled) {
	const response = await axios.put(
		generateUrl('/apps/openregister/api/v1/access-links/{id}', { id }),
		{ disabled },
	)
	return response.data
}

/**
 * Revoke a link for good. Naming its subject lets a publisher revoke a link
 * somebody else minted on it; without one only the caller's own link goes.
 *
 * @param {number} id The link id.
 * @param {{subjectType: string, subjectId: string}} [subject] The subject the link is on.
 * @return {Promise<void>}
 */
export async function revokeAccessLink(id, subject) {
	await axios.delete(
		generateUrl('/apps/openregister/api/v1/access-links/{id}', { id }),
		{ params: subjectParams(subject) },
	)
}

/**
 * The holder-side API URL for one anchor.
 *
 * @param {string} anchor The link anchor.
 * @param {string} [suffix] `''`, `/comments` or `/files`.
 * @return {string} The URL.
 */
export function publicLinkUrl(anchor, suffix = '') {
	return (
		generateUrl('/apps/openregister/api/v1/public/links/{anchor}', { anchor })
		+ suffix
	)
}

/**
 * Request options that carry the holder's password, if any.
 *
 * @param {string} password The password the holder typed.
 * @return {object} Axios options.
 */
export function passwordOptions(password) {
	return password ? { headers: { [LINK_CREDENTIAL_HEADER]: password } } : {}
}

/**
 * The kind of a value, as the printers are keyed: `empty`, `list` or its type.
 *
 * @param {unknown} value The value.
 * @return {string} The kind.
 */
function valueKind(value) {
	if (value === null || value === undefined) {
		return 'empty'
	}
	return Array.isArray(value) ? 'list' : typeof value
}

/**
 * How each kind of value is printed; any other kind is printed as a string.
 */
const PRINTERS = {
	empty: () => '',
	list: (value) => printableList(value),
	object: (value) => printableRecord(value),
	boolean: (value) => (value ? '✓' : '✗'),
}

/**
 * A value as a person reads it: text, never JSON. Lists are joined, nested
 * objects become "field: value" pairs, and metadata keys stay out.
 *
 * @param {unknown} value The value.
 * @return {string} The printable value.
 */
export function printable(value) {
	const kind = valueKind(value)
	return Object.hasOwn(PRINTERS, kind) ? PRINTERS[kind](value) : String(value)
}

/**
 * A list as text: its non-empty items, comma separated.
 *
 * @param {Array} list The list.
 * @return {string} The text.
 */
function printableList(list) {
	return list
		.map(printable)
		.filter((item) => item !== '')
		.join(', ')
}

/**
 * A record as text: its schema fields as `key: value`, semicolon separated.
 *
 * @param {object} record The record.
 * @return {string} The text.
 */
function printableRecord(record) {
	return Object.entries(record)
		.filter(([key]) => !isMetadataKey(key))
		.map(([key, item]) => `${key}: ${printable(item)}`)
		.join('; ')
}

/**
 * Whether a key is record metadata rather than a field of the schema.
 *
 * @param {string} key The key.
 * @return {boolean} True for metadata.
 */
function isMetadataKey(key) {
	return key.startsWith('@') || key.startsWith('_') || key === 'id'
}

/**
 * The fields of a record for the holder's page. The server already served
 * only what the schema lets an anonymous reader see (AccessLinkReader runs
 * filterReadableProperties as nobody); this leaves out the metadata and turns
 * every value into text.
 *
 * @param {object} subject The subject as the link serves it.
 * @return {Array<{key: string, value: string}>} Field and printable value.
 */
export function readableFields(subject) {
	if (!subject || typeof subject !== 'object') {
		return []
	}
	return Object.entries(subject)
		.filter(([key]) => !isMetadataKey(key))
		.map(([key, value]) => ({ key, value: printable(value) }))
}

/**
 * Read a picked file as base64, for the link upload.
 *
 * @param {File} file The file.
 * @return {Promise<string>} The base64 content, without the data URL prefix.
 */
export function fileAsBase64(file) {
	return new Promise((resolve, reject) => {
		const reader = new FileReader()
		reader.onload = () =>
			resolve(String(reader.result).replace(/^data:[^,]*,/, ''))
		reader.onerror = () => reject(reader.error)
		reader.readAsDataURL(file)
	})
}

/*!
 * The cards of a gallery view: each record with its cover thumbnail, and the
 * schema CnObjectCard reads the card title and cover from.
 *
 * @spec openspec/specs/saved-search-views/spec.md#requirement-the-search-page-renders-a-gallery-view-as-cards
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import { generateUrl } from '@nextcloud/router'

/** The record key a card's cover URL is placed under; CnObjectCard reads it as the image field. */
export const COVER_KEY = '_galleryCover'

/** Thumbnail edge in pixels per card size. */
const THUMBNAIL_SIZE = { small: 128, medium: 256, large: 512 }

/**
 * The card size of a gallery: small, medium or large; medium when unset or unknown.
 *
 * @param {object} gallery The view's `presentation.gallery`.
 * @return {string}
 */
export function cardSize(gallery) {
	const size = gallery?.cardSize
	return Object.hasOwn(THUMBNAIL_SIZE, size) ? size : 'medium'
}

/** A file id: a whole number, or its digits as a string. */
const FILE_ID = /^\d+$/

/** The record file preview route; the record checks the reader's access. */
const RECORD_PREVIEW_ROUTE =
	'/apps/openregister/api/v1/objects/{register}/{schema}/{id}/files/{fileId}/preview?width={edge}&height={edge}'

/** Nextcloud's own preview service. */
const CORE_PREVIEW_ROUTE = '/core/preview?fileId={fileId}&x={edge}&y={edge}&a=1'

/**
 * Where a record's files are served: its register, schema and id, or null
 * when the record does not name all three.
 *
 * @param {object|null} record The record.
 * @return {{register: (number|string), schema: (number|string), id: (number|string)}|null}
 */
function recordFileRoute(record) {
	const self = record?.['@self'] ?? {}
	const route = {
		register: self.register,
		schema: self.schema,
		id: self.id ?? record?.id,
	}
	return Object.values(route).every(Boolean) ? route : null
}

/**
 * A thumbnail of a file, not the full file.
 *
 * A file attached to a record lives in OpenRegister's own storage, where the
 * person looking has no mount, so Nextcloud's preview service answers 404 for
 * it. With the record known, the thumbnail comes from the record's own file
 * preview route, which checks the reader's access to the record; without it,
 * from Nextcloud's preview service.
 *
 * @param {number|string} fileId The file id.
 * @param {object} [cover] What the thumbnail is for.
 * @param {string} [cover.size] The card size.
 * @param {object|null} [cover.record] The record the file is attached to, when known.
 * @return {string}
 */
export function previewUrl(fileId, { size, record = null } = {}) {
	const edge = THUMBNAIL_SIZE[size] ?? THUMBNAIL_SIZE.medium
	const route = recordFileRoute(record)
	if (route) {
		return generateUrl(RECORD_PREVIEW_ROUTE, { ...route, fileId, edge })
	}
	return generateUrl(CORE_PREVIEW_ROUTE, { fileId, edge })
}

/**
 * Whether a value is a file id itself.
 *
 * @param {unknown} value The value.
 * @return {boolean}
 */
function isFileId(value) {
	return (
		typeof value === 'number'
		|| (typeof value === 'string' && FILE_ID.test(value))
	)
}

/**
 * The first cover a list of values gives.
 *
 * @param {Array} values The values.
 * @param {object} cover What the cover is for, as coverUrl takes it.
 * @return {string|null}
 */
function firstCover(values, cover) {
	for (const value of values) {
		const url = coverUrl(value, cover)
		if (url) return url
	}
	return null
}

/**
 * The cover of a file object: its thumbnail when it carries a file id, else
 * the first URL it is known by.
 *
 * @param {object} file The file object.
 * @param {object} cover What the cover is for, as coverUrl takes it.
 * @return {string|null}
 */
function fileCover(file, cover) {
	if (FILE_ID.test(String(file.id ?? ''))) {
		return previewUrl(file.id, cover)
	}
	return [file.downloadUrl, file.accessUrl, file.url].find(Boolean) ?? null
}

/**
 * An image URL string as it is; a blank one has no cover.
 *
 * @param {string} url The string.
 * @return {string|null}
 */
function urlCover(url) {
	return url.trim() === '' ? null : url
}

/**
 * Whether a value is a string.
 *
 * @param {unknown} value The value.
 * @return {boolean}
 */
function isString(value) {
	return typeof value === 'string'
}

/**
 * Whether a value is an object (a list included).
 *
 * @param {unknown} value The value.
 * @return {boolean}
 */
function isObject(value) {
	return value !== null && typeof value === 'object'
}

/** Per kind of cover value, in order: whether a value is of that kind, and how it gives its cover. */
const COVER_READERS = [
	[Array.isArray, firstCover],
	[isFileId, previewUrl],
	[isString, urlCover],
	[isObject, fileCover],
]

/**
 * The cover URL of a cover field value: a file (or the first of a list of
 * files) becomes a preview thumbnail; a file known only by its URL, or an
 * image URL string, is used as it is. Anything else has no cover.
 *
 * @param {unknown} value The cover field's value on the record.
 * @param {object} [cover] What the cover is for.
 * @param {string} [cover.size] The card size.
 * @param {object|null} [cover.record] The record the value belongs to, when known.
 * @return {string|null}
 */
export function coverUrl(value, cover = {}) {
	const reader = COVER_READERS.find(([accepts]) => accepts(value))
	return reader ? reader[1](value, cover) : null
}

/**
 * The record's cover: the cover field's file, or the rendered `@self.image`
 * when the view names no cover field or names the schema's own image field.
 *
 * @param {object} record The rendered record.
 * @param {object} [view] The gallery view.
 * @param {object} [view.gallery] The view's `presentation.gallery`.
 * @param {object} [view.schema] The view's schema.
 * @return {string|null}
 */
export function recordCover(record, { gallery, schema } = {}) {
	const field = gallery?.coverField
	const cover = { size: cardSize(gallery), record }
	const fieldUrl = field ? coverUrl(record?.[field], cover) : null
	if (fieldUrl) return fieldUrl
	return usesOwnImage(field, schema)
		? coverUrl(record?.['@self']?.image, cover)
		: null
}

/**
 * Whether a gallery's cover falls back to the record's own image: it names no
 * cover field, or names the schema's own image field.
 *
 * @param {string|undefined} field The view's cover field.
 * @param {object} schema The view's schema.
 * @return {boolean}
 */
function usesOwnImage(field, schema) {
	return !field || field === schema?.configuration?.objectImageField
}

/**
 * The records as cards: each with its cover URL under COVER_KEY, absent when it has none.
 *
 * @param {Array<object>} records The rendered records.
 * @param {object} [view] The gallery view.
 * @param {object} [view.gallery] The view's `presentation.gallery`.
 * @param {object} [view.schema] The view's schema.
 * @return {Array<object>}
 */
export function galleryCards(records, view = {}) {
	if (!Array.isArray(records)) return []
	return records.map((record) => {
		const cover = recordCover(record, view)
		const card = { ...record }
		delete card[COVER_KEY]
		if (cover) card[COVER_KEY] = cover
		return card
	})
}

/**
 * The schema the cards are drawn with: the view's title field as the card
 * title and the cover as the card image, the rest of the schema unchanged.
 *
 * @param {object} schema The view's schema.
 * @param {object} gallery The view's `presentation.gallery`.
 * @return {object}
 */
export function gallerySchema(schema, gallery) {
	const base = schema || {}
	const configuration = {
		...(base.configuration || {}),
		objectImageField: COVER_KEY,
	}
	if (gallery?.titleField) configuration.objectNameField = gallery.titleField
	return { ...base, configuration }
}

/**
 * The fields each card lists: the view's card fields, at most four.
 *
 * @param {object} gallery The view's `presentation.gallery`.
 * @return {Array<string>}
 */
export function galleryCardFields(gallery) {
	const fields = Array.isArray(gallery?.cardFields) ? gallery.cardFields : []
	return fields
		.filter((field) => typeof field === 'string' && field !== '')
		.slice(0, 4)
}

/**
 * The record behind a card: the card without the cover it was given for display.
 *
 * A card is the record plus COVER_KEY. Handing the card itself to the record
 * dialog, a copy or a template would show the cover as a property and write it
 * into the record on a save.
 *
 * @spec openspec/specs/saved-search-views/spec.md#requirement-the-search-page-renders-a-gallery-view-as-cards
 * @param {object} card A card from galleryCards().
 * @return {object}
 */
export function recordOfCard(card) {
	if (!card || typeof card !== 'object') return card
	const record = { ...card }
	delete record[COVER_KEY]
	return record
}

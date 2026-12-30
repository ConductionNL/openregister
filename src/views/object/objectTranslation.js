/*!
 * The object page's Translate action (ai-translation-with-a-glossary task
 * 3.2): whether an object can be translated, and how a bulk-translate result
 * lands on the object before it is saved.
 *
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 * @spec openspec/specs/register-i18n/spec.md#requirement-an-administrator-translates-a-record-from-its-page
 */

/** The reason prefix BulkTranslationService gives a field it stored as a draft. */
export const GLOSSARY_MISS = 'glossary-terms-missing:'

/**
 * Whether a value is a `{lang: value}` map: an object that is not an array.
 *
 * @param {unknown} value The value.
 * @return {boolean} True for a map.
 */
function isMap(value) {
	return Boolean(value) && typeof value === 'object' && !Array.isArray(value)
}

/**
 * Whether a value is missing as a reference: undefined, null or empty text.
 *
 * @param {unknown} value The value.
 * @return {boolean} True when it names nothing.
 */
function isBlank(value) {
	return value === undefined || value === null || value === ''
}

/**
 * The names of a schema's translatable properties, in schema order.
 *
 * @param {object|null} schema The schema, as `GET /api/schemas/{id}` answers it.
 * @return {string[]} The property names.
 * @spec openspec/specs/register-i18n/spec.md#requirement-an-administrator-translates-a-record-from-its-page
 */
export function translatableProperties(schema) {
	const properties = schema?.properties
	if (!properties || typeof properties !== 'object' || Array.isArray(properties)) {
		return []
	}
	return Object.keys(properties).filter(
		(name) => properties[name]?.translatable === true,
	)
}

/**
 * The languages a register lists, without blanks or repeats.
 *
 * @param {object|null} register The register, as `GET /api/registers/{id}` answers it.
 * @return {string[]} The language codes, the default first.
 * @spec openspec/specs/register-i18n/spec.md#requirement-an-administrator-translates-a-record-from-its-page
 */
export function registerLanguages(register) {
	const languages = Array.isArray(register?.languages) ? register.languages : []
	return [
		...new Set(
			languages.filter((code) => typeof code === 'string' && code !== ''),
		),
	]
}

/**
 * Whether the Translate action is offered: an administrator, a register with
 * more than one language and a schema with a translatable property.
 *
 * @param {object} facts The facts.
 * @param {boolean} facts.isAdmin Whether the viewer is an administrator.
 * @param {string[]} facts.languages The register's languages.
 * @param {string[]} facts.translatable The schema's translatable properties.
 * @return {boolean} True when the action is shown.
 * @spec openspec/specs/register-i18n/spec.md#requirement-an-administrator-translates-a-record-from-its-page
 */
export function canTranslate({ isAdmin, languages, translatable }) {
	return isAdmin === true && languages.length > 1 && translatable.length > 0
}

/**
 * The object with each translatable field's `{lang: value}` map from a read
 * with `_translations=all`. The page holds one negotiated string per
 * translatable field (the reader's language, or its fallback); saving that
 * would store the reader's text as the default language and drop the other
 * languages (register-i18n, the same fault #14524 fixed in the record form).
 *
 * @param {object} object The object as the page holds it.
 * @param {object|null} all The same object read with `_translations=all`.
 * @param {string[]} translatable The schema's translatable property names.
 * @return {object|null} The object with every language, or null without a read to build on.
 * @spec openspec/specs/register-i18n/spec.md
 */
export function withAllLanguages(object, all, translatable) {
	if (!object || !all || typeof all !== 'object') {
		return null
	}
	return { ...object, ...languageMaps(all, translatable) }
}

/**
 * A copy of each listed property of `source` that holds a `{lang: value}` map.
 *
 * @param {object} source The object read with `_translations=all`.
 * @param {string[]|null} properties The translatable property names.
 * @return {object} The maps, by property name.
 */
function languageMaps(source, properties) {
	const maps = {}
	for (const property of properties || []) {
		if (isMap(source[property])) {
			maps[property] = { ...source[property] }
		}
	}
	return maps
}

/**
 * The object with the translated values put in their target language. A
 * value that is still a plain string is the legacy Dutch value, so it becomes
 * `{ nl: value }` first, as BulkTranslationService reads it.
 *
 * @param {object} object The object as the page holds it.
 * @param {{to: string, translated: Object<string, string>}} result The bulk-translate answer.
 * @return {object|null} The object to save, or null when nothing was translated.
 * @spec openspec/specs/register-i18n/spec.md#requirement-an-administrator-translates-a-record-from-its-page
 */
export function withTranslations(object, result) {
	const to = result?.to
	if (!object || !to || !hasTranslated(result.translated)) {
		return null
	}

	const updated = { ...object }
	for (const [property, text] of Object.entries(result.translated)) {
		updated[property] = { ...languageSlots(object[property]), [to]: text }
	}
	return updated
}

/**
 * Whether a bulk-translate answer's `translated` holds at least one field.
 *
 * @param {unknown} translated The answer's `translated`.
 * @return {boolean} True when there is something to save.
 */
function hasTranslated(translated) {
	return (
		Boolean(translated)
		&& typeof translated === 'object'
		&& Object.keys(translated).length > 0
	)
}

/**
 * The language slots a field already holds: a copy of its map, a legacy
 * plain string as the Dutch slot, or none.
 *
 * @param {unknown} existing The field's current value.
 * @return {object} The slots, by language code.
 */
function languageSlots(existing) {
	if (isMap(existing)) {
		return { ...existing }
	}
	if (typeof existing === 'string' && existing !== '') {
		return { nl: existing }
	}
	return {}
}

/**
 * A field stored as a draft, with the glossary terms that are missing.
 *
 * @spec openspec/specs/register-i18n/spec.md#requirement-an-administrator-translates-a-record-from-its-page
 * @param {string} property The field
 * @param {string} text The skip reason, starting with GLOSSARY_MISS
 * @return {{property: string, terms: string}} The entry
 */
function draftedEntry(property, text) {
	return { property, terms: text.slice(GLOSSARY_MISS.length).trim() }
}

/**
 * Split a bulk-translate answer's `skipped` map into the fields stored as a
 * draft because a glossary term is missing, with those terms, and the fields
 * that were not translated at all.
 *
 * @param {{translated?: object, skipped?: Object<string, string>}} result The answer.
 * @return {{drafted: Array<{property: string, terms: string}>, skipped: Array<{property: string, reason: string}>}} The two lists.
 * @spec openspec/specs/register-i18n/spec.md#requirement-an-administrator-translates-a-record-from-its-page
 */
export function draftedAndSkipped(result) {
	const drafted = []
	const skipped = []
	for (const [property, reason] of Object.entries(result?.skipped || {})) {
		const text = String(reason ?? '')
		if (text.startsWith(GLOSSARY_MISS)) {
			drafted.push(draftedEntry(property, text))
		} else {
			skipped.push({ property, reason: text })
		}
	}
	return { drafted, skipped }
}

/**
 * The store's register or schema when it is the one a record names (by id,
 * slug or uuid, as the record address may carry any of them), else null.
 * The record page has already loaded both into the stores, so the Translate
 * facts can be read from them instead of asking the server again.
 *
 * @param {object|null} item The store's active register or schema.
 * @param {string|number} reference The record address's register or schema.
 * @return {object|null} The item, or null when it is another one or missing.
 * @spec openspec/specs/register-i18n/spec.md#requirement-an-administrator-translates-a-record-from-its-page
 */
export function sameRecord(item, reference) {
	if (!item || isBlank(reference)) {
		return null
	}
	const wanted = String(reference)
	const names = [item.id, item.slug, item.uuid].filter((value) => !isBlank(value))
	return names.some((value) => String(value) === wanted) ? item : null
}

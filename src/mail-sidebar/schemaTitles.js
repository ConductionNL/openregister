/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What the Mail panel calls a schema, in the reader's language, and in which
 * order it offers the schemas.
 *
 * A schema's `title` is its stored, usually English, name ("Case"). The panel
 * names a section, first match wins:
 * 1. the `title` the owning app gave its offered create dialog
 *    (`window.OCA.OpenRegister.mailCreateDialogs`), already in the reader's
 *    language because the app translated it;
 * 2. the schema's `configuration.titles` in the reader's language, then in that
 *    language's base (`nl` for `nl_NL`), the same `{ "<language>": "<name>" }`
 *    map a property's `titles` modifier uses;
 * 3. the stored `title`.
 *
 * @spec openspec/specs/mail-sidebar/spec.md
 */

/**
 * The reader's language as Nextcloud renders it on `<html lang>`; what
 * `getLanguage()` of `@nextcloud/l10n` reads, without depending on it (test
 * mocks of that package leave it out).
 *
 * @return {string}
 */
function readerLanguage() {
	return (typeof document !== 'undefined' && document.documentElement?.lang) || 'en'
}

/**
 * A non-empty trimmed string, or null.
 *
 * @param {string|null|undefined} value The candidate.
 * @return {string|null}
 */
function text(value) {
	return typeof value === 'string' && value.trim() !== '' ? value.trim() : null
}

/**
 * The schema's own name in a language from `configuration.titles`, or null.
 *
 * @param {object|null} schema The schema.
 * @param {string} language The reader's language tag (`nl`, `nl_NL`, `de-DE`).
 * @return {string|null}
 */
function configuredTitle(schema, language) {
	const titles = schema?.configuration?.titles
	if (!titles || typeof titles !== 'object' || Array.isArray(titles)) return null
	const tag = String(language || '')
	const base = tag.split(/[-_]/)[0]
	const candidates = [tag, tag.replace('_', '-'), tag.replace('-', '_'), base]
	for (const candidate of candidates) {
		if (candidate !== '' && text(titles[candidate]) !== null) return text(titles[candidate])
	}
	return null
}

/**
 * The schema's name for the reader.
 *
 * @param {object|null} schema The schema.
 * @param {object|null} [offered] The create dialog an app offers for it, if any.
 * @param {string} [language] The reader's language; defaults to the page's.
 * @return {string}
 */
export function schemaTitle(schema, offered = null, language = readerLanguage()) {
	return text(offered?.title)
		?? configuredTitle(schema, language)
		?? String(schema?.title ?? '')
}

/**
 * The schemas with the ones an app offers its own create dialog for first, as
 * the schemas the linking apps are about; otherwise in their given order.
 *
 * @param {Array<object>} schemas The schemas.
 * @param {function(object): (object|null)} offeredFor `(schema) => entry|null`.
 * @return {Array<object>} A new array.
 */
export function offeredFirst(schemas, offeredFor) {
	const offered = []
	const rest = []
	for (const schema of schemas) {
		(offeredFor(schema) ? offered : rest).push(schema)
	}
	return [...offered, ...rest]
}

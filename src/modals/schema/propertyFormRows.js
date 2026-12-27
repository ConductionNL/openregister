/**
 * Conversions between a schema property's stored validation messages and
 * names per language, and the editable rows of the property form.
 *
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

/**
 * Whether a value is a plain object (not null, not an array).
 *
 * @param {unknown} value The value
 * @return {boolean} True for a plain object
 */
export function isPlainObject(value) {
	return Boolean(value) && typeof value === 'object' && !Array.isArray(value)
}

/**
 * The rows of one keyword's stored message: one row without a language for a
 * single string, one row per language for a map, none for anything else.
 *
 * @param {string} keyword The validation keyword
 * @param {unknown} message The stored message
 * @return {Array<{keyword: string, language: string, message: string}>} The rows
 */
function rowsOfMessage(keyword, message) {
	if (typeof message === 'string') {
		return [{ keyword, language: '', message }]
	}
	if (!isPlainObject(message)) return []
	return Object.entries(message).map(([language, text]) => ({
		keyword,
		language,
		message: typeof text === 'string' ? text : '',
	}))
}

/**
 * The stored validation messages as editable rows: one row per keyword and
 * language, and one row without a language for a message that is a single string.
 *
 * @spec openspec/specs/schema-validation-messages/spec.md#requirement-a-property-may-declare-its-own-validation-messages
 * @param {unknown} messages The stored `x-error-messages`
 * @return {Array<{keyword: string, language: string, message: string}>} The rows
 */
export function messageRowsOf(messages) {
	if (!isPlainObject(messages)) return []
	return Object.entries(messages).flatMap(([keyword, message]) =>
		rowsOfMessage(keyword, message),
	)
}

/**
 * The rows grouped per keyword: the messages per language and the message
 * without a language. Rows without a keyword or a message are left out.
 *
 * @param {Array<object>} rows The editable rows
 * @return {object} Per keyword, `{ languages, plain }`
 */
function messagesByKeyword(rows) {
	const byKeyword = {}
	for (const { keyword, language, message } of rows
		.map(trimmedRow)
		.filter(isFilledRow)) {
		byKeyword[keyword] ??= { languages: {}, plain: null }
		if (language === '') byKeyword[keyword].plain = message
		else byKeyword[keyword].languages[language] = message
	}
	return byKeyword
}

/**
 * A message row with its language and message trimmed and a keyword that is a string.
 *
 * @param {object} row The editable row
 * @return {{keyword: string, language: string, message: string}} The trimmed row
 */
function trimmedRow(row) {
	return {
		keyword: typeof row.keyword === 'string' ? row.keyword : '',
		language: (row.language || '').trim(),
		message: (row.message || '').trim(),
	}
}

/**
 * Whether a trimmed row has both a keyword and a message.
 *
 * @param {{keyword: string, message: string}} row The trimmed row
 * @return {boolean} True when it says something
 */
function isFilledRow(row) {
	return row.keyword !== '' && row.message !== ''
}

/**
 * The rows as `x-error-messages`: a keyword whose rows name languages gets a
 * map from language to message, a keyword with only a row without a language
 * gets that message as a single string. Null when no message is left.
 *
 * @spec openspec/specs/schema-validation-messages/spec.md#requirement-a-property-may-declare-its-own-validation-messages
 * @param {Array<object>} rows The editable rows
 * @return {object|null} The messages, or null for none
 */
export function errorMessagesOf(rows) {
	const entries = Object.entries(messagesByKeyword(rows)).map(
		([keyword, { languages, plain }]) => [
			keyword,
			Object.keys(languages).length > 0 ? languages : plain,
		],
	)
	return entries.length > 0 ? Object.fromEntries(entries) : null
}

/**
 * The name rows as `titles`: trimmed, without rows that miss a language or a
 * name. Null when none is left.
 *
 * @spec openspec/specs/schema-property-exploration/spec.md#requirement-a-property-can-carry-its-name-in-several-languages
 * @param {Array<{language: string, name: string}>} rows The editable rows
 * @return {object|null} Language code to name, or null for none
 */
export function titlesOf(rows) {
	const entries = rows
		.map((row) => [(row.language || '').trim(), (row.name || '').trim()])
		.filter(([language, name]) => language !== '' && name !== '')
	return entries.length > 0 ? Object.fromEntries(entries) : null
}

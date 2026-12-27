/**
 * The editable rows of the schema property editor for texts per language: the
 * validation messages (`x-error-messages`) and the names (`titles`). Plain
 * functions without Vue, so jest tests them.
 *
 * @spec openspec/specs/schema-validation-messages/spec.md#requirement-a-property-may-declare-its-own-validation-messages
 * @spec openspec/specs/schema-property-exploration/spec.md#requirement-a-property-can-carry-its-name-in-several-languages
 */

/**
 * Whether a value is a plain object, not an array or null.
 *
 * @param {object|string|null|undefined} value The value.
 * @return {boolean}
 */
function isPlainObject(value) {
	return Boolean(value) && typeof value === 'object' && !Array.isArray(value)
}

/**
 * A form text trimmed, '' for none.
 *
 * @param {string|null|undefined} value The form text.
 * @return {string}
 */
function trimmed(value) {
	return (value || '').trim()
}

/**
 * The rows of one keyword's stored message: one row without a language for a
 * single string, one row per language for a map.
 *
 * @param {string} keyword The validation keyword.
 * @param {string|object} message The stored message.
 * @return {Array<{keyword: string, language: string, message: string}>}
 */
function rowsOfMessage(keyword, message) {
	if (typeof message === 'string') {
		return [{ keyword, language: '', message }]
	}
	if (!isPlainObject(message)) {
		return []
	}
	return Object.entries(message).map(([language, text]) => ({
		keyword,
		language,
		message: typeof text === 'string' ? text : '',
	}))
}

/**
 * The stored validation messages as editable rows.
 *
 * @param {object|undefined} messages The stored `x-error-messages`.
 * @return {Array<{keyword: string, language: string, message: string}>}
 */
export function messageRowsFrom(messages) {
	if (!isPlainObject(messages)) {
		return []
	}
	return Object.entries(messages).flatMap(([keyword, message]) =>
		rowsOfMessage(keyword, message),
	)
}

/**
 * A row's keyword, '' when it is not a string.
 *
 * @param {{keyword: string|number|null}} row The row.
 * @return {string}
 */
function keywordOf(row) {
	return typeof row.keyword === 'string' ? row.keyword : ''
}

/**
 * The message rows grouped per keyword, without rows that miss a keyword or a message.
 *
 * @param {Array<object>} rows The rows.
 * @return {object} Per keyword: `languages` (language to message) and `plain`.
 */
function groupMessageRows(rows) {
	const byKeyword = {}
	for (const row of rows) {
		const keyword = keywordOf(row)
		const message = trimmed(row.message)
		if (!keyword || !message) {
			continue
		}
		byKeyword[keyword] ??= { languages: {}, plain: null }
		addMessage(byKeyword[keyword], trimmed(row.language), message)
	}
	return byKeyword
}

/**
 * Add one message to its keyword's group.
 *
 * @param {{languages: object, plain: string|null}} group The keyword's group.
 * @param {string} language The language, '' for none.
 * @param {string} message The message.
 * @return {void}
 */
function addMessage(group, language, message) {
	if (language === '') {
		group.plain = message
	} else {
		group.languages[language] = message
	}
}

/**
 * The rows as `x-error-messages`: a keyword whose rows name languages gets a
 * map from language to message, a keyword with only a row without a language
 * gets that message as a single string.
 *
 * @param {Array<object>} rows The rows.
 * @return {object|null} The messages, or null when none is left.
 */
export function messagesFromRows(rows) {
	const messages = {}
	for (const [keyword, { languages, plain }] of Object.entries(
		groupMessageRows(rows),
	)) {
		messages[keyword] = Object.keys(languages).length > 0 ? languages : plain
	}
	return Object.keys(messages).length > 0 ? messages : null
}

/**
 * The rows as `titles`: trimmed, without rows that miss a language or a name.
 *
 * @param {Array<{language: string, name: string}>} rows The rows.
 * @return {object|null} Language code to name, or null when none is left.
 */
export function titlesFromRows(rows) {
	const titles = {}
	for (const row of rows) {
		const language = trimmed(row.language)
		const name = trimmed(row.name)
		if (language !== '' && name !== '') {
			titles[language] = name
		}
	}
	return Object.keys(titles).length > 0 ? titles : null
}

/**
 * Set `key` on `target`, or remove it when the value is null.
 *
 * @param {object} target The property being edited.
 * @param {string} key The key.
 * @param {object|null} value The value.
 * @return {void}
 */
export function assignOrRemove(target, key, value) {
	if (value === null) {
		delete target[key]
		return
	}
	target[key] = value
}

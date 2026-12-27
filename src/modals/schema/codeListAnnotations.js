/**
 * The code-list annotations of a schema property, as the property editor reads
 * and writes them: `x-openregister-concepts`, `x-openregister-role` and
 * `x-openregister-help`. Plain functions without Vue, so jest tests them.
 *
 * An annotation is written only when it carries something. Writing an empty
 * block on every property would make every field look like a code list bound
 * to nothing, which is exactly the state the backend reads as a typo.
 *
 * @spec openspec/specs/skos-concept-registers/spec.md
 */

/**
 * A text value, or '' for none.
 *
 * @param {string|null|undefined} value The stored value.
 * @return {string}
 */
function text(value) {
	return value || ''
}

/**
 * A text value trimmed, or '' for none.
 *
 * @param {string|null|undefined} value The form value.
 * @return {string}
 */
function trimmed(value) {
	return text(value).trim()
}

/**
 * A form value trimmed, or undefined when the field is empty.
 *
 * @param {string} value The form value.
 * @return {string|undefined}
 */
function trimmedIfSet(value) {
	return value ? value.trim() : undefined
}

/**
 * Set `key` on `target` unless `value` is undefined.
 *
 * @param {object} target The object being built.
 * @param {string} key The key.
 * @param {string|number|boolean|object|undefined} value The value.
 * @return {void}
 */
function assignIf(target, key, value) {
	if (value !== undefined) {
		target[key] = value
	}
}

/**
 * The stored maximum depth as the form's text.
 *
 * @param {number|null|undefined} depth The stored depth.
 * @return {string}
 */
function depthText(depth) {
	return depth !== null && depth !== undefined ? String(depth) : ''
}

/**
 * The form's maximum depth as a number, or undefined when empty or not a number.
 *
 * @param {string|number|null|undefined} depth The form value.
 * @return {number|undefined}
 */
function depthNumber(depth) {
	if (depth === '' || depth === null || depth === undefined) {
		return undefined
	}
	const parsed = parseInt(depth, 10)
	return Number.isNaN(parsed) ? undefined : parsed
}

/**
 * The form state of a stored `x-openregister-concepts` block.
 *
 * @param {object|undefined} coded The stored block.
 * @return {object} The form's code-list configuration.
 */
export function codedConfigFrom(coded) {
	const block = coded || {}
	return {
		scheme: text(block.scheme),
		store: block.store === 'notation' ? 'notation' : 'uri',
		branch: text(block.branch),
		maxDepth: depthText(block.maxDepth),
		leafOnly: block.leafOnly === true,
		allowDeprecated: block.allowDeprecated === true,
		contextProperty: text(block.contextProperty),
		scoreProperty: text(Object(block.score).property),
	}
}

/**
 * The form's help texts from a stored `x-openregister-help`, which is either a
 * plain (Dutch) string or an object per language.
 *
 * @param {string|object|undefined} help The stored help.
 * @return {{nl: string, en: string}}
 */
export function helpTextsFrom(help) {
	if (typeof help === 'string') {
		return { nl: help, en: '' }
	}
	const perLanguage = help || {}
	return { nl: text(perLanguage.nl), en: text(perLanguage.en) }
}

/**
 * The optional keys of the concepts block, in the order they are written.
 *
 * @param {object} config The form's code-list configuration.
 * @return {object}
 */
function optionalCodedKeys(config) {
	const keys = {}
	assignIf(keys, 'branch', trimmedIfSet(config.branch))
	assignIf(keys, 'maxDepth', depthNumber(config.maxDepth))
	assignIf(keys, 'leafOnly', config.leafOnly ? true : undefined)
	assignIf(keys, 'allowDeprecated', config.allowDeprecated ? true : undefined)
	assignIf(keys, 'contextProperty', trimmedIfSet(config.contextProperty))
	const score = trimmedIfSet(config.scoreProperty)
	assignIf(keys, 'score', score === undefined ? undefined : { property: score })
	return keys
}

/**
 * The `x-openregister-concepts` block to write, or undefined without a scheme.
 *
 * @param {object} config The form's code-list configuration.
 * @return {object|undefined}
 */
export function conceptsAnnotation(config) {
	const scheme = trimmed(config.scheme)
	if (!scheme) {
		return undefined
	}
	return { scheme, store: config.store, ...optionalCodedKeys(config) }
}

/**
 * The `x-openregister-help` block to write, or undefined when both are empty.
 *
 * @param {string} nl The Dutch help text.
 * @param {string} en The English help text.
 * @return {{nl?: string, en?: string}|undefined}
 */
export function helpAnnotation(nl, en) {
	const help = {}
	assignIf(help, 'nl', trimmed(nl) || undefined)
	assignIf(help, 'en', trimmed(en) || undefined)
	return Object.keys(help).length ? help : undefined
}

/**
 * The maximum depth as a query value, or undefined when it is empty.
 *
 * @param {string|number|null|undefined} depth The form value.
 * @return {string|undefined}
 */
function depthParam(depth) {
	const value = depthText(depth)
	return value === '' ? undefined : value
}

/**
 * The tree read's optional query values, in the order they are sent.
 *
 * @param {object} config The form's code-list configuration.
 * @return {object}
 */
function treeOptions(config) {
	const options = {}
	assignIf(options, 'branch', trimmedIfSet(config.branch))
	assignIf(options, 'store', config.store || undefined)
	assignIf(options, 'maxDepth', depthParam(config.maxDepth))
	assignIf(options, 'leafOnly', config.leafOnly ? 'true' : undefined)
	assignIf(options, 'allowDeprecated', config.allowDeprecated ? 'true' : undefined)
	return options
}

/**
 * The query for reading the scheme's hierarchy with the declaration as written
 * in the form, or null without a scheme.
 *
 * @param {object} config The form's code-list configuration.
 * @return {URLSearchParams|null}
 */
export function conceptTreeParams(config) {
	const scheme = trimmed(config.scheme)
	if (!scheme) {
		return null
	}
	const params = new URLSearchParams({ scheme, tree: '1' })
	for (const [key, value] of Object.entries(treeOptions(config))) {
		params.set(key, value)
	}
	return params
}

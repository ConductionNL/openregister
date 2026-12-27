/**
 * Conversions between a schema property's code-list, role and help-text
 * annotations and the fields of the property form.
 *
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */
import { translate as t } from '@nextcloud/l10n'

/** The endpoint that answers a scheme's concepts as options or a tree. */
const VOCABULARY_OPTIONS_URL =
	'/index.php/apps/openregister/api/v1/vocabulary/options'

/**
 * Whether a form value is filled in: not empty, null or undefined.
 *
 * @param {unknown} value The value
 * @return {boolean} True when filled in
 */
function isFilled(value) {
	return value !== '' && value !== null && value !== undefined
}

/**
 * Which scheme and branch a stored code-list declaration reads, as form fields.
 *
 * @param {object} coded The stored `x-openregister-concepts`
 * @return {object} The scheme, store, branch and depth fields
 */
function codedSourceOf(coded) {
	return {
		scheme: coded.scheme || '',
		store: coded.store === 'notation' ? 'notation' : 'uri',
		branch: coded.branch || '',
		maxDepth: isFilled(coded.maxDepth) ? String(coded.maxDepth) : '',
	}
}

/**
 * The choice limits and linked properties of a stored declaration, as form fields.
 *
 * @param {object} coded The stored `x-openregister-concepts`
 * @return {object} The leaf, deprecation, context and score fields
 */
function codedOptionsOf(coded) {
	return {
		leafOnly: coded.leafOnly === true,
		allowDeprecated: coded.allowDeprecated === true,
		contextProperty: coded.contextProperty || '',
		scoreProperty: coded.score?.property || '',
	}
}

/**
 * The form fields of a stored code-list declaration; empty fields for none.
 *
 * @spec openspec/specs/skos-concept-registers/spec.md
 * @param {object|undefined} coded The stored `x-openregister-concepts`
 * @return {object} The form's coded configuration
 */
export function codedConfigOf(coded) {
	const declaration = coded || {}
	return { ...codedSourceOf(declaration), ...codedOptionsOf(declaration) }
}

/**
 * The stored help text as the Dutch and English form fields. A help text that
 * is a single string is the Dutch one.
 *
 * @spec openspec/specs/skos-concept-registers/spec.md
 * @param {unknown} help The stored `x-openregister-help`
 * @return {{nl: string, en: string}} The texts
 */
export function helpTextsOf(help) {
	if (typeof help === 'string') return { nl: help, en: '' }
	return { nl: help?.nl || '', en: help?.en || '' }
}

/**
 * Keep the entries whose value is set.
 *
 * @param {Array<Array>} entries Key and value pairs, the value null when unset
 * @return {object} The set entries
 */
function setEntries(entries) {
	return Object.fromEntries(entries.filter(([, value]) => value !== null))
}

/**
 * The maximum depth as a number, or null when it is empty or not a number.
 *
 * @param {unknown} maxDepth The form's depth field
 * @return {number|null} The depth
 */
function depthOf(maxDepth) {
	const depth = isFilled(maxDepth) ? parseInt(maxDepth, 10) : NaN
	return Number.isNaN(depth) ? null : depth
}

/**
 * A text trimmed, or null when nothing is left.
 *
 * @param {string|undefined} text The text
 * @return {string|null} The trimmed text
 */
function trimmedOrNull(text) {
	return (text || '').trim() || null
}

/**
 * The branch, depth and choice limits of the form's declaration.
 *
 * @param {object} config The form's coded configuration
 * @return {object} The limits that are set
 */
function conceptLimits(config) {
	return setEntries([
		['branch', config.branch ? config.branch.trim() : null],
		['maxDepth', depthOf(config.maxDepth)],
		['leafOnly', config.leafOnly ? true : null],
		['allowDeprecated', config.allowDeprecated ? true : null],
	])
}

/**
 * The context and score properties of the form's declaration.
 *
 * @param {object} config The form's coded configuration
 * @return {object} The links that are set
 */
function conceptLinks(config) {
	return setEntries([
		[
			'contextProperty',
			config.contextProperty ? config.contextProperty.trim() : null,
		],
		[
			'score',
			config.scoreProperty ? { property: config.scoreProperty.trim() } : null,
		],
	])
}

/**
 * The `x-openregister-concepts` the form declares, or undefined without a
 * scheme: an empty block would read as a code list bound to nothing.
 *
 * @spec openspec/specs/skos-concept-registers/spec.md
 * @param {object} config The form's coded configuration
 * @return {object|undefined} The declaration
 */
export function conceptsAnnotation(config) {
	const scheme = (config.scheme || '').trim()
	if (!scheme) return undefined
	return {
		scheme,
		store: config.store,
		...conceptLimits(config),
		...conceptLinks(config),
	}
}

/**
 * The `x-openregister-help` the form declares: the trimmed texts per language,
 * or undefined when both are empty.
 *
 * @spec openspec/specs/skos-concept-registers/spec.md
 * @param {string} nl The Dutch help text
 * @param {string} en The English help text
 * @return {object|undefined} The help texts
 */
export function helpAnnotation(nl, en) {
	const help = setEntries([
		['nl', trimmedOrNull(nl)],
		['en', trimmedOrNull(en)],
	])
	return Object.keys(help).length > 0 ? help : undefined
}

/**
 * The query of a concept-tree read for the declaration as written in the form.
 *
 * @spec openspec/specs/skos-concept-registers/spec.md
 * @param {object} config The form's coded configuration
 * @param {string} scheme The trimmed scheme URI
 * @return {URLSearchParams} The query
 */
export function conceptTreeParams(config, scheme) {
	return new URLSearchParams({
		scheme,
		tree: '1',
		...treeScope(config),
		...treeFlags(config),
	})
}

/**
 * The branch, store and depth of a concept-tree read.
 *
 * @param {object} config The form's coded configuration
 * @return {object} The query entries that are set
 */
function treeScope(config) {
	return setEntries([
		['branch', config.branch ? config.branch.trim() : null],
		['store', config.store || null],
		['maxDepth', isFilled(config.maxDepth) ? String(config.maxDepth) : null],
	])
}

/**
 * The leaf-only and deprecated flags of a concept-tree read.
 *
 * @param {object} config The form's coded configuration
 * @return {object} The query entries that are set
 */
function treeFlags(config) {
	return setEntries([
		['leafOnly', config.leafOnly ? 'true' : null],
		['allowDeprecated', config.allowDeprecated ? 'true' : null],
	])
}

/**
 * Read a scheme's concept tree through the options endpoint.
 *
 * @spec openspec/specs/skos-concept-registers/spec.md
 * @param {URLSearchParams} params The query
 * @return {Promise<{tree: Array, error: string}>} The tree, or why it could not be read
 */
export async function fetchConceptTree(params) {
	try {
		const response = await fetch(
			`${VOCABULARY_OPTIONS_URL}?${params.toString()}`,
			{
				headers: { Accept: 'application/json' },
			},
		)
		if (!response.ok) return { tree: [], error: unreadableSchemeMessage() }
		const body = await response.json()
		return { tree: body.tree || [], error: '' }
	} catch (err) {
		return { tree: [], error: String(err) }
	}
}

/**
 * The message shown when a concept scheme cannot be read.
 *
 * @return {string} The translated message
 */
function unreadableSchemeMessage() {
	return t('openregister', 'That concept scheme could not be read. Check the URI.')
}

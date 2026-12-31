/**
 * The facet settings of the schema property editor: the stored `facetable`
 * value read into the form, and the form written back. Plain functions
 * without Vue, so jest tests them.
 */
import { emptyFacetConfig } from './schemaPropertyForm.js'

/**
 * A stored text, '' for none.
 *
 * @param {string|null|undefined} value The stored text.
 * @return {string}
 */
function text(value) {
	return value || ''
}

/**
 * Whether a form text holds more than spaces.
 *
 * @param {string|null|undefined} value The form text.
 * @return {boolean}
 */
function filled(value) {
	return Boolean(value && value.trim())
}

/**
 * A form text trimmed, or null when it holds nothing.
 *
 * @param {string|null|undefined} value The form text.
 * @return {string|null}
 */
function trimmedOrNull(value) {
	return value?.trim() || null
}

/**
 * Whether a facet order is filled in.
 *
 * @param {string|number|null|undefined} order The form's order.
 * @return {boolean}
 */
export function isOrderSet(order) {
	return order !== '' && order !== null && order !== undefined
}

/**
 * The facet order to write: a number, or null for none.
 *
 * @param {string|number|null|undefined} order The form's order.
 * @return {number|null}
 */
function orderValue(order) {
	return isOrderSet(order) ? parseFloat(order) || null : null
}

/**
 * The form's facet configuration from a stored facetable object.
 *
 * @param {object} stored The stored facetable object.
 * @return {object}
 */
function facetConfigFrom(stored) {
	return {
		aggregated: stored.aggregated !== false,
		title: text(stored.title),
		description: text(stored.description),
		order: isOrderSet(stored.order) ? String(stored.order) : '',
	}
}

/**
 * The facet form state of a stored facetable value: `true`, an object, or off.
 *
 * @param {boolean|object|undefined} stored The stored facetable value.
 * @return {{enabled: boolean, config: object, type?: string, options?: object}}
 */
export function facetStateFrom(stored) {
	if (stored === true) {
		return { enabled: true, config: emptyFacetConfig() }
	}
	if (stored && typeof stored === 'object') {
		return {
			enabled: true,
			config: facetConfigFrom(stored),
			type: stored.type,
			options: stored.options,
		}
	}
	return { enabled: false, config: emptyFacetConfig() }
}

/**
 * Whether the facet form differs from the defaults, date settings aside.
 *
 * @param {object} config The form's facet configuration.
 * @return {boolean}
 */
export function isCustomFacetConfig(config) {
	return (
		!config.aggregated
		|| filled(config.title)
		|| filled(config.description)
		|| isOrderSet(config.order)
	)
}

/**
 * One custom date range to write, with only the bounds that are set.
 *
 * @param {{label: string, from: string, to: string}} row The form's range.
 * @return {object}
 */
function rangeOf(row) {
	const range = { label: row.label }
	if (row.from) range.from = row.from
	if (row.to) range.to = row.to
	return range
}

/**
 * The options of a date histogram facet.
 *
 * @param {object} form The date facet form.
 * @return {object}
 */
function histogramOptions(form) {
	const options = { interval: form.interval }
	if (form.format) {
		options.format = form.format
	}
	return options
}

/**
 * The options of a date range facet.
 *
 * @param {object} form The date facet form.
 * @return {object}
 */
function rangeOptions(form) {
	const options = { useDefaultRanges: form.useDefaultRanges }
	if (!form.useDefaultRanges && form.customRanges.length > 0) {
		options.ranges = form.customRanges.filter((r) => r.label).map(rangeOf)
	}
	return options
}

/**
 * The date faceting options for the chosen facet type.
 *
 * @param {{type: string, interval: string, format: string, useDefaultRanges: boolean, customRanges: Array<object>}} form The date facet form.
 * @return {object}
 */
export function dateOptionsOf(form) {
	if (form.type === 'date_histogram') {
		return histogramOptions(form)
	}
	if (form.type === 'date_range') {
		return rangeOptions(form)
	}
	return {}
}

/**
 * The date facet part of the facetable value: its type and any options.
 *
 * @param {string} dateType The facet type, '' or false for no date facet.
 * @param {object} options The date options.
 * @return {object}
 */
function dateFacetValue(dateType, options) {
	if (!dateType) {
		return {}
	}
	const value = { type: dateType }
	if (Object.keys(options).length > 0) {
		value.options = options
	}
	return value
}

/**
 * The stored facetable value: false when off, true for the defaults, else a
 * configuration object.
 *
 * @param {{enabled: boolean, config: object, dateType: string|boolean, dateOptions: object}} facet The facet form.
 * @return {boolean|object}
 */
export function facetableValueOf(facet) {
	if (!facet.enabled) {
		return false
	}
	if (!isCustomFacetConfig(facet.config) && !facet.dateType) {
		return true
	}
	return {
		aggregated: facet.config.aggregated,
		title: trimmedOrNull(facet.config.title),
		description: trimmedOrNull(facet.config.description),
		order: orderValue(facet.config.order),
		...dateFacetValue(facet.dateType, facet.dateOptions),
	}
}

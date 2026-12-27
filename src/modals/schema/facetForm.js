/**
 * Conversions between a schema property's stored `facetable` value and the
 * facet fields of the property form.
 *
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

/**
 * The facet fields of a stored facet configuration object.
 *
 * @spec openspec/specs/entity-management-modals/spec.md
 * @param {object} stored The stored `facetable` object
 * @return {{aggregated: boolean, title: string, description: string, order: string}} The fields
 */
export function facetConfigOf(stored) {
	return {
		aggregated: stored.aggregated !== false,
		title: stored.title || '',
		description: stored.description || '',
		order:
			stored.order !== null && stored.order !== undefined
				? String(stored.order)
				: '',
	}
}

/**
 * A text field trimmed, or null when nothing is left.
 *
 * @param {string|undefined} text The field
 * @return {string|null} The trimmed text
 */
function trimmedOrNull(text) {
	return text?.trim() || null
}

/**
 * The general facet settings to store: aggregation, title, description and order.
 *
 * @spec openspec/specs/entity-management-modals/spec.md
 * @param {object} config The form's facet fields
 * @param {boolean} hasOrder Whether an order is filled in
 * @return {object} The settings
 */
export function facetSettingsOf(config, hasOrder) {
	return {
		aggregated: config.aggregated,
		title: trimmedOrNull(config.title),
		description: trimmedOrNull(config.description),
		order: hasOrder ? parseFloat(config.order) || null : null,
	}
}

/**
 * Whether the facet fields differ from the defaults, date settings aside.
 *
 * @spec openspec/specs/entity-management-modals/spec.md
 * @param {object} config The form's facet fields
 * @param {boolean} hasOrder Whether an order is filled in
 * @return {boolean} True when a configuration object is needed
 */
export function isCustomFacet(config, hasOrder) {
	return (
		!config.aggregated
		|| Boolean(trimmedOrNull(config.title))
		|| Boolean(trimmedOrNull(config.description))
		|| hasOrder
	)
}

/**
 * One custom date range to store: its label and the bounds that are set.
 *
 * @param {{label: string, from: string, to: string}} range The form's range
 * @return {object} The stored range
 */
function storedRange(range) {
	const stored = { label: range.label }
	if (range.from) stored.from = range.from
	if (range.to) stored.to = range.to
	return stored
}

/**
 * The options of a date-range facet: whether it uses the default ranges, and
 * otherwise the custom ranges that have a label.
 *
 * @param {object} form The date facet fields
 * @return {object} The options
 */
function dateRangeOptions(form) {
	const options = { useDefaultRanges: form.useDefaultRanges }
	if (!form.useDefaultRanges && form.customRanges.length > 0) {
		options.ranges = form.customRanges
			.filter((range) => range.label)
			.map(storedRange)
	}
	return options
}

/**
 * The options of a date-histogram facet: its interval and, when set, its format.
 *
 * @param {object} form The date facet fields
 * @return {object} The options
 */
function dateHistogramOptions(form) {
	return form.format
		? { interval: form.interval, format: form.format }
		: { interval: form.interval }
}

/**
 * The date faceting options for the chosen facet type; none for another type.
 *
 * @spec openspec/specs/entity-management-modals/spec.md
 * @param {{type: string, interval: string, format: string, useDefaultRanges: boolean, customRanges: Array}} form The date facet fields
 * @return {object} The options
 */
export function dateFacetOptions(form) {
	if (form.type === 'date_histogram') return dateHistogramOptions(form)
	if (form.type === 'date_range') return dateRangeOptions(form)
	return {}
}

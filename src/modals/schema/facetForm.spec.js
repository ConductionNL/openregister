/*!
 * The facet settings of the schema property editor, read and written.
 *
 * @spec exclude Client-side schema property form handling.
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import {
	dateOptionsOf,
	facetableValueOf,
	facetStateFrom,
	isCustomFacetConfig,
	isOrderSet,
} from './facetForm.js'
import { emptyFacetConfig } from './schemaPropertyForm.js'

const DEFAULTS = { aggregated: true, title: '', description: '', order: '' }

describe('facetStateFrom', () => {
	it('reads true, an object and off', () => {
		expect(facetStateFrom(true)).toEqual({
			enabled: true,
			config: emptyFacetConfig(),
		})
		expect(
			facetStateFrom({
				aggregated: false,
				title: 'Jaar',
				order: 0,
				type: 'date_histogram',
				options: { interval: 'year' },
			}),
		).toEqual({
			enabled: true,
			config: {
				aggregated: false,
				title: 'Jaar',
				description: '',
				order: '0',
			},
			type: 'date_histogram',
			options: { interval: 'year' },
		})
		expect(facetStateFrom(false)).toEqual({
			enabled: false,
			config: emptyFacetConfig(),
		})
	})
})

describe('isCustomFacetConfig and isOrderSet', () => {
	it('tells a changed form from the defaults', () => {
		expect(isCustomFacetConfig(DEFAULTS)).toBe(false)
		expect(isCustomFacetConfig({ ...DEFAULTS, title: '  ' })).toBe(false)
		expect(isCustomFacetConfig({ ...DEFAULTS, aggregated: false })).toBe(true)
		expect(isCustomFacetConfig({ ...DEFAULTS, description: 'x' })).toBe(true)
		expect(isCustomFacetConfig({ ...DEFAULTS, order: 0 })).toBe(true)
		expect(isOrderSet('')).toBe(false)
		expect(isOrderSet(null)).toBe(false)
		expect(isOrderSet('2')).toBe(true)
	})
})

describe('dateOptionsOf', () => {
	const form = {
		interval: 'month',
		format: '',
		useDefaultRanges: false,
		customRanges: [
			{ label: 'Q1', from: '01', to: '' },
			{ label: '', from: '02', to: '03' },
		],
	}

	it('gives the histogram interval and a format when set', () => {
		expect(dateOptionsOf({ ...form, type: 'date_histogram' })).toEqual({
			interval: 'month',
		})
		expect(
			dateOptionsOf({ ...form, type: 'date_histogram', format: 'Y' }),
		).toEqual({ interval: 'month', format: 'Y' })
	})

	it('gives the custom ranges with a label and only their set bounds', () => {
		expect(dateOptionsOf({ ...form, type: 'date_range' })).toEqual({
			useDefaultRanges: false,
			ranges: [{ label: 'Q1', from: '01' }],
		})
		expect(
			dateOptionsOf({ ...form, type: 'date_range', useDefaultRanges: true }),
		).toEqual({ useDefaultRanges: true })
	})

	it('gives nothing for another type', () => {
		expect(dateOptionsOf({ ...form, type: '' })).toEqual({})
	})
})

describe('facetableValueOf', () => {
	it('writes false when off and true for the defaults', () => {
		expect(facetableValueOf({ enabled: false, config: DEFAULTS })).toBe(false)
		expect(
			facetableValueOf({ enabled: true, config: DEFAULTS, dateType: false }),
		).toBe(true)
	})

	it('writes the configuration with the date type and options', () => {
		expect(
			facetableValueOf({
				enabled: true,
				config: {
					aggregated: true,
					title: ' T ',
					description: '',
					order: 'x',
				},
				dateType: 'date_histogram',
				dateOptions: { interval: 'day' },
			}),
		).toEqual({
			aggregated: true,
			title: 'T',
			description: null,
			order: null,
			type: 'date_histogram',
			options: { interval: 'day' },
		})
		expect(
			facetableValueOf({
				enabled: true,
				config: { ...DEFAULTS, order: '4' },
				dateType: '',
				dateOptions: {},
			}),
		).toEqual({ aggregated: true, title: null, description: null, order: 4 })
	})
})

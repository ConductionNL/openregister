/**
 * The conversions between a property's stored facet value and the facet form.
 *
 * @spec openspec/specs/entity-management-modals/spec.md
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */
import {
	dateFacetOptions,
	facetConfigOf,
	facetSettingsOf,
	isCustomFacet,
} from './facetForm.js'

describe('facetForm reading a stored facet', () => {
	it('reads the fields, aggregating unless switched off', () => {
		expect(facetConfigOf({ title: 'Kind', order: 0 })).toEqual({
			aggregated: true,
			title: 'Kind',
			description: '',
			order: '0',
		})
		expect(facetConfigOf({ aggregated: false, order: null })).toMatchObject({
			aggregated: false,
			order: '',
		})
	})
})

describe('facetForm writing the settings', () => {
	it('stores trimmed texts and the order as a number, or null', () => {
		expect(
			facetSettingsOf(
				{
					aggregated: true,
					title: ' Kind ',
					description: '  ',
					order: '2.5',
				},
				true,
			),
		).toEqual({ aggregated: true, title: 'Kind', description: null, order: 2.5 })
		expect(
			facetSettingsOf({ aggregated: false, order: 'x' }, true).order,
		).toBeNull()
		expect(
			facetSettingsOf({ aggregated: true, order: '3' }, false).order,
		).toBeNull()
	})

	it('needs a configuration object only when a field differs from the defaults', () => {
		const defaults = { aggregated: true, title: '', description: '' }
		expect(isCustomFacet(defaults, false)).toBe(false)
		expect(isCustomFacet({ ...defaults, title: '  ' }, false)).toBe(false)
		expect(isCustomFacet({ ...defaults, aggregated: false }, false)).toBe(true)
		expect(isCustomFacet({ ...defaults, description: 'Why' }, false)).toBe(true)
		expect(isCustomFacet(defaults, true)).toBe(true)
	})
})

describe('facetForm date options', () => {
	const form = {
		type: 'date_histogram',
		interval: 'month',
		format: '',
		useDefaultRanges: true,
		customRanges: [],
	}

	it('stores the interval of a histogram, and its format when set', () => {
		expect(dateFacetOptions(form)).toEqual({ interval: 'month' })
		expect(dateFacetOptions({ ...form, format: 'Y-m' })).toEqual({
			interval: 'month',
			format: 'Y-m',
		})
	})

	it('stores the custom ranges that have a label, with the bounds that are set', () => {
		expect(
			dateFacetOptions({
				...form,
				type: 'date_range',
				useDefaultRanges: false,
				customRanges: [
					{ label: 'Old', from: '', to: '2020-01-01' },
					{ label: '', from: '2020-01-01', to: '' },
				],
			}),
		).toEqual({
			useDefaultRanges: false,
			ranges: [{ label: 'Old', to: '2020-01-01' }],
		})
		expect(dateFacetOptions({ ...form, type: 'date_range' })).toEqual({
			useDefaultRanges: true,
		})
	})

	it('has no options for another facet type', () => {
		expect(dateFacetOptions({ ...form, type: 'terms' })).toEqual({})
	})
})

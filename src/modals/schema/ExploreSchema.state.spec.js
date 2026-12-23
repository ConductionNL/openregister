/*!
 * The schema explorer's own state: its initial data, what closing the dialog
 * resets (and the page size it keeps), the filter select options and how an
 * example value is shown. Runs on the options object against a synthetic `this`.
 *
 * @spec exclude Client-side schema explorer state and display helpers.
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import ExploreSchema from './ExploreSchema.vue'

jest.mock('../../store/store.js', () => ({
	__esModule: true,
	navigationStore: {},
	schemaStore: { schemaItem: null, getSchemaStats: jest.fn() },
}))
jest.mock('@nextcloud/vue', () => ({}))
jest.mock('@nextcloud/l10n', () => ({
	translate: (app, s) => s,
	translatePlural: (app, s) => s,
}))
jest.mock('vue-material-design-icons/Check.vue', () => ({}))
jest.mock('vue-material-design-icons/DatabaseSearch.vue', () => ({}))
jest.mock('vue-material-design-icons/Refresh.vue', () => ({}))
jest.mock('../../components/PaginationComponent.vue', () => ({}))
jest.mock('../../components/SchemaStatsBlock.vue', () => ({}))

const INITIAL = {
	loading: false,
	error: null,
	success: false,
	explorationData: null,
	selectedProperties: [],
	selectedPropertiesConfig: {},
	propertyFilter: '',
	confidenceFilter: 'all',
	typeFilter: 'all',
	showOnlySelected: false,
	currentPage: 1,
	itemsPerPage: 10,
	analysisStarted: false,
	objectCount: 0,
	objectStats: null,
}

describe('ExploreSchema — state', () => {
	it('starts with no analysis, no filter and ten suggestions per page', () => {
		expect(ExploreSchema.data()).toEqual(INITIAL)
	})

	it('hands every instance its own lists', () => {
		const first = ExploreSchema.data()
		first.selectedProperties.push('title')
		first.selectedPropertiesConfig.title = {}
		expect(ExploreSchema.data().selectedProperties).toEqual([])
		expect(ExploreSchema.data().selectedPropertiesConfig).toEqual({})
	})

	it('resets everything but the page size when the dialog closes', () => {
		const ctx = {
			loading: true,
			error: 'boom',
			success: true,
			explorationData: { suggestions: [] },
			selectedProperties: ['title'],
			selectedPropertiesConfig: { title: {} },
			propertyFilter: 'ti',
			confidenceFilter: 'high',
			typeFilter: 'new',
			showOnlySelected: true,
			currentPage: 3,
			itemsPerPage: 25,
			analysisStarted: true,
			objectCount: 12,
			objectStats: { total: 12 },
		}
		ExploreSchema.methods.resetDialog.call(ctx)
		expect(ctx).toEqual({ ...INITIAL, itemsPerPage: 25 })
	})
})

describe('ExploreSchema — filter options', () => {
	const ctx = { t: (app, s) => s }

	it('offers every confidence level, keyed by its value', () => {
		expect(ExploreSchema.computed.confidenceFilterOptions.call(ctx)).toEqual([
			{ label: 'All confidence levels', value: 'all', key: 'all' },
			{ label: 'High confidence', value: 'high', key: 'high' },
			{ label: 'Medium confidence', value: 'medium', key: 'medium' },
			{ label: 'Low confidence', value: 'low', key: 'low' },
		])
	})

	it('offers all, new and existing, keyed by their value', () => {
		expect(ExploreSchema.computed.typeFilterOptions.call(ctx)).toEqual([
			{ label: 'All', value: 'all', key: 'all' },
			{ label: 'New properties', value: 'new', key: 'new' },
			{ label: 'Existing improvements', value: 'existing', key: 'existing' },
		])
	})
})

describe('ExploreSchema — formatExample', () => {
	const format = (value) => ExploreSchema.methods.formatExample(value)

	it('shows null and undefined as null, and any object as {object}', () => {
		expect(format(null)).toBe('null')
		expect(format(undefined)).toBe('null')
		expect(format({ a: 1 })).toBe('{object}')
		expect(format([1, 2])).toBe('{object}')
	})

	it('cuts a string longer than 20 characters, and keeps a short one', () => {
		expect(format('abcdefghijklmnopqrstuvwxyz')).toBe('abcdefghijklmnopqrst...')
		expect(format('abcdefghijklmnopqrst')).toBe('abcdefghijklmnopqrst')
	})

	it('never cuts a number or boolean', () => {
		expect(format(1e21)).toBe('1e+21')
		expect(format(false)).toBe('false')
	})
})

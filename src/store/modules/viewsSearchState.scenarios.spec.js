/**
 * The saved-view scenarios of frontend-store-client-state, each asserted as
 * the spec words it: applyView applies what a view carries and nothing else,
 * createViewFromSearchState captures the live search state with defaults.
 *
 * @spec openspec/specs/frontend-store-client-state/spec.md
 */
import { createPinia, setActivePinia } from 'pinia'
import { useViewsStore } from './views.js'

const SETTERS = [
	'setSelectedRegisters',
	'setSelectedSchemas',
	'setSource',
	'setSearchTerms',
	'setFacetFilters',
	'setEnabledFacets',
	'setAdvancedFilters',
	'setPagination',
	'setSorting',
	'setColumns',
]

/**
 * A search store double whose setters are jest mocks.
 *
 * @return {object} The double.
 */
function searchStoreDouble() {
	return Object.fromEntries(SETTERS.map((name) => [name, jest.fn()]))
}

/**
 * The setters a double saw called, by name.
 *
 * @param {object} store The double.
 * @return {Array<string>} The names.
 */
function calledSetters(store) {
	return SETTERS.filter((name) => store[name].mock.calls.length > 0)
}

beforeEach(() => {
	setActivePinia(createPinia())
})

describe('saved views on the search store', () => {
	it('applying a complete saved view calls every setter with its value and makes it active', () => {
		const configuration = {
			registers: [1, 2],
			schemas: [3],
			source: 'database',
			searchTerms: ['paspoort'],
			facetFilters: { status: ['open'] },
			enabledFacets: { status: true },
			advancedFilters: { owner: 'me' },
			pagination: { page: 2, limit: 50 },
			sorting: { title: 'asc' },
			columns: { title: true },
		}
		const view = { id: 7, configuration }
		const store = useViewsStore()
		const search = searchStoreDouble()

		store.applyView(view, search)

		expect(search.setSelectedRegisters).toHaveBeenCalledWith([1, 2])
		expect(search.setSelectedSchemas).toHaveBeenCalledWith([3])
		expect(search.setSource).toHaveBeenCalledWith('database')
		expect(search.setSearchTerms).toHaveBeenCalledWith(['paspoort'])
		expect(search.setFacetFilters).toHaveBeenCalledWith({ status: ['open'] })
		expect(search.setEnabledFacets).toHaveBeenCalledWith({ status: true })
		expect(search.setAdvancedFilters).toHaveBeenCalledWith({ owner: 'me' })
		expect(search.setPagination).toHaveBeenCalledWith({ page: 2, limit: 50 })
		expect(search.setSorting).toHaveBeenCalledWith({ title: 'asc' })
		expect(search.setColumns).toHaveBeenCalledWith({ title: true })
		expect(store.activeView).toEqual(view)
	})

	it('a partial configuration applies only the facets it carries', () => {
		const store = useViewsStore()
		const search = searchStoreDouble()

		store.applyView(
			{
				id: 8,
				configuration: { registers: [4], searchTerms: ['vergunning'] },
			},
			search,
		)

		expect(calledSetters(search)).toEqual([
			'setSelectedRegisters',
			'setSearchTerms',
		])
		expect(search.setSelectedRegisters).toHaveBeenCalledWith([4])
		expect(search.setSearchTerms).toHaveBeenCalledWith(['vergunning'])
	})

	it('capturing the current search state carries the metadata and mirrors every selector', () => {
		const store = useViewsStore()
		const state = {
			selectedRegisters: [1],
			selectedSchemas: [2],
			source: 'graphql',
			searchTerms: ['q'],
			facetFilters: { a: 1 },
			enabledFacets: { b: true },
			advancedFilters: { c: 'd' },
			pagination: { page: 4, limit: 25 },
			sorting: { created: 'desc' },
			columns: { name: true },
		}

		const view = store.createViewFromSearchState(state, {
			name: 'My view',
			description: 'desc',
			isDefault: false,
			isPublic: true,
		})

		expect(view).toEqual({
			name: 'My view',
			description: 'desc',
			isDefault: false,
			isPublic: true,
			configuration: {
				registers: [1],
				schemas: [2],
				source: 'graphql',
				searchTerms: ['q'],
				facetFilters: { a: 1 },
				enabledFacets: { b: true },
				advancedFilters: { c: 'd' },
				pagination: { page: 4, limit: 25 },
				sorting: { created: 'desc' },
				columns: { name: true },
			},
		})
	})

	it('empty selectors fall back to auto, the first page of 20, empty lists and empty objects', () => {
		const store = useViewsStore()

		const view = store.createViewFromSearchState(
			{},
			{ name: 'Blank', description: '', isDefault: false, isPublic: false },
		)

		expect(view.configuration).toEqual({
			registers: [],
			schemas: [],
			source: 'auto',
			searchTerms: [],
			facetFilters: {},
			enabledFacets: {},
			advancedFilters: {},
			pagination: { page: 1, limit: 20 },
			sorting: {},
			columns: {},
		})
	})
})

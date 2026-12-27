import eventBus from '../eventBus.js'
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Client-side route sync shared by the list sidebars.
 */
import { routeBoundFilters, selectedScope } from './routeBoundFilters.js'

const mockRegisterStore = {
	registerItem: { id: 1 },
	registerList: [],
	refreshRegisterList: jest.fn(),
	setRegisterItem: jest.fn(),
}
const mockSchemaStore = {
	schemaItem: { id: 2 },
	schemaList: [],
	refreshSchemaList: jest.fn(),
	setSchemaItem: jest.fn(),
}
jest.mock('../store/store.js', () => ({
	get registerStore() {
		return mockRegisterStore
	},
	get schemaStore() {
		return mockSchemaStore
	},
}))

/**
 * A sidebar instance carrying the mixin methods for a route.
 *
 * @param {string} routePath the path the user is on
 * @param {object} extra extra members
 * @return {object} the instance
 */
function sidebar(routePath, extra = {}) {
	const m = routeBoundFilters('/objects')
	return {
		...m.methods,
		$route: { path: routePath, query: {} },
		$router: { replace: jest.fn() },
		applyFilters: jest.fn(),
		applyQueryParamsFromRoute: jest.fn(),
		buildQueryFromState: jest.fn(() => ({ a: '1' })),
		clearAllFilters: jest.fn(),
		...extra,
	}
}

describe('routeBoundFilters', () => {
	beforeEach(() => {
		jest.clearAllMocks()
		jest.useRealTimers()
		mockRegisterStore.registerList = []
		mockSchemaStore.schemaList = []
	})

	it('reports the picked register and schema', () => {
		expect(selectedScope()).toEqual({ register: { id: 1 }, schema: { id: 2 } })
	})

	it('exposes the stores to watch paths', () => {
		const m = routeBoundFilters('/objects')
		expect(m.computed.registerStore()).toBe(mockRegisterStore)
		expect(m.computed.schemaStore()).toBe(mockSchemaStore)
	})

	it('re-reads the URL query only on its own route', () => {
		const m = routeBoundFilters('/objects')
		const handler = m.watch['$route.query'].handler
		const own = sidebar('/objects')
		handler.call(own)
		expect(own.applyQueryParamsFromRoute).toHaveBeenCalledTimes(1)
		const other = sidebar('/elsewhere')
		handler.call(other)
		expect(other.applyQueryParamsFromRoute).not.toHaveBeenCalled()
	})

	it('applies the filters when the picked register or schema changes', () => {
		const m = routeBoundFilters('/objects')
		const s = sidebar('/objects')
		m.watch['registerStore.registerItem'].call(s)
		m.watch['schemaStore.schemaItem'].call(s)
		expect(s.applyFilters).toHaveBeenCalledTimes(2)
	})

	it('loads the picker lists only while they are empty', () => {
		const s = sidebar('/objects')
		s.refreshEmptyScopeLists()
		expect(mockRegisterStore.refreshRegisterList).toHaveBeenCalledTimes(1)
		expect(mockSchemaStore.refreshSchemaList).toHaveBeenCalledTimes(1)
		mockRegisterStore.registerList = [{ id: 1 }]
		mockSchemaStore.schemaList = [{ id: 2 }]
		s.refreshEmptyScopeLists()
		expect(mockRegisterStore.refreshRegisterList).toHaveBeenCalledTimes(1)
		expect(mockSchemaStore.refreshSchemaList).toHaveBeenCalledTimes(1)
	})

	it('mirrors the filtered count the list announces', () => {
		const s = sidebar('/objects', { filteredCount: 0 })
		s.listenFilteredCount('test-count-event')
		eventBus.emit('test-count-event', 7)
		expect(s.filteredCount).toBe(7)
	})

	it('clears the schema when another register is picked', () => {
		const s = sidebar('/objects')
		s.handleRegisterChange({ id: 9 })
		expect(mockRegisterStore.setRegisterItem).toHaveBeenCalledWith({ id: 9 })
		expect(mockSchemaStore.setSchemaItem).toHaveBeenCalledWith(null)
		expect(s.applyFilters).toHaveBeenCalledTimes(1)
	})

	it('applies a picked schema', () => {
		const s = sidebar('/objects')
		s.handleSchemaChange({ id: 4 })
		expect(mockSchemaStore.setSchemaItem).toHaveBeenCalledWith({ id: 4 })
		expect(s.applyFilters).toHaveBeenCalledTimes(1)
	})

	it('debounces text filters by 500 ms', () => {
		jest.useFakeTimers()
		const s = sidebar('/objects')
		s.debouncedApplyFilters()
		s.debouncedApplyFilters()
		jest.advanceTimersByTime(499)
		expect(s.applyFilters).not.toHaveBeenCalled()
		jest.advanceTimersByTime(1)
		expect(s.applyFilters).toHaveBeenCalledTimes(1)
	})

	it('aliases clearFilters to clearAllFilters', () => {
		const s = sidebar('/objects')
		s.clearFilters()
		expect(s.clearAllFilters).toHaveBeenCalledTimes(1)
	})

	it('writes the state to the URL query only when it differs and the route is its own', () => {
		const s = sidebar('/objects')
		s.updateRouteQueryFromState()
		expect(s.$router.replace).toHaveBeenCalledWith({
			path: '/objects',
			query: { a: '1' },
		})

		const same = sidebar('/objects')
		same.$route.query = { a: '1' }
		same.updateRouteQueryFromState()
		expect(same.$router.replace).not.toHaveBeenCalled()

		const other = sidebar('/elsewhere')
		other.updateRouteQueryFromState()
		expect(other.buildQueryFromState).not.toHaveBeenCalled()
		expect(other.$router.replace).not.toHaveBeenCalled()
	})
})

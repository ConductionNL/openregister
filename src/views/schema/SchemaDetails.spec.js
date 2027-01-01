/*!
 * The schema detail page: its loading and error states, the header actions,
 * the tabs, the statistics it loads for the schema and the table it renders
 * from them, and the property selection toggle.
 *
 * @spec exclude Client-side schema detail page state.
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import { flushPromises, mount } from '@vue/test-utils'
import SchemaDetails from './SchemaDetails.vue'

jest.mock('@nextcloud/l10n', () => ({
	translate: (app, text) => text,
	translatePlural: (app, one, many) => many,
}))
// The compiled component binds `@nextcloud/vue` and `vue` to one variable, so
// the library stand-ins have to be reachable through `vue` as well.
jest.mock('@nextcloud/vue', () => mockLibrary())
jest.mock('vue', () => ({ ...jest.requireActual('vue'), ...mockLibrary() }))
jest.mock('../../components/schema/SchemaDraftBar.vue', () => ({
	name: 'SchemaDraftBar',
	props: ['schema'],
	emits: ['editDraft'],
	render: () => null,
}))
jest.mock('../register/DetailChartGrid.vue', () => ({
	name: 'DetailChartGrid',
	props: [
		'chartData',
		'distributionKey',
		'distributionTitle',
		'auditOptions',
		'distributionOptions',
		'sizeOptions',
	],
	render: () => null,
}))
jest.mock('../schemas/SchemaWorkflowTab.vue', () => ({
	name: 'SchemaWorkflowTab',
	props: ['schema'],
	render: () => null,
}))
jest.mock('./CalendarProviderTab.vue', () => ({
	name: 'CalendarProviderTab',
	props: ['schema'],
	render: () => null,
}))
jest.mock('./SchemaRulesTab.vue', () => ({
	name: 'SchemaRulesTab',
	props: ['schema'],
	render: () => null,
}))
jest.mock('./SchemaRightsTab.vue', () => ({
	name: 'SchemaRightsTab',
	props: ['schema'],
	render: () => null,
}))
jest.mock('../../components/audit/EntityChangesList.vue', () => ({
	name: 'EntityChangesList',
	props: ['kind', 'entityId'],
	render: () => null,
}))
jest.mock('@nextcloud/auth', () => ({
	getCurrentUser: jest.fn(() => ({ uid: 'admin', isAdmin: true })),
}))
jest.mock('./SchemaIndexesTab.vue', () => ({
	name: 'SchemaIndexesTab',
	props: ['schema'],
	render: () => null,
}))
jest.mock('./SchemaMigrationsTab.vue', () => ({
	name: 'SchemaMigrationsTab',
	props: ['schema'],
	render: () => null,
}))
jest.mock('../../store/store.js', () => ({
	dashboardStore: {
		loading: false,
		error: null,
		chartData: {},
		fetchAllChartData: jest.fn(),
	},
	navigationStore: { setModal: jest.fn(), setDialog: jest.fn() },
	schemaStore: {
		schemaItem: null,
		schemaPropertyKey: null,
		setDraftMode: jest.fn(),
		setSchemaPropertyKey: jest.fn(),
		downloadSchema: jest.fn(),
		getSchema: jest.fn(),
		getSchemaStats: jest.fn(),
	},
}))

/**
 * The library components the page uses, as golden stand-ins.
 *
 * @return {object} The components
 */
function mockLibrary() {
	const library = jest
		.requireActual('../../../tests/unit/support/ncGolden.js')
		.ncLibrary()
	const names = [
		'NcActionButton',
		'NcActions',
		'NcAppContent',
		'NcEmptyContent',
		'NcLoadingIcon',
	]
	const { h } = jest.requireActual('vue')
	return {
		...Object.fromEntries(names.map((name) => [name, library[name]])),
		NcActionButton: {
			name: 'NcActionButton',
			emits: ['click'],
			render() {
				return h(
					'button',
					{ class: 'actionButton', onClick: () => this.$emit('click') },
					this.$slots.default?.(),
				)
			},
		},
	}
}

const { dashboardStore, navigationStore, schemaStore } = jest.requireMock(
	'../../store/store.js',
)

const SCHEMA = { id: 12, title: 'Person', description: 'A natural person' }

/**
 * Mount the page and let its mount-time loads finish.
 *
 * @param {object} [route] The current route, when the page is opened by URL
 * @return {Promise<object>} The wrapper
 */
async function mountPage(route = undefined) {
	const options = route
		? { global: { config: { globalProperties: { $route: route } } } }
		: {}
	const wrapper = mount(SchemaDetails, options)
	await flushPromises()
	return wrapper
}

/**
 * The header action button whose text matches.
 *
 * @param {object} wrapper The page
 * @param {string} text The button text
 * @return {object} The button wrapper
 */
function action(wrapper, text) {
	return wrapper
		.findAllComponents({ name: 'NcActionButton' })
		.find((button) => button.text().trim() === text)
}

/**
 * The tab button whose text matches.
 *
 * @param {object} wrapper The page
 * @param {string} text The tab label
 * @return {object} The button wrapper
 */
function tab(wrapper, text) {
	return wrapper
		.findAll('button.tabButton')
		.find((button) => button.text().trim() === text)
}

/**
 * The statistics table as rows of cell texts.
 *
 * @param {object} wrapper The page
 * @return {Array<Array<string>>} The body rows
 */
function statsRows(wrapper) {
	return wrapper
		.findAll('table.schemaStats tbody tr')
		.map((row) => row.findAll('td').map((cell) => cell.text().trim()))
}

let consoleError

beforeEach(() => {
	jest.clearAllMocks()
	dashboardStore.loading = false
	dashboardStore.error = null
	dashboardStore.chartData = { auditTrailActions: { labels: ['create'] } }
	schemaStore.schemaItem = { ...SCHEMA }
	schemaStore.schemaPropertyKey = null
	schemaStore.getSchemaStats.mockResolvedValue(null)
	schemaStore.getSchema.mockImplementation(async (id) => {
		schemaStore.schemaItem = { ...SCHEMA, id: Number(id) }
		return schemaStore.schemaItem
	})
	consoleError = jest.spyOn(console, 'error').mockImplementation(() => {})
})

afterEach(() => {
	consoleError.mockRestore()
})

describe('SchemaDetails states', () => {
	it('shows only the loading state while the dashboard loads', async () => {
		dashboardStore.loading = true
		const wrapper = await mountPage()

		expect(wrapper.find('[data-stub="empty"]').text()).toBe(
			'Loading… | Loading schema statistics…',
		)
		expect(wrapper.find('h2.pageHeader').exists()).toBe(false)
	})

	it('shows the dashboard error instead of the page', async () => {
		dashboardStore.error = 'Server unreachable'
		const wrapper = await mountPage()

		expect(wrapper.find('[data-stub="empty"]').text()).toBe(
			'Error | Server unreachable',
		)
		expect(wrapper.find('h2.pageHeader').exists()).toBe(false)
	})

	it('titles the page with the schema and shows its description on the dashboard tab', async () => {
		const wrapper = await mountPage()

		expect(wrapper.find('h2.pageHeader').text()).toBe('Person')
		expect(wrapper.find('.dashboardContent').text()).toContain(
			'A natural person',
		)
		expect(
			wrapper.findComponent({ name: 'SchemaDraftBar' }).props('schema'),
		).toEqual(SCHEMA)
	})
})

describe('SchemaDetails loading', () => {
	it('loads the chart data when none is loaded yet, and the stats of the schema', async () => {
		dashboardStore.chartData = {}
		schemaStore.getSchemaStats.mockResolvedValue({ registers: 2 })
		const wrapper = await mountPage()

		expect(dashboardStore.fetchAllChartData).toHaveBeenCalledTimes(1)
		expect(schemaStore.getSchemaStats).toHaveBeenCalledWith(12)
		expect(wrapper.vm.schemaStats).toEqual({ registers: 2 })
		expect(wrapper.vm.statsLoading).toBe(false)
		expect(wrapper.vm.statsError).toBe(null)
	})

	it('reads the stats while the charts are still loading, not after them', async () => {
		dashboardStore.chartData = {}
		let chartsDone
		dashboardStore.fetchAllChartData.mockReturnValueOnce(
			new Promise((resolve) => {
				chartsDone = resolve
			}),
		)
		schemaStore.getSchemaStats.mockResolvedValue({ registers: 2 })
		const wrapper = await mountPage()

		expect(schemaStore.getSchemaStats).toHaveBeenCalledWith(12)
		expect(wrapper.vm.schemaStats).toEqual({ registers: 2 })
		chartsDone()
	})

	it('keeps chart data that is already loaded', async () => {
		await mountPage()

		expect(dashboardStore.fetchAllChartData).not.toHaveBeenCalled()
	})

	it("loads the chart data when every chart key is still empty (the store's initial state)", async () => {
		dashboardStore.chartData = {
			auditTrailActions: null,
			objectsByRegister: null,
			objectsBySize: null,
		}
		await mountPage()

		expect(dashboardStore.fetchAllChartData).toHaveBeenCalledTimes(1)
	})

	it('fetches chart data when the store holds none at all', async () => {
		dashboardStore.chartData = null
		await mountPage()

		expect(dashboardStore.fetchAllChartData).toHaveBeenCalledTimes(1)
	})

	it('loads no stats without a schema id', async () => {
		schemaStore.schemaItem = { title: 'Unsaved' }
		const wrapper = await mountPage()

		expect(schemaStore.getSchemaStats).not.toHaveBeenCalled()
		await wrapper.vm.loadSchemaStats()
		expect(schemaStore.getSchemaStats).not.toHaveBeenCalled()
		expect(wrapper.vm.statsLoading).toBe(false)
	})

	it('keeps the error message when the stats fail to load', async () => {
		const failure = new Error('Stats unavailable')
		schemaStore.getSchemaStats.mockRejectedValue(failure)
		const wrapper = await mountPage()

		expect(wrapper.vm.statsError).toBe('Stats unavailable')
		expect(wrapper.vm.statsLoading).toBe(false)
		expect(wrapper.vm.schemaStats).toBe(null)
		expect(consoleError).toHaveBeenCalledWith(
			'Error loading schema stats:',
			failure,
		)
		expect(wrapper.find('table.schemaStats').exists()).toBe(false)
	})

	it('clears an earlier error when the stats load again', async () => {
		const vm = { ...SchemaDetails.data(), statsError: 'old' }
		schemaStore.getSchemaStats.mockResolvedValue({ registers: 1 })

		await SchemaDetails.methods.loadSchemaStats.call(vm)

		expect(vm.statsError).toBe(null)
		expect(vm.statsLoading).toBe(false)
		expect(vm.schemaStats).toEqual({ registers: 1 })
	})
})

describe('SchemaDetails statistics table', () => {
	it('renders counts and sizes from the stats', async () => {
		schemaStore.getSchemaStats.mockResolvedValue({
			objects: { total: 40, size: 2048, invalid: 3, deleted: 1 },
			files: { total: 5, size: 0 },
			logs: { total: 9, size: 1024 },
			registers: 2,
		})
		const wrapper = await mountPage()
		const rows = statsRows(wrapper)

		expect(rows.map((row) => row.slice(0, 2))).toEqual([
			['Objects', '40'],
			['Invalid', '3'],
			['Deleted', '1'],
			['Files', '5'],
			['Logs', '9'],
			['Registers', '2'],
		])
		expect(rows[1][2]).toBe('-')
		expect(rows[5][2]).toBe('-')
		expect(rows[0][2]).not.toBe(rows[3][2])
	})

	it('shows zeros for stats that are missing', async () => {
		schemaStore.getSchemaStats.mockResolvedValue({})
		const wrapper = await mountPage()

		expect(statsRows(wrapper).map((row) => row[1])).toEqual([
			'0',
			'0',
			'0',
			'0',
			'0',
			'0',
		])
	})

	it('hands the chart grid the dashboard data and the register distribution', async () => {
		const wrapper = await mountPage()
		const grid = wrapper.findComponent({ name: 'DetailChartGrid' })

		expect(grid.props('chartData')).toBe(dashboardStore.chartData)
		expect(grid.props('distributionKey')).toBe('objectsByRegister')
		expect(grid.props('distributionTitle')).toBe('Objects by register')
	})
})

describe('SchemaDetails tabs', () => {
	it('starts on the dashboard and mounts one tab at a time for the schema', async () => {
		const wrapper = await mountPage()
		expect(tab(wrapper, 'Dashboard').classes()).toContain('active')
		expect(wrapper.findComponent({ name: 'CalendarProviderTab' }).exists()).toBe(
			false,
		)

		await tab(wrapper, 'Calendar').trigger('click')
		expect(
			wrapper.findComponent({ name: 'CalendarProviderTab' }).props('schema'),
		).toEqual(SCHEMA)
		expect(tab(wrapper, 'Calendar').classes()).toContain('active')
		expect(tab(wrapper, 'Dashboard').classes()).not.toContain('active')

		await tab(wrapper, 'Workflows').trigger('click')
		expect(wrapper.findComponent({ name: 'CalendarProviderTab' }).exists()).toBe(
			false,
		)
		expect(
			wrapper.findComponent({ name: 'SchemaWorkflowTab' }).props('schema'),
		).toEqual(SCHEMA)

		await tab(wrapper, 'Rules').trigger('click')
		expect(wrapper.findComponent({ name: 'SchemaWorkflowTab' }).exists()).toBe(
			false,
		)
		expect(
			wrapper.findComponent({ name: 'SchemaRulesTab' }).props('schema'),
		).toEqual(SCHEMA)
		expect(wrapper.find('.dashboardContent').isVisible()).toBe(false)

		await tab(wrapper, 'Indexes').trigger('click')
		expect(wrapper.findComponent({ name: 'SchemaRulesTab' }).exists()).toBe(
			false,
		)
		expect(
			wrapper.findComponent({ name: 'SchemaIndexesTab' }).props('schema'),
		).toEqual(SCHEMA)
		expect(tab(wrapper, 'Indexes').classes()).toContain('active')
	})
})

describe('SchemaDetails changes tab (history-schema-and-settings-edits-audited)', () => {
	const { getCurrentUser } = jest.requireMock('@nextcloud/auth')

	it("shows an administrator the schema's edit history", async () => {
		getCurrentUser.mockReturnValue({ uid: 'admin', isAdmin: true })
		const wrapper = await mountPage()
		expect(wrapper.findComponent({ name: 'EntityChangesList' }).exists()).toBe(
			false,
		)

		await tab(wrapper, 'Changes').trigger('click')

		const changes = wrapper.findComponent({ name: 'EntityChangesList' })
		expect(changes.props()).toEqual({ kind: 'schemas', entityId: 12 })
		expect(tab(wrapper, 'Changes').classes()).toContain('active')
	})

	it('hides the tab from a user who is no administrator', async () => {
		getCurrentUser.mockReturnValue({ uid: 'anna', isAdmin: false })
		const wrapper = await mountPage()

		expect(tab(wrapper, 'Changes')).toBeUndefined()
		wrapper.vm.activeTab = 'changes'
		await wrapper.vm.$nextTick()
		expect(wrapper.findComponent({ name: 'EntityChangesList' }).exists()).toBe(
			false,
		)
	})

	it('hides the tab when nobody is signed in', async () => {
		getCurrentUser.mockReturnValue(null)
		const wrapper = await mountPage()

		expect(tab(wrapper, 'Changes')).toBeUndefined()
	})
})

describe('SchemaDetails actions', () => {
	it('opens the editor for a direct edit or a draft', async () => {
		const wrapper = await mountPage()

		await action(wrapper, 'Edit').trigger('click')
		await action(wrapper, 'Edit as draft').trigger('click')

		expect(schemaStore.setDraftMode.mock.calls).toEqual([[false], [true]])
		expect(navigationStore.setModal.mock.calls).toEqual([
			['editSchema'],
			['editSchema'],
		])
	})

	it('opens the draft editor from the draft bar', async () => {
		const wrapper = await mountPage()

		wrapper.findComponent({ name: 'SchemaDraftBar' }).vm.$emit('editDraft')

		expect(schemaStore.setDraftMode).toHaveBeenCalledWith(true)
		expect(navigationStore.setModal).toHaveBeenCalledWith('editSchema')
	})

	it('adds a property with no property selected', async () => {
		const wrapper = await mountPage()

		await action(wrapper, 'Add property').trigger('click')

		expect(schemaStore.setSchemaPropertyKey).toHaveBeenCalledWith(null)
		expect(navigationStore.setModal).toHaveBeenCalledWith('editSchemaProperty')
	})

	it('uploads, downloads and deletes the schema', async () => {
		const wrapper = await mountPage()

		await action(wrapper, 'Upload').trigger('click')
		await action(wrapper, 'Download').trigger('click')
		await action(wrapper, 'Delete').trigger('click')

		expect(navigationStore.setModal).toHaveBeenCalledWith('uploadSchema')
		expect(schemaStore.downloadSchema).toHaveBeenCalledWith(
			schemaStore.schemaItem,
		)
		expect(navigationStore.setDialog).toHaveBeenCalledWith('deleteSchema')
	})
})

describe('SchemaDetails property selection', () => {
	it('selects a property that is not selected', async () => {
		const wrapper = await mountPage()

		wrapper.vm.setActiveProperty('name')

		expect(schemaStore.setSchemaPropertyKey).toHaveBeenCalledWith('name')
	})

	it('deselects the property that is already selected', async () => {
		schemaStore.schemaPropertyKey = 'name'
		const wrapper = await mountPage()

		wrapper.vm.setActiveProperty('name')

		expect(schemaStore.setSchemaPropertyKey).toHaveBeenCalledWith(null)
	})
})

/**
 * Run the page's mount hook on a plain instance whose route names `routeId`.
 *
 * @param {string|null} routeId The `:id` route param, or null for no route
 * @return {Promise<object>} The instance
 */
async function mountOnRoute(routeId) {
	const vm = {
		...SchemaDetails.data(),
		$route: { params: routeId === null ? {} : { id: routeId } },
	}
	for (const [name, fn] of Object.entries(SchemaDetails.methods)) {
		vm[name] = fn.bind(vm)
	}
	await SchemaDetails.mounted.call(vm)
	return vm
}

describe('SchemaDetails opened by a deep link', () => {
	it('loads the schema the route names when the store holds none', async () => {
		schemaStore.schemaItem = false
		await mountOnRoute('12')

		expect(schemaStore.getSchema).toHaveBeenCalledWith('12', { setItem: true })
		expect(schemaStore.getSchemaStats).toHaveBeenCalledWith(12)
	})

	it('loads the schema the route names when the store holds another one', async () => {
		schemaStore.schemaItem = { id: 7, title: 'Other' }
		await mountOnRoute('12')

		expect(schemaStore.getSchema).toHaveBeenCalledWith('12', { setItem: true })
		expect(schemaStore.getSchemaStats).toHaveBeenCalledWith(12)
	})

	it('keeps the schema the store holds when the route names it by id, uuid or slug', async () => {
		schemaStore.schemaItem = {
			...SCHEMA,
			uuid: 'b6c1d1d2-0000-4000-8000-000000000012',
			slug: 'person',
		}

		await mountOnRoute('12')
		await mountOnRoute('b6c1d1d2-0000-4000-8000-000000000012')
		await mountOnRoute('person')

		expect(schemaStore.getSchema).not.toHaveBeenCalled()
		expect(schemaStore.getSchemaStats).toHaveBeenCalledTimes(3)
		expect(schemaStore.getSchemaStats).toHaveBeenCalledWith(12)
	})

	it('does not fetch when the route names no schema', async () => {
		await mountOnRoute(null)

		expect(schemaStore.getSchema).not.toHaveBeenCalled()
		expect(schemaStore.getSchemaStats).toHaveBeenCalledWith(12)
	})

	it('shows a failed load where the statistics would be, and keeps no early answer', async () => {
		schemaStore.schemaItem = false
		schemaStore.getSchema.mockRejectedValue(new Error('Not found'))
		schemaStore.getSchemaStats.mockResolvedValue({ registers: 3 })

		const vm = await mountOnRoute('99')

		expect(vm.statsError).toBe('Not found')
		// The stats read went out beside the schema read; with no schema on show its answer is dropped.
		expect(schemaStore.getSchemaStats).toHaveBeenCalledTimes(1)
		expect(vm.schemaStats).toBe(null)
	})

	it('sends the stats and charts beside the schema read for a numeric id, and reads them once', async () => {
		schemaStore.schemaItem = null
		dashboardStore.chartData = {}
		let schemaRead
		schemaStore.getSchema.mockImplementation(
			(id) =>
				new Promise((resolve) => {
					schemaRead = () => {
						schemaStore.schemaItem = { ...SCHEMA, id: Number(id) }
						resolve(schemaStore.schemaItem)
					}
				}),
		)
		schemaStore.getSchemaStats.mockResolvedValue({ registers: 2 })

		const vm = { ...SchemaDetails.data(), $route: { params: { id: '12' } } }
		for (const [name, fn] of Object.entries(SchemaDetails.methods)) {
			vm[name] = fn.bind(vm)
		}
		const mounting = SchemaDetails.mounted.call(vm)

		// Before the schema has answered, both reads are out.
		expect(schemaStore.getSchemaStats).toHaveBeenCalledWith(12)
		expect(dashboardStore.fetchAllChartData).toHaveBeenCalledWith({
			schemaId: 12,
		})

		schemaRead()
		await mounting

		expect(schemaStore.getSchemaStats).toHaveBeenCalledTimes(1)
		expect(dashboardStore.fetchAllChartData).toHaveBeenCalledTimes(1)
		expect(vm.schemaStats).toEqual({ registers: 2 })
		expect(vm.statsLoading).toBe(false)
	})

	it('waits for a slug or uuid to resolve before the stats and charts', async () => {
		schemaStore.schemaItem = null
		dashboardStore.chartData = {}
		let schemaRead
		schemaStore.getSchema.mockImplementation(
			() =>
				new Promise((resolve) => {
					schemaRead = () => {
						schemaStore.schemaItem = { ...SCHEMA, slug: 'person' }
						resolve(schemaStore.schemaItem)
					}
				}),
		)

		const vm = { ...SchemaDetails.data(), $route: { params: { id: 'person' } } }
		for (const [name, fn] of Object.entries(SchemaDetails.methods)) {
			vm[name] = fn.bind(vm)
		}
		const mounting = SchemaDetails.mounted.call(vm)

		expect(schemaStore.getSchemaStats).not.toHaveBeenCalled()
		expect(dashboardStore.fetchAllChartData).not.toHaveBeenCalled()

		schemaRead()
		await mounting

		expect(schemaStore.getSchemaStats).toHaveBeenCalledWith(12)
		expect(dashboardStore.fetchAllChartData).toHaveBeenCalledWith()
	})

	it('reads the charts again for the schema on show when the route named another one', async () => {
		schemaStore.schemaItem = { id: 7, title: 'Other' }
		dashboardStore.chartData = {}
		schemaStore.getSchema.mockRejectedValue(new Error('404'))

		await mountOnRoute('12')

		expect(dashboardStore.fetchAllChartData.mock.calls).toEqual([
			[{ schemaId: 12 }],
			[],
		])
		expect(schemaStore.getSchemaStats.mock.calls).toEqual([[12], [7]])
	})
})

describe('SchemaDetails opened by URL', () => {
	it('loads the schema the URL names when the store holds none', async () => {
		schemaStore.schemaItem = {}
		schemaStore.getSchema.mockImplementation(async (id) => {
			schemaStore.schemaItem = { ...SCHEMA, id: Number(id) }
			return schemaStore.schemaItem
		})

		const wrapper = await mountPage({ params: { id: '12' } })

		expect(schemaStore.getSchema).toHaveBeenCalledWith('12', { setItem: true })
		expect(schemaStore.getSchemaStats).toHaveBeenCalledWith(12)
		expect(wrapper.vm.$options.name ?? 'SchemaDetails').toBeTruthy()
	})

	it('loads the schema the URL names when the store holds another one', async () => {
		schemaStore.schemaItem = { id: 7, title: 'Other' }
		schemaStore.getSchema.mockResolvedValue({ ...SCHEMA })

		await mountPage({ params: { id: '12' } })

		expect(schemaStore.getSchema).toHaveBeenCalledWith('12', { setItem: true })
	})

	it('does not reload the schema the store already holds', async () => {
		await mountPage({ params: { id: '12' } })

		expect(schemaStore.getSchema).not.toHaveBeenCalled()
	})

	it('keeps the page as it was when the schema cannot be read', async () => {
		schemaStore.getSchema.mockRejectedValue(new Error('404'))
		schemaStore.schemaItem = { id: 7, title: 'Other' }

		const wrapper = await mountPage({ params: { id: '12' } })

		expect(wrapper.find('h2.pageHeader').text()).toBe('Other')
	})

	it('asks nothing without a route', async () => {
		await mountPage()

		expect(schemaStore.getSchema).not.toHaveBeenCalled()
	})
})

/**
 * The register detail page: hydrating the register from the route, its stats,
 * the schemas it lists (inline or fetched by id), the configuration that
 * manages it, and the navigation actions. Hooks and methods run against a
 * plain `this` and stub stores.
 *
 * @spec exclude Client-side register detail page state.
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */
import RegisterDetail from './RegisterDetail.vue'

jest.mock('@nextcloud/dialogs', () => ({
	showError: jest.fn(),
	showSuccess: jest.fn(),
}))
jest.mock('@conduction/nextcloud-vue', () => ({ CnDetailPage: {} }))
jest.mock('@nextcloud/vue', () => ({}))
jest.mock('@nextcloud/l10n', () => ({
	translate: (app, s) => s,
	translatePlural: (app, s) => s,
}))
jest.mock('vue3-apexcharts', () => ({}))
jest.mock('vue-material-design-icons/Database.vue', () => ({}))
jest.mock('vue-material-design-icons/DotsHorizontal.vue', () => ({}))
jest.mock('vue-material-design-icons/FileCodeOutline.vue', () => ({}))
jest.mock('vue-material-design-icons/FolderOutline.vue', () => ({}))
jest.mock('vue-material-design-icons/Pencil.vue', () => ({}))
jest.mock('vue-material-design-icons/TableEye.vue', () => ({}))
jest.mock('../../modals/register/EditRegisterFormDialog.vue', () => ({}))
jest.mock('./DetailChartGrid.vue', () => ({}))
jest.mock('./activeRegister.js', () => ({
	findActiveRegister: jest.fn(),
	isNumericId: jest.requireActual('./activeRegister.js').isNumericId,
}))
jest.mock('@/services/getTheme.js', () => ({ getTheme: () => 'light' }))
jest.mock('../../store/store.js', () => ({
	configurationStore: { configurationList: [] },
	dashboardStore: {
		chartData: {},
		fetchRegisters: jest.fn(),
		fetchAllChartData: jest.fn(),
	},
	navigationStore: { setModal: jest.fn(), setTransferData: jest.fn() },
	registerStore: {
		getRegisterItem: null,
		setRegisterItem: jest.fn(),
		getRegisterStats: jest.fn(),
	},
	schemaStore: { setSchemaItem: jest.fn() },
}))

const {
	configurationStore,
	dashboardStore,
	navigationStore,
	registerStore,
	schemaStore,
} = jest.requireMock('../../store/store.js')
const { findActiveRegister } = jest.requireMock('./activeRegister.js')

/**
 * A plain page instance with its data, computed register and bound methods.
 *
 * @param {object} state Data and methods to replace
 * @return {object} The instance
 */
function page(state = {}) {
	const vm = {
		...RegisterDetail.data(),
		$route: { params: {} },
		$router: { push: jest.fn(() => Promise.resolve()) },
	}
	Object.defineProperty(vm, 'register', {
		get: () => RegisterDetail.computed.register.call(vm),
		configurable: true,
	})
	for (const [name, fn] of Object.entries(RegisterDetail.methods)) {
		vm[name] = fn.bind(vm)
	}
	Object.assign(vm, state)
	return vm
}

let consoleError

beforeEach(() => {
	jest.clearAllMocks()
	registerStore.getRegisterItem = null
	configurationStore.configurationList = []
	dashboardStore.chartData = {}
	findActiveRegister.mockReturnValue(null)
	global.fetch = jest.fn()
	consoleError = jest.spyOn(console, 'error').mockImplementation(() => {})
})

afterEach(() => {
	consoleError.mockRestore()
	delete global.fetch
})

describe('RegisterDetail mounting', () => {
	it('sends the user back to the list when no register can be resolved', async () => {
		const vm = page()
		await RegisterDetail.mounted.call(vm)
		expect(vm.$router.push).toHaveBeenCalledWith('/registers')
		expect(vm.hydrating).toBe(false)
	})

	it('seeds the register from the route, fetches it when unknown, then loads stats, schemas and configuration', async () => {
		registerStore.setRegisterItem.mockImplementation((item) => {
			registerStore.getRegisterItem = item
		})
		const loadSchemas = jest.fn()
		const checkManagingConfiguration = jest.fn()
		const vm = page({
			$route: { params: { id: '7' } },
			loadSchemas,
			checkManagingConfiguration,
		})
		await RegisterDetail.mounted.call(vm)
		expect(registerStore.setRegisterItem).toHaveBeenCalledWith({ id: '7' })
		expect(dashboardStore.fetchRegisters).toHaveBeenCalled()
		expect(dashboardStore.fetchAllChartData).toHaveBeenCalled()
		expect(loadSchemas).toHaveBeenCalled()
		expect(checkManagingConfiguration).toHaveBeenCalled()
		expect(vm.hydrating).toBe(false)
	})

	it('starts the charts and the schemas together once a slug register resolved', async () => {
		registerStore.setRegisterItem.mockImplementation((item) => {
			registerStore.getRegisterItem = item
		})
		let releaseSchemas
		const loadSchemas = jest.fn(
			() =>
				new Promise((resolve) => {
					releaseSchemas = resolve
				}),
		)
		const checkManagingConfiguration = jest.fn()
		const vm = page({
			$route: { params: { id: 'zaken' } },
			loadSchemas,
			checkManagingConfiguration,
		})
		const mounting = RegisterDetail.mounted.call(vm)
		await new Promise((resolve) => setTimeout(resolve, 0))

		expect(dashboardStore.fetchAllChartData).toHaveBeenCalled()
		expect(loadSchemas).toHaveBeenCalled()
		expect(
			dashboardStore.fetchRegisters.mock.invocationCallOrder[0],
		).toBeLessThan(dashboardStore.fetchAllChartData.mock.invocationCallOrder[0])

		releaseSchemas()
		await mounting
		expect(checkManagingConfiguration).toHaveBeenCalled()
	})

	it('loads no charts when the register fetch fails for a slug', async () => {
		registerStore.getRegisterItem = { id: 'zaken' }
		dashboardStore.fetchRegisters.mockRejectedValueOnce(new Error('down'))
		const vm = page({
			$route: { params: { id: 'zaken' } },
			loadSchemas: jest.fn(),
			checkManagingConfiguration: jest.fn(),
		})
		await RegisterDetail.mounted.call(vm)
		expect(dashboardStore.fetchAllChartData).not.toHaveBeenCalled()
	})

	it('has the charts out beside the register read for a numeric id, once', async () => {
		registerStore.getRegisterItem = { id: 7 }
		dashboardStore.fetchRegisters.mockRejectedValueOnce(new Error('down'))
		const vm = page({
			$route: { params: { id: '7' } },
			loadSchemas: jest.fn(),
			checkManagingConfiguration: jest.fn(),
		})
		await RegisterDetail.mounted.call(vm)
		expect(dashboardStore.fetchAllChartData).toHaveBeenCalledTimes(1)
		expect(
			dashboardStore.fetchAllChartData.mock.invocationCallOrder[0],
		).toBeLessThan(dashboardStore.fetchRegisters.mock.invocationCallOrder[0])
	})

	it('keeps going when the register fetch fails, and skips it for a known register', async () => {
		registerStore.getRegisterItem = { id: 7 }
		dashboardStore.fetchRegisters.mockRejectedValueOnce(new Error('down'))
		const vm = page({
			$route: { params: { id: '7' } },
			loadSchemas: jest.fn(),
			checkManagingConfiguration: jest.fn(),
		})
		await RegisterDetail.mounted.call(vm)
		expect(registerStore.setRegisterItem).not.toHaveBeenCalled()
		expect(consoleError).toHaveBeenCalled()
		expect(vm.loadSchemas).toHaveBeenCalled()

		jest.clearAllMocks()
		findActiveRegister.mockReturnValue({ id: 7 })
		await RegisterDetail.mounted.call(vm)
		expect(dashboardStore.fetchRegisters).not.toHaveBeenCalled()
	})

	it('reloads schemas and configuration when the register changes', () => {
		const vm = page({
			loadSchemas: jest.fn(),
			checkManagingConfiguration: jest.fn(),
		})
		RegisterDetail.watch.register.handler.call(vm)
		expect(vm.loadSchemas).toHaveBeenCalled()
		expect(vm.checkManagingConfiguration).toHaveBeenCalled()
	})
})

describe('RegisterDetail stats', () => {
	it("takes the statistics from the register's dashboard entry, with its schema count", () => {
		const stats = RegisterDetail.computed.registerStats.call({
			register: { stats: { objects: { total: 10 } }, schemas: [1, 2, 3] },
		})
		expect(stats).toEqual({ objects: { total: 10 }, schemas: 3 })
		expect(
			RegisterDetail.computed.registerStats.call({
				register: { stats: { logs: {} } },
			}),
		).toEqual({ logs: {}, schemas: 0 })
		expect(
			RegisterDetail.computed.registerStats.call({ register: { id: 3 } }),
		).toBe(null)
		expect(
			RegisterDetail.computed.registerStats.call({ register: undefined }),
		).toBe(null)
	})

	it('describes the schema pie chart', () => {
		const options = page().getSchemaChartOptions()
		expect(options.labels).toEqual(['Valid', 'Invalid', 'Deleted', 'Locked'])
		expect(options.tooltip.y.formatter(4)).toBe('4 objects')
	})

	it('builds the chart options from the dashboard chart labels', () => {
		dashboardStore.chartData = {
			auditTrailActions: { labels: ['a'] },
			objectsBySchema: { labels: ['s'] },
			objectsBySize: { labels: ['z'] },
		}
		const vm = page()
		expect(RegisterDetail.computed.auditTrailChartOptions.call(vm)).toBeTruthy()
		expect(RegisterDetail.computed.schemaChartOptions.call(vm)).toBeTruthy()
		expect(RegisterDetail.computed.sizeChartOptions.call(vm)).toBeTruthy()
	})
})

describe('RegisterDetail schemas', () => {
	it('keeps inline schemas and empties array properties', async () => {
		findActiveRegister.mockReturnValue({
			id: 1,
			schemas: [
				{ id: 5, properties: [] },
				{ id: 6, properties: { a: {} } },
			],
		})
		const vm = page()
		await vm.loadSchemas()
		expect(vm.loadedSchemas).toEqual([
			{ id: 5, properties: {} },
			{ id: 6, properties: { a: {} } },
		])
		expect(global.fetch).not.toHaveBeenCalled()
		expect(vm.loadingSchemas).toBe(false)
	})

	it('fetches schemas given by id and drops the ones that fail', async () => {
		findActiveRegister.mockReturnValue({ id: 1, schemas: [8, 9, 10] })
		global.fetch.mockImplementation(async (url) => {
			if (url.endsWith('/8'))
				return { ok: true, json: async () => ({ id: 8, title: 'Eight' }) }
			if (url.endsWith('/9')) return { ok: false }
			throw new Error('network')
		})
		const vm = page()
		await vm.loadSchemas()
		expect(global.fetch).toHaveBeenCalledWith(
			'/index.php/apps/openregister/api/v1/schemas/8',
		)
		expect(vm.loadedSchemas).toEqual([{ id: 8, title: 'Eight' }])
	})

	it('has no schemas without a register list', async () => {
		const vm = page({ loadedSchemas: [{ id: 1 }] })
		await vm.loadSchemas()
		expect(vm.loadedSchemas).toEqual([])
	})

	it('opens a schema in the edit modal', () => {
		page().editSchema({ id: 2 })
		expect(schemaStore.setSchemaItem).toHaveBeenCalledWith({ id: 2 })
		expect(navigationStore.setModal).toHaveBeenCalledWith('editSchema')
	})

	it('opens the import wizard with the register locked', () => {
		findActiveRegister.mockReturnValue({ id: 3 })
		page().importFromProvider()
		expect(navigationStore.setTransferData).toHaveBeenCalledWith({
			lockedRegister: 3,
		})
		expect(navigationStore.setModal).toHaveBeenCalledWith('importSchemaWizard')
	})

	it('opens the objects of a schema in the table view', () => {
		registerStore.getRegisterItem = { id: 3 }
		const vm = page()
		vm.viewObjects({ id: 4 })
		expect(vm.$router.push).toHaveBeenCalledWith({
			path: '/tables',
			query: { register: '3', schema: '4' },
		})

		vm.$router.push.mockClear()
		vm.viewObjects(null)
		registerStore.getRegisterItem = null
		vm.viewObjects({ id: 4 })
		expect(vm.$router.push).not.toHaveBeenCalled()
	})
})

describe('RegisterDetail managing configuration', () => {
	it('finds the configuration that lists the register', async () => {
		findActiveRegister.mockReturnValue({ id: 2 })
		configurationStore.configurationList = [
			{ id: 'a', registers: [1] },
			{ id: 'b' },
			{ id: 'c', registers: [2, 3] },
		]
		const vm = page()
		await vm.checkManagingConfiguration()
		expect(vm.managingConfiguration).toEqual({ id: 'c', registers: [2, 3] })
	})

	it('has none when no configuration lists it or there is no register', async () => {
		findActiveRegister.mockReturnValue({ id: 9 })
		configurationStore.configurationList = [{ id: 'a', registers: [1] }]
		const vm = page({ managingConfiguration: { id: 'old' } })
		await vm.checkManagingConfiguration()
		expect(vm.managingConfiguration).toBeNull()

		findActiveRegister.mockReturnValue(null)
		vm.managingConfiguration = { id: 'old' }
		await vm.checkManagingConfiguration()
		expect(vm.managingConfiguration).toBeNull()
	})
})

describe('RegisterDetail schema cards in batches', () => {
	/**
	 * A page whose watcher and computed run against a plain `this`.
	 *
	 * @param {number} count How many schemas the register lists
	 * @return {object} The instance
	 */
	function withSchemas(count) {
		const vm = page({
			loadedSchemas: Array.from({ length: count }, (_, i) => ({ id: i + 1 })),
		})
		Object.defineProperty(vm, 'renderedSchemas', {
			get: () => RegisterDetail.computed.renderedSchemas.call(vm),
			configurable: true,
		})
		return vm
	}

	beforeEach(() => {
		window.requestIdleCallback = jest.fn(() => 1)
		window.cancelIdleCallback = jest.fn()
	})

	afterEach(() => {
		delete window.requestIdleCallback
		delete window.cancelIdleCallback
	})

	/** @spec openspec/specs/built-in-dashboards/spec.md#requirement-the-register-page-mounts-its-schema-cards-in-batches */
	it('mounts the first 24 cards at once and the rest in idle-time batches', () => {
		const vm = withSchemas(60)

		RegisterDetail.watch.loadedSchemas.call(vm)
		expect(vm.renderedSchemas.map((s) => s.id)).toEqual(
			Array.from({ length: 24 }, (_, i) => i + 1),
		)

		window.requestIdleCallback.mock.calls[0][0]()
		window.requestIdleCallback.mock.calls[1][0]()
		expect(vm.renderedSchemas).toHaveLength(60)
	})

	/** @spec openspec/specs/built-in-dashboards/spec.md#requirement-the-register-page-mounts-its-schema-cards-in-batches */
	it('mounts 24 cards of a register with 198 schemas and the rest in idle-time batches of 24 until all show', () => {
		const vm = withSchemas(198)

		RegisterDetail.watch.loadedSchemas.call(vm)
		expect(vm.renderedSchemas).toHaveLength(24)

		const counts = []
		let calls = 0
		while (calls < window.requestIdleCallback.mock.calls.length) {
			window.requestIdleCallback.mock.calls[calls][0]()
			calls += 1
			counts.push(vm.renderedSchemas.length)
		}

		expect(counts.slice(0, 3)).toEqual([48, 72, 96])
		expect(counts[counts.length - 1]).toBe(198)
		expect(vm.renderedSchemas.map((s) => s.id)).toEqual(
			Array.from({ length: 198 }, (_, i) => i + 1),
		)
	})

	/** @spec openspec/specs/built-in-dashboards/spec.md#requirement-the-register-page-mounts-its-schema-cards-in-batches */
	it('keeps the cards it had when the schema list is refreshed', () => {
		const vm = withSchemas(60)
		vm.renderedSchemaCount = 60

		vm.loadedSchemas = [...vm.loadedSchemas]
		RegisterDetail.watch.loadedSchemas.call(vm)

		expect(vm.renderedSchemas).toHaveLength(60)
	})

	/** @spec openspec/specs/built-in-dashboards/spec.md#requirement-the-register-page-mounts-its-schema-cards-in-batches */
	it('stops mounting cards when the page goes away', () => {
		const vm = withSchemas(60)
		RegisterDetail.watch.loadedSchemas.call(vm)

		RegisterDetail.beforeUnmount.call(vm)

		expect(window.cancelIdleCallback).toHaveBeenCalledWith(1)
		expect(vm.renderedSchemas).toHaveLength(24)
	})
})

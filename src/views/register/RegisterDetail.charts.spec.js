/*!
 * The register page's schema charts are drawn once: they keep one options
 * object and one series array while the values stay the same, and the schema
 * cards are not rebuilt when the register already carries its schemas.
 *
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import RegisterDetail from './RegisterDetail.vue'

jest.mock('@nextcloud/dialogs', () => ({
	showError: jest.fn(),
	showSuccess: jest.fn(),
}))
jest.mock('@nextcloud/l10n', () => ({
	translate: (app, s) => s,
	translatePlural: (app, s) => s,
}))
jest.mock('@conduction/nextcloud-vue', () => ({
	__esModule: true,
	CnDetailPage: {},
}))
jest.mock('@nextcloud/vue', () => ({ __esModule: true }))
jest.mock('vue3-apexcharts', () => ({ __esModule: true, default: {} }))
jest.mock('./DetailChartGrid.vue', () => ({ __esModule: true, default: {} }))
jest.mock('./RegisterModelDiagram.vue', () => ({ __esModule: true, default: {} }))
jest.mock('../../components/audit/EntityChangesList.vue', () => ({
	__esModule: true,
	default: {},
}))
jest.mock('../../modals/register/EditRegisterFormDialog.vue', () => ({
	__esModule: true,
	default: {},
}))
jest.mock('./activeRegister.js', () => ({
	findActiveRegister: jest.fn(),
	isNumericId: jest.requireActual('./activeRegister.js').isNumericId,
}))
jest.mock('@nextcloud/auth', () => ({ getCurrentUser: jest.fn(() => null) }))
jest.mock('@/services/getTheme.js', () => ({ getTheme: () => 'light' }))
jest.mock('../../store/store.js', () => ({
	configurationStore: { configurationList: [] },
	dashboardStore: { chartData: {} },
	navigationStore: {},
	registerStore: {},
	schemaStore: {},
}))

/**
 * The page's methods bound to a bare state.
 *
 * @param {object} data The page data
 * @return {object} The page
 */
function page(data = {}) {
	const state = { loadedSchemas: [], loadingSchemas: false, ...data }
	for (const [name, fn] of Object.entries(RegisterDetail.methods)) {
		state[name] = fn.bind(state)
	}
	return state
}

const schema = (id, objects) => ({ id, title: `S${id}`, stats: { objects } })

describe('RegisterDetail schema charts', () => {
	it('hands a schema chart the same series array while its values stay the same', () => {
		const vm = page()
		const first = vm.schemaPieSeries(schema(1, { valid: 2, invalid: 1 }))
		expect(first).toEqual([2, 1, 0, 0])
		expect(
			vm.schemaPieSeries(schema(1, { valid: 2, invalid: 1, deleted: 0 })),
		).toBe(first)

		const changed = vm.schemaPieSeries(schema(1, { valid: 3, invalid: 1 }))
		expect(changed).toEqual([3, 1, 0, 0])
		expect(changed).not.toBe(first)
	})

	it('keeps a series per schema, and counts a schema without statistics as zeros', () => {
		const vm = page()
		const one = vm.schemaPieSeries(schema(1, { valid: 1 }))
		const two = vm.schemaPieSeries(schema(2, { valid: 1 }))
		expect(two).not.toBe(one)
		expect(vm.schemaPieSeries(schema(1, { valid: 1 }))).toBe(one)
		expect(vm.schemaPieSeries({ uuid: 'u' })).toEqual([0, 0, 0, 0])
	})

	it('builds the shared pie options once, without animation', () => {
		const vm = page()
		const options = RegisterDetail.computed.schemaPieOptions.call(vm)
		expect(options.chart).toEqual({
			type: 'pie',
			animations: { enabled: false },
		})
		expect(options.labels).toEqual(['Valid', 'Invalid', 'Deleted', 'Locked'])
		expect(options.tooltip.y.formatter(3)).toBe('3 objects')
	})
})

describe('RegisterDetail loadSchemas', () => {
	afterEach(() => {
		delete global.fetch
	})

	it('takes schemas the register carries as objects without the loading state or a request', async () => {
		global.fetch = jest.fn()
		const vm = page({
			register: { schemas: [schema(1, {}), { id: 2, properties: [] }] },
		})
		const loading = []
		Object.defineProperty(vm, 'loadingSchemas', {
			set: (value) => {
				loading.push(value)
			},
			get: () => false,
		})
		await vm.loadSchemas()
		expect(loading).toEqual([])
		expect(global.fetch).not.toHaveBeenCalled()
		expect(vm.loadedSchemas.map((s) => s.id)).toEqual([1, 2])
		expect(vm.loadedSchemas[1].properties).toEqual({})
	})

	it('still fetches bare schema ids behind the loading state', async () => {
		global.fetch = jest.fn(async () => ({
			ok: true,
			json: async () => ({ id: 7, properties: {} }),
		}))
		const vm = page({ register: { schemas: [schema(1, {}), 7] } })
		const loading = []
		Object.defineProperty(vm, 'loadingSchemas', {
			set: (value) => {
				loading.push(value)
			},
			get: () => false,
		})
		await vm.loadSchemas()
		expect(loading).toEqual([true, false])
		expect(global.fetch).toHaveBeenCalledWith(
			'/index.php/apps/openregister/api/v1/schemas/7',
		)
		expect(vm.loadedSchemas.map((s) => s.id)).toEqual([1, 7])
	})

	it('empties the list for a register without schemas', async () => {
		const vm = page({ register: { schemas: [] }, loadedSchemas: [1] })
		await vm.loadSchemas()
		expect(vm.loadedSchemas).toEqual([])
	})
})

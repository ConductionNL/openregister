/*!
 * Golden record of the dashboard sidebar: its markup while loading, without
 * statistics and with the system totals and orphaned items tables, and what
 * mounting it asks of the stores.
 *
 * @spec exclude Golden record of client-side dashboard sidebar markup.
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import { flushPromises, mount } from '@vue/test-utils'
import DashboardSideBar from './DashboardSideBar.vue'

jest.mock('@nextcloud/l10n', () => ({
	translate: (app, text) => `t:${text}`,
	translatePlural: (app, one, many, count) => (count === 1 ? one : many),
}))
jest.mock('@nextcloud/vue', () => mockLibrary())
// The sidebar mixes <script setup> with <script>; under vue3-jest the template
// reads the library components through the `vue` module, as in the list page
// goldens.
jest.mock('vue', () => ({
	...jest.requireActual('vue'),
	NcAppSidebar: mockLibrary().NcAppSidebar,
	NcAppSidebarTab: mockLibrary().NcAppSidebarTab,
	NcLoadingIcon: mockLibrary().NcLoadingIcon,
	NcSelect: mockLibrary().NcSelect,
}))
jest.mock('vue-material-design-icons/Magnify.vue', () => ({
	__esModule: true,
	default: mockStub('Magnify'),
}))
jest.mock('../../store/store.js', () => mockStores())

/**
 * Stores the sidebar reads, logging every action called on them.
 *
 * @return {object} The module
 */
function mockStores() {
	const { reactive } = jest.requireActual('vue')
	const log = (globalThis.mockStoreLog = [])
	const store = (name, state) => {
		const target = reactive(state)
		return new Proxy(target, {
			get(obj, key) {
				if (
					typeof key === 'string'
					&& !key.startsWith('__v')
					&& !(key in obj)
				) {
					return (...args) => {
						log.push([`${name}.${key}`, ...args])
						return Promise.resolve()
					}
				}
				return obj[key]
			},
		})
	}
	return {
		dashboardStore: store('dashboardStore', { loading: false, registers: [] }),
		objectStore: store('objectStore', { metadata: {} }),
		registerStore: store('registerStore', {
			registerList: [],
			registerItem: null,
		}),
		schemaStore: store('schemaStore', { schemaList: [], schemaItem: null }),
		navigationStore: store('navigationStore', {}),
	}
}

/**
 * Library stand-ins: every named export is a stub of that name.
 *
 * @return {object} The module
 */
function mockLibrary() {
	const made = (globalThis.madeStubs = globalThis.madeStubs || {})
	return new Proxy(
		{ __esModule: true },
		{
			get(target, key) {
				if (key in target || typeof key !== 'string') return target[key]
				made[key] = made[key] || mockStub(key)
				return made[key]
			},
			has: () => true,
		},
	)
}

/**
 * A stand-in for a component: its tag, plain attributes and slots.
 *
 * @param {string} name The component name
 * @return {object} The stub
 */
function mockStub(name) {
	const { h: render } = jest.requireActual('vue')
	return {
		name,
		inheritAttrs: false,
		render() {
			const attrs = Object.fromEntries(
				Object.entries(this.$attrs)
					.filter(
						([key, value]) =>
							!/^on[A-Z]/.test(key) && typeof value !== 'object',
					)
					// Function source differs when coverage instruments it.
					.map(([key, value]) => [
						key,
						typeof value === 'function' ? '[function]' : value,
					]),
			)
			return render(
				`x-${name}`,
				attrs,
				Object.keys(this.$slots)
					.sort()
					.map((slot) => render(`slot-${slot}`, this.$slots[slot]({}))),
			)
		},
	}
}

const { dashboardStore, registerStore, schemaStore } = jest.requireMock(
	'../../store/store.js',
)

/**
 * Totals the way the dashboard store lists them.
 *
 * @param {string} title The row title
 * @param {number} base A number to vary the figures by
 * @return {object} The register-shaped totals
 */
function totals(title, base) {
	return {
		title,
		stats: {
			objects: {
				total: base,
				size: base * 1024,
				invalid: base + 1,
				deleted: base + 2,
				locked: base + 3,
			},
			logs: { total: base + 4, size: base * 2048 },
			files: { total: base + 5, size: base * 1048576 },
		},
	}
}

/**
 * The sidebar's markup without comment nodes: template comments and fragment
 * anchors only exist in development builds.
 *
 * @param {object} wrapper The sidebar
 * @return {string} The markup
 */
function markup(wrapper) {
	return wrapper.html().replace(/<!--[\s\S]*?-->/g, '')
}

/**
 * Mount the sidebar over the given dashboard state.
 *
 * @param {object} state loading and registers
 * @return {Promise<object>} The wrapper
 */
async function mountWith(state) {
	dashboardStore.loading = state.loading
	dashboardStore.registers = state.registers
	// The store's totals getters: the entry from the register list.
	dashboardStore.getSystemTotals = state.registers.find(
		(register) => register.title === 'System Totals',
	)
	dashboardStore.getOrphanedItems = state.registers.find(
		(register) => register.title === 'Orphaned Items',
	)
	globalThis.mockStoreLog.length = 0
	// The body is built once the sidebar has been open (bodyBuilt); the golden
	// records that body, so mount it as opened before.
	const wrapper = mount(DashboardSideBar, { data: () => ({ opened: true }) })
	await flushPromises()
	return wrapper
}

describe('DashboardSideBar golden', () => {
	it('renders while loading', async () => {
		const wrapper = await mountWith({ loading: true, registers: [] })
		expect(markup(wrapper)).toMatchSnapshot()
	})

	it('renders without statistics', async () => {
		const wrapper = await mountWith({ loading: false, registers: [] })
		expect(markup(wrapper)).toMatchSnapshot()
	})

	it('renders the totals tables', async () => {
		const wrapper = await mountWith({
			loading: false,
			registers: [
				totals('System Totals', 7),
				{ title: 'A', schemas: [{}, {}] },
				{ title: 'B', schemas: [{}] },
				{ title: 'C' },
				totals('Orphaned Items', 3),
			],
		})
		expect(wrapper.findAll('table.statisticsTable')).toHaveLength(2)
		expect(markup(wrapper)).toMatchSnapshot()
		expect(globalThis.mockStoreLog).toMatchSnapshot()
		expect(wrapper.emitted()).toEqual({})
	})

	it('counts from the register and schema lists when only the totals are read', async () => {
		const leading = (wrapper) =>
			wrapper
				.findAll('table.statisticsTable')[0]
				.findAll('tbody tr')
				.slice(0, 2)
				.map((row) => [row.find('th').text(), row.find('td').text()])
		registerStore.registerList = [{}, {}, {}]
		schemaStore.schemaList = [{}, {}, {}, {}, {}]
		const wrapper = await mountWith({ loading: false, registers: [] })
		dashboardStore.getSystemTotals = totals('System Totals', 7)
		await flushPromises()
		expect(leading(wrapper)).toEqual([
			['t:Registers', '3'],
			['t:Schemas', '5'],
		])

		registerStore.registerItem = { id: 1, schemas: [{}, {}] }
		await flushPromises()
		expect(leading(wrapper)).toEqual([
			['t:Registers', '1'],
			['t:Schemas', '2'],
		])

		schemaStore.schemaItem = { id: 9 }
		await flushPromises()
		expect(leading(wrapper)).toEqual([
			['t:Registers', '1'],
			['t:Schemas', '1'],
		])
		registerStore.registerItem = null
		schemaStore.schemaItem = null
		registerStore.registerList = []
		schemaStore.schemaList = []
	})

	it('renders zeros for empty totals', async () => {
		const wrapper = await mountWith({
			loading: false,
			registers: [
				{ title: 'System Totals', stats: {} },
				{ title: 'Orphaned Items' },
			],
		})
		expect(wrapper.findAll('table.statisticsTable')).toHaveLength(2)
		expect(markup(wrapper)).toMatchSnapshot()
	})
})

/**
 * The sidebar starts closed; its Overview body is built from the first time
 * it opens, and stays built after it closes again.
 *
 * @spec openspec/specs/dashboard-sidebar-default-state/spec.md#requirement-user-can-open-the-dashboard-sidebar-manually
 */
describe('DashboardSideBar builds its body when first opened', () => {
	it('builds no scope filter or totals while it has not been open', async () => {
		dashboardStore.loading = false
		dashboardStore.registers = []
		const wrapper = mount(DashboardSideBar)
		await flushPromises()
		expect(wrapper.vm.bodyBuilt).toBe(false)
		expect(wrapper.find('.filterSection').exists()).toBe(false)
		expect(wrapper.findAll('.sectionTitle')).toHaveLength(0)
	})

	it('builds the body when it opens and keeps it when it closes', async () => {
		dashboardStore.loading = false
		dashboardStore.registers = []
		const wrapper = mount(DashboardSideBar)
		await flushPromises()
		// The toggle: NcAppSidebar emits update:open.
		wrapper.findComponent({ name: 'NcAppSidebar' }).vm.$emit('update:open', true)
		await flushPromises()
		expect(wrapper.find('.filterSection').exists()).toBe(true)
		expect(wrapper.findAll('.sectionTitle')).toHaveLength(2)
		wrapper
			.findComponent({ name: 'NcAppSidebar' })
			.vm.$emit('update:open', false)
		await flushPromises()
		expect(wrapper.findAll('.sectionTitle')).toHaveLength(2)
	})
})

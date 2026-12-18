import { shallowMount } from '@vue/test-utils'
import { isReactive, reactive } from 'vue'
import DetailChartGrid from './DetailChartGrid.vue'

jest.mock('vue3-apexcharts', () => ({
	name: 'VueApexCharts',
	props: ['type', 'height', 'options', 'series', 'labels'],
	template: '<div />',
}))

const OPTIONS = {
	auditOptions: { id: 'audit' },
	distributionOptions: { id: 'pie' },
	sizeOptions: { id: 'size' },
}

function mountGrid(chartData) {
	return shallowMount(DetailChartGrid, {
		props: {
			...OPTIONS,
			chartData,
			distributionKey: 'objectsBySchema',
			distributionTitle: 'Objects by schema',
		},
	})
}

function chartProps(wrapper) {
	return wrapper
		.findAllComponents({ name: 'VueApexCharts' })
		.map((chart) => chart.props())
}

describe('DetailChartGrid', () => {
	it('feeds each chart its options and series', () => {
		const wrapper = mountGrid({
			auditTrailActions: { series: [{ name: 'create', data: [1] }] },
			objectsBySchema: { series: [3, 4], labels: ['A', 'B'] },
			objectsBySize: { series: [6, 7] },
		})

		expect(wrapper.findAll('h3').map((h) => h.text())).toEqual([
			'Audit trail actions',
			'Objects by schema',
			'Objects by size distribution',
		])
		expect(chartProps(wrapper)).toEqual([
			{
				type: 'line',
				height: '350',
				options: OPTIONS.auditOptions,
				series: [{ name: 'create', data: [1] }],
				labels: undefined,
			},
			{
				type: 'pie',
				height: '350',
				options: OPTIONS.distributionOptions,
				series: [3, 4],
				labels: ['A', 'B'],
			},
			{
				type: 'bar',
				height: '350',
				options: OPTIONS.sizeOptions,
				series: [{ name: 'Objects', data: [6, 7] }],
				labels: undefined,
			},
		])
	})

	it.each([[{}], [null]])(
		'draws no chart before its data is there, keeping a box of its height, for %p',
		(chartData) => {
			const wrapper = mountGrid(chartData)

			expect(chartProps(wrapper)).toEqual([])
			expect(wrapper.findAll('.chartPending')).toHaveLength(3)
			expect(wrapper.findAll('h3')).toHaveLength(3)
		},
	)

	it('draws each chart once its own data is there, and empty series as empty', () => {
		const wrapper = mountGrid({
			auditTrailActions: {},
			objectsBySchema: null,
			objectsBySize: {},
		})
		const [audit, size] = chartProps(wrapper)

		expect(audit.series).toEqual([])
		expect(size.series).toEqual([{ name: 'Objects', data: [] }])
		expect(wrapper.findAll('.chartPending')).toHaveLength(1)
	})

	it("hands the line chart a plain copy of the store's series, so drawing it fires no second series update", () => {
		const store = reactive({
			auditTrailActions: { series: [{ name: 'create', data: [1, 2] }] },
		})
		const wrapper = mountGrid(store)
		const [audit] = chartProps(wrapper)

		expect(audit.series).toEqual([{ name: 'create', data: [1, 2] }])
		expect(isReactive(audit.series)).toBe(false)
		audit.series[0].data.push(3)
		expect(store.auditTrailActions.series[0].data).toEqual([1, 2])
	})

	it('copies the line series again when the store gets new chart data', async () => {
		const store = reactive({
			auditTrailActions: { series: [{ name: 'create', data: [1] }] },
		})
		const wrapper = mountGrid(store)

		store.auditTrailActions = { series: [{ name: 'update', data: [5] }] }
		await wrapper.vm.$nextTick()

		expect(chartProps(wrapper)[0].series).toEqual([
			{ name: 'update', data: [5] },
		])
	})
})

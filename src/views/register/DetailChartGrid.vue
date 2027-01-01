<template>
	<div class="chartGrid">
		<!-- Audit Trail Actions Chart -->
		<div class="chartCard">
			<h3>{{ t('openregister', 'Audit trail actions') }}</h3>
			<VueApexCharts
				v-if="chartData?.auditTrailActions"
				type="line"
				height="350"
				:options="auditOptions"
				:series="auditSeries" />
			<div v-else class="chartPending" />
		</div>

		<!-- Objects by Schema / Register Chart -->
		<div class="chartCard">
			<h3>{{ distributionTitle }}</h3>
			<VueApexCharts
				v-if="chartData?.[distributionKey]"
				type="pie"
				height="350"
				:options="distributionOptions"
				:series="chartData[distributionKey].series || []"
				:labels="chartData[distributionKey].labels || []" />
			<div v-else class="chartPending" />
		</div>

		<!-- Objects by Size Chart -->
		<div class="chartCard">
			<h3>{{ t('openregister', 'Objects by size distribution') }}</h3>
			<VueApexCharts
				v-if="chartData?.objectsBySize"
				type="bar"
				height="350"
				:options="sizeOptions"
				:series="sizeSeries" />
			<div v-else class="chartPending" />
		</div>
	</div>
</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import VueApexCharts from 'vue3-apexcharts'

/**
 * The three dashboard charts of a register or schema detail page: audit-trail
 * actions, the objects distribution and the objects by size.
 *
 * Each chart is drawn once its data is there, not empty first: ApexCharts
 * redraws the whole SVG for the first render and again for every options and
 * series update, so an empty chart that is filled in later costs three full
 * draws instead of one. Until then a box of the chart's height keeps the
 * layout in place.
 *
 * The line chart gets a plain copy of its series, not the store's reactive
 * series: vue3-apexcharts watches `series` deeply, and the store's series it
 * draws from fired that watcher once more after the first draw, so the chart
 * ran a whole `updateSeries` redraw (~45 ms of main thread, inside the page
 * load) with nothing new to show.
 */
export default {
	name: 'DetailChartGrid',
	components: {
		VueApexCharts,
	},

	props: {
		/** The dashboard store's chart data. */
		chartData: {
			type: Object,
			default: null,
		},

		/** The chart data key of the distribution pie chart. */
		distributionKey: {
			type: String,
			required: true,
		},

		/** The heading of the distribution pie chart. */
		distributionTitle: {
			type: String,
			required: true,
		},

		/** The options of the audit-trail line chart. */
		auditOptions: {
			type: Object,
			required: true,
		},

		/** The options of the distribution pie chart. */
		distributionOptions: {
			type: Object,
			required: true,
		},

		/** The options of the objects-by-size bar chart. */
		sizeOptions: {
			type: Object,
			required: true,
		},
	},

	computed: {
		/**
		 * The series of the audit-trail line chart, as a plain copy of the
		 * store's (a new copy when the store gets new chart data).
		 *
		 * @spec exclude UI plumbing — chart series computed for display
		 * @return {Array<object>}
		 */
		auditSeries() {
			const series = this.chartData?.auditTrailActions?.series
			return Array.isArray(series) ? JSON.parse(JSON.stringify(series)) : []
		},

		/**
		 * The single series of the objects-by-size bar chart.
		 *
		 * @spec exclude UI plumbing — chart series computed for display
		 * @return {Array<object>}
		 */
		sizeSeries() {
			return [
				{
					name: 'Objects',
					data: this.chartData?.objectsBySize?.series || [],
				},
			]
		},
	},

	methods: {
		t,
	},
}
</script>

<style lang="scss" scoped>
@use '../../styles/views.scss' as *;

@include chart-card;

.chartPending {
	height: 350px;
}
</style>

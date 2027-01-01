/*!
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import { hasLoadedCharts, hasLoadedPanels } from './dashboardLoaded.js'

describe('hasLoadedPanels', () => {
	const empty = () => ({
		chartData: { auditTrailActions: null, objectsByRegister: null },
		statisticsData: { auditTrailStats: null },
	})

	it('is false while every chart and statistics panel is empty', () => {
		expect(hasLoadedPanels(empty())).toBe(false)
		expect(hasLoadedPanels({})).toBe(false)
	})

	it('is true once a chart or a statistics panel holds an answer', () => {
		const chart = empty()
		chart.chartData.objectsByRegister = { labels: [] }
		const stats = empty()
		stats.statisticsData.auditTrailStats = { total: 0 }

		expect(hasLoadedPanels(chart)).toBe(true)
		expect(hasLoadedPanels(stats)).toBe(true)
	})
})

describe('hasLoadedCharts', () => {
	it('is false while every chart is empty, even with a statistics panel loaded', () => {
		expect(
			hasLoadedCharts({
				chartData: { auditTrailActions: null },
				statisticsData: { auditTrailStats: { total: 1 } },
			}),
		).toBe(false)
		expect(hasLoadedCharts({ chartData: null })).toBe(false)
		expect(hasLoadedCharts({})).toBe(false)
	})

	it('is true once a chart holds an answer', () => {
		expect(
			hasLoadedCharts({
				chartData: {
					auditTrailActions: null,
					objectsBySize: { labels: [] },
				},
			}),
		).toBe(true)
	})
})

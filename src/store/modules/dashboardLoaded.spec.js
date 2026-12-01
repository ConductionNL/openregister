/**
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */
import { hasLoadedPanels } from './dashboardLoaded.js'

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

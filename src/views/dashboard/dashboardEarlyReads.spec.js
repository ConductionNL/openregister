/**
 * The Dashboard's reads started while the app is created: which path counts
 * as the Dashboard, what is read, and that the view takes the reads once and
 * only for the range they were started for.
 *
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */
import { isDashboardPath, startDashboardReads, takeDashboardReads } from './dashboardEarlyReads.js'

/**
 * Stores whose reads all resolve.
 *
 * @return {{dashboardStore: object, searchTrailStore: object}} The stores.
 */
function stores() {
	return {
		dashboardStore: {
			preloadRegisters: jest.fn().mockResolvedValue(),
			fetchAllPanels: jest.fn().mockResolvedValue(),
			fetchAllChartData: jest.fn().mockResolvedValue(),
			setDateRange: jest.fn(),
		},
		searchTrailStore: {
			fetchStatistics: jest.fn().mockResolvedValue({}),
			fetchPopularTerms: jest.fn().mockResolvedValue([]),
		},
	}
}

beforeEach(() => {
	localStorage.clear()
	takeDashboardReads({ from: null, till: null })
})

describe('isDashboardPath', () => {
	it('is the app root only', () => {
		expect(isDashboardPath('')).toBe(true)
		expect(isDashboardPath('/')).toBe(true)
		expect(isDashboardPath('/registers')).toBe(false)
		expect(isDashboardPath('/schemas/3')).toBe(false)
	})
})

describe('startDashboardReads', () => {
	it('starts every widget read for the all-time range when none is stored', () => {
		const s = stores()

		startDashboardReads(s)

		expect(s.dashboardStore.preloadRegisters).toHaveBeenCalledTimes(1)
		expect(s.dashboardStore.fetchAllPanels).toHaveBeenCalledTimes(1)
		expect(s.dashboardStore.fetchAllChartData).toHaveBeenCalledTimes(1)
		expect(s.dashboardStore.setDateRange).toHaveBeenCalledWith(null, null)
		expect(s.searchTrailStore.fetchStatistics).toHaveBeenCalledWith({ from: null, to: null })
		expect(s.searchTrailStore.fetchPopularTerms).toHaveBeenCalledTimes(1)
	})

	it('reads the stored KPI range', () => {
		localStorage.setItem('openregister:dashboard:kpi-range', JSON.stringify({ preset: '30d' }))
		const s = stores()

		startDashboardReads(s)

		const [from, till] = s.dashboardStore.setDateRange.mock.calls[0]
		expect(from).not.toBeNull()
		expect(s.searchTrailStore.fetchStatistics).toHaveBeenCalledWith({ from, to: till })
	})
})

describe('takeDashboardReads', () => {
	it('hands the started reads over once', async () => {
		startDashboardReads(stores())

		const reads = takeDashboardReads({ from: null, till: null })

		expect(reads).not.toBeNull()
		expect((await reads.searchTrail).map((o) => o.status)).toEqual(['fulfilled', 'fulfilled'])
		expect(takeDashboardReads({ from: null, till: null })).toBeNull()
	})

	it('settles a failed search-trail read instead of rejecting', async () => {
		const s = stores()
		s.searchTrailStore.fetchStatistics.mockRejectedValue(new Error('down'))
		startDashboardReads(s)

		const outcomes = await takeDashboardReads({ from: null, till: null }).searchTrail

		expect(outcomes[0].status).toBe('rejected')
	})

	it('gives nothing for another range, or when nothing was started', () => {
		expect(takeDashboardReads({ from: null, till: null })).toBeNull()

		startDashboardReads(stores())

		expect(takeDashboardReads({ from: '2026-11-01', till: '2026-11-30' })).toBeNull()
	})
})

import { createPinia, setActivePinia } from 'pinia'
import { useSearchTrailStore } from './searchTrail.js'

// Mock fetch globally
global.fetch = jest.fn()

describe('SearchTrail Store', () => {
	let store

	beforeEach(() => {
		setActivePinia(createPinia())
		store = useSearchTrailStore()
		jest.clearAllMocks()
	})

	describe('Initial State', () => {
		it('should have correct initial state', () => {
			expect(store.searchTrailItem).toBe(null)
			expect(store.searchTrailList).toEqual([])
			expect(store.searchTrailFilters).toEqual({})
			expect(store.searchTrailPagination).toEqual({
				total: 0,
				page: 1,
				pages: 1,
				limit: 50,
				offset: 0,
			})
			expect(store.searchTrailLoading).toBe(false)
			expect(store.statistics).toEqual({
				total: 0,
				totalResults: 0,
				averageResultsPerSearch: 0,
				averageExecutionTime: 0,
				successRate: 0,
				uniqueSearchTerms: 0,
				uniqueUsers: 0,
				uniqueOrganizations: 0,
				queryComplexity: {
					simple: 0,
					medium: 0,
					complex: 0,
				},
			})
			expect(store.popularTerms).toEqual([])
			expect(store.activity).toEqual({
				hourly: [],
				daily: [],
				weekly: [],
				monthly: [],
			})
		})
	})

	describe('Actions', () => {
		describe('setSearchTrailItem', () => {
			it('should set search trail item correctly', () => {
				const searchTrailData = {
					id: 1,
					searchTerm: 'test search',
					parameters: { limit: 10 },
					resultCount: 5,
					executionTime: 150,
					success: true,
				}
				store.setSearchTrailItem(searchTrailData)
				expect(store.searchTrailItem).toEqual(searchTrailData)
			})

			it('should handle null search trail item', () => {
				store.setSearchTrailItem(null)
				expect(store.searchTrailItem).toBe(null)
			})
		})

		describe('setSearchTrailList', () => {
			it('should set search trail list correctly', () => {
				const searchTrails = [
					{
						id: 1,
						searchTerm: 'test search 1',
						parameters: { limit: 10 },
						resultCount: 5,
						executionTime: 150,
						success: true,
					},
					{
						id: 2,
						searchTerm: 'test search 2',
						parameters: { limit: 20 },
						resultCount: 15,
						executionTime: 200,
						success: true,
					},
				]
				store.setSearchTrailList(searchTrails)
				expect(store.searchTrailList).toHaveLength(2)
				expect(store.searchTrailList[0]).toEqual(searchTrails[0])
			})

			it('should handle empty search trail list', () => {
				store.setSearchTrailList([])
				expect(store.searchTrailList).toEqual([])
			})
		})

		describe('setSearchTrailPagination', () => {
			it('should set pagination correctly', () => {
				const pagination = {
					total: 100,
					page: 2,
					pages: 5,
					limit: 20,
					offset: 20,
				}
				store.setSearchTrailPagination(pagination)
				expect(store.searchTrailPagination).toEqual(pagination)
			})
		})

		describe('setStatistics', () => {
			it('maps the snake_case API payload to camelCase store fields', () => {
				// setStatistics intentionally translates the snake_case API
				// shape to the camelCase the UI consumes — assert the
				// translation, not field-for-field equality.
				store.setStatistics({
					total_searches: 1000,
					total_results: 15000,
					avg_results_per_search: 15,
					avg_response_time: 180,
					success_rate: 95, // expressed as percentage 0–100
					unique_search_terms: 250,
					unique_users: 50,
					unique_organizations: 10,
					query_complexity: { simple: 600, medium: 300, complex: 100 },
				})
				expect(store.statistics.total).toBe(1000)
				expect(store.statistics.totalResults).toBe(15000)
				expect(store.statistics.averageResultsPerSearch).toBe(15)
				expect(store.statistics.averageExecutionTime).toBe(180)
				expect(store.statistics.successRate).toBeCloseTo(0.95)
				expect(store.statistics.uniqueSearchTerms).toBe(250)
				expect(store.statistics.queryComplexity).toEqual({
					simple: 600,
					medium: 300,
					complex: 100,
				})
			})
		})

		describe('setPopularTerms', () => {
			it('should set popular terms correctly', () => {
				const terms = [
					{ term: 'user', count: 100 },
					{ term: 'order', count: 80 },
					{ term: 'product', count: 60 },
				]
				store.setPopularTerms(terms)
				expect(store.popularTerms).toEqual(terms)
			})
		})

		describe('setSearchTrailFilters', () => {
			it('should set filters correctly', () => {
				const filters = { searchTerm: 'test', success: true }
				store.setSearchTrailFilters(filters)
				expect(store.searchTrailFilters).toEqual(filters)
			})
		})

		describe('fetchSearchTrails', () => {
			it('should fetch search trails successfully', async () => {
				const mockResponse = {
					results: [
						{
							id: 1,
							searchTerm: 'test search',
							parameters: { limit: 10 },
							resultCount: 5,
							executionTime: 150,
							success: true,
						},
					],
					total: 1,
					page: 1,
					pages: 1,
					limit: 50,
					offset: 0,
				}

				fetch.mockResolvedValueOnce({
					ok: true,
					json: async () => mockResponse,
				})

				const result = await store.fetchSearchTrails()

				expect(fetch).toHaveBeenCalledWith(
					'/index.php/apps/openregister/api/v1/search-trails?',
					{
						method: 'GET',
						headers: {
							'Content-Type': 'application/json',
							requesttoken: OC.requestToken,
						},
					},
				)
				expect(store.searchTrailList).toHaveLength(1)
				expect(store.searchTrailPagination.total).toBe(1)
				expect(result).toEqual(mockResponse)
				expect(store.searchTrailLoading).toBe(false)
			})

			it('should handle API errors', async () => {
				fetch.mockResolvedValueOnce({
					ok: false,
					json: async () => ({ error: 'Server error' }),
				})

				await expect(store.fetchSearchTrails()).rejects.toThrow(
					'Server error',
				)
				expect(store.searchTrailLoading).toBe(false)
			})

			it('should build query parameters correctly', async () => {
				const mockResponse = {
					results: [],
					total: 0,
					page: 1,
					pages: 1,
					limit: 50,
					offset: 0,
				}

				fetch.mockResolvedValueOnce({
					ok: true,
					json: async () => mockResponse,
				})

				const options = {
					limit: 20,
					page: 2,
					search: 'test search',
					filters: { success: true },
					sort: { created: 'DESC' },
				}

				await store.fetchSearchTrails(options)

				expect(fetch).toHaveBeenCalledWith(
					'/index.php/apps/openregister/api/v1/search-trails?limit=20&page=2&search=test+search&success=true&sort=created&order=DESC',
					{
						method: 'GET',
						headers: {
							'Content-Type': 'application/json',
							requesttoken: OC.requestToken,
						},
					},
				)
			})
		})

		describe('fetchStatistics', () => {
			it('should fetch statistics successfully', async () => {
				// API returns the snake_case payload — fetchStatistics
				// passes it through setStatistics which translates to
				// camelCase. Assert the translated shape, not field
				// equality with the API response.
				const apiStats = {
					total_searches: 1000,
					total_results: 15000,
					avg_results_per_search: 15,
					avg_response_time: 180,
					success_rate: 95,
					unique_search_terms: 250,
					unique_users: 50,
					unique_organizations: 10,
					query_complexity: { simple: 600, medium: 300, complex: 100 },
				}

				fetch.mockResolvedValueOnce({
					ok: true,
					json: async () => apiStats,
				})

				const result = await store.fetchStatistics()

				expect(fetch).toHaveBeenCalledWith(
					'/index.php/apps/openregister/api/v1/search-trails/statistics',
					{
						method: 'GET',
						headers: {
							'Content-Type': 'application/json',
							requesttoken: OC.requestToken,
						},
					},
				)
				expect(store.statistics.total).toBe(1000)
				expect(store.statistics.totalResults).toBe(15000)
				expect(result).toEqual(apiStats)
				expect(store.statisticsLoading).toBe(false)
			})

			it('should handle statistics API errors', async () => {
				fetch.mockResolvedValueOnce({
					ok: false,
					json: async () => ({ error: 'Statistics error' }),
				})

				await expect(store.fetchStatistics()).rejects.toThrow(
					'Statistics error',
				)
				expect(store.statisticsLoading).toBe(false)
			})
		})

		describe('fetchSidebarPanels', () => {
			it('reads the five sidebar panels in one request and keeps each as its own read would', async () => {
				fetch.mockResolvedValueOnce({
					ok: true,
					json: async () => ({
						statistics: { status: 200, data: { total_searches: 7 } },
						popularTerms: { status: 200, data: { results: [{ term: 'park', count: 3 }] } },
						registerSchemaStats: { status: 200, data: { results: [{ register: 1, schema: 2, count: 3 }] } },
						userAgentStats: { status: 200, data: { results: [{ user_agent: 'curl/8', count: 1 }] } },
						activity: { status: 200, data: { activity: [{ period: '2026-12-01', count: 4 }] } },
					}),
				})

				const failed = await store.fetchSidebarPanels('weekly')

				expect(fetch).toHaveBeenCalledTimes(1)
				expect(fetch.mock.calls[0][0]).toBe('/index.php/apps/openregister/api/v1/search-trails/panels?interval=weekly')
				expect(failed).toEqual([])
				expect(store.statistics.total).toBe(7)
				expect(store.popularTerms).toEqual([{ term: 'park', count: 3 }])
				expect(store.registerSchemaStats).toEqual([{ register: 1, schema: 2, count: 3 }])
				expect(store.userAgentStats).toEqual([{ user_agent: 'curl/8', count: 1 }])
				expect(store.activity.weekly).toEqual([{ period: '2026-12-01', searches: 4, avgResults: 0, avgResponseTime: 0 }])
			})

			it('names the panels that did not answer and leaves them as they were', async () => {
				fetch.mockResolvedValueOnce({
					ok: true,
					json: async () => ({
						statistics: { status: 200, data: { total_searches: 7 } },
						popularTerms: { status: 500, data: { error: 'down' } },
						activity: { status: 200, data: { activity: [] } },
					}),
				})

				const failed = await store.fetchSidebarPanels()

				expect(failed).toEqual(['popularTerms', 'registerSchemaStats', 'userAgentStats'])
				expect(store.popularTerms).toEqual([])
				expect(store.activity.daily).toEqual([])
			})

			it('rethrows when the request itself fails', async () => {
				fetch.mockResolvedValueOnce({ ok: false, status: 500, statusText: 'Server Error', json: async () => ({}) })
				jest.spyOn(console, 'error').mockImplementation(() => {})

				await expect(store.fetchSidebarPanels()).rejects.toThrow()
			})
		})

		describe('fetchDashboardPanels', () => {
			it('reads the statistics of the range and the popular terms in one request', async () => {
				let loadingDuringRead
				fetch.mockImplementationOnce(async () => {
					loadingDuringRead = store.statisticsLoading
					return {
						ok: true,
						json: async () => ({
							statistics: { status: 200, data: { total_searches: 7 } },
							popularTerms: { status: 200, data: { results: [{ term: 'park', count: 3 }] } },
						}),
					}
				})

				const failed = await store.fetchDashboardPanels({ from: '2026-11-01', to: '2026-11-14' })

				expect(fetch).toHaveBeenCalledTimes(1)
				expect(fetch.mock.calls[0][0]).toBe('/index.php/apps/openregister/api/v1/search-trails/panels?panels=statistics%2CpopularTerms&limit=10&from=2026-11-01&to=2026-11-14')
				expect(failed).toEqual([])
				expect(loadingDuringRead).toBe(true)
				expect(store.statisticsLoading).toBe(false)
				expect(store.statistics.total).toBe(7)
				expect(store.popularTerms).toEqual([{ term: 'park', count: 3 }])
			})

			it('names a panel that did not answer and leaves it as it was', async () => {
				fetch.mockResolvedValueOnce({
					ok: true,
					json: async () => ({
						statistics: { status: 403, data: { error: 'Forbidden' } },
						popularTerms: { status: 200, data: { results: [] } },
					}),
				})

				const failed = await store.fetchDashboardPanels()

				expect(fetch.mock.calls[0][0]).toBe('/index.php/apps/openregister/api/v1/search-trails/panels?panels=statistics%2CpopularTerms&limit=10')
				expect(failed).toEqual(['statistics'])
			})

			it('rethrows when the request itself fails', async () => {
				fetch.mockResolvedValueOnce({ ok: false, status: 500, statusText: 'Server Error', json: async () => ({}) })

				await expect(store.fetchDashboardPanels()).rejects.toThrow()
				expect(store.statisticsLoading).toBe(false)
			})
		})

		describe('fetchPopularTerms', () => {
			it('should fetch popular terms successfully', async () => {
				const mockTerms = [
					{ term: 'user', count: 100 },
					{ term: 'order', count: 80 },
					{ term: 'product', count: 60 },
				]

				fetch.mockResolvedValueOnce({
					ok: true,
					json: async () => mockTerms,
				})

				const result = await store.fetchPopularTerms(10)

				expect(fetch).toHaveBeenCalledWith(
					'/index.php/apps/openregister/api/v1/search-trails/popular-terms?limit=10',
					{
						method: 'GET',
						headers: {
							'Content-Type': 'application/json',
							requesttoken: OC.requestToken,
						},
					},
				)
				expect(store.popularTerms).toEqual(mockTerms)
				expect(result).toEqual(mockTerms)
				expect(store.popularTermsLoading).toBe(false)
			})
		})

		describe('fetchActivity', () => {
			it('should fetch activity data successfully', async () => {
				// setActivity translates the API rows into a fixed
				// shape (period, searches, avgResults, avgResponseTime),
				// so assert the translated shape rather than equality
				// with the raw response.
				const apiActivity = [
					{
						period: '2023-01-01',
						count: 50,
						avg_results: 15,
						avg_response_time: 100,
					},
					{
						period: '2023-01-02',
						count: 75,
						avg_results: 16,
						avg_response_time: 110,
					},
				]

				fetch.mockResolvedValueOnce({
					ok: true,
					json: async () => apiActivity,
				})

				const result = await store.fetchActivity('daily')

				expect(fetch).toHaveBeenCalledWith(
					'/index.php/apps/openregister/api/v1/search-trails/activity?interval=daily',
					{
						method: 'GET',
						headers: {
							'Content-Type': 'application/json',
							requesttoken: OC.requestToken,
						},
					},
				)
				expect(store.activity.daily).toHaveLength(2)
				expect(store.activity.daily[0]).toEqual({
					period: '2023-01-01',
					searches: 50,
					avgResults: 15,
					avgResponseTime: 100,
				})
				expect(result).toEqual(apiActivity)
				expect(store.activityLoading).toBe(false)
			})
		})

		describe('cleanupSearchTrails', () => {
			it('should cleanup search trails successfully', async () => {
				const mockResponse = {
					success: true,
					message: 'Cleanup completed',
					deletedCount: 100,
				}

				fetch.mockResolvedValueOnce({
					ok: true,
					json: async () => mockResponse,
				})

				const result = await store.cleanupSearchTrails(30)

				expect(fetch).toHaveBeenCalledWith(
					'/index.php/apps/openregister/api/v1/search-trails/cleanup',
					{
						method: 'POST',
						headers: {
							'Content-Type': 'application/json',
							requesttoken: OC.requestToken,
						},
						body: JSON.stringify({ days: 30 }),
					},
				)
				expect(result).toEqual(mockResponse)
			})
		})

		describe('refreshSearchTrailList', () => {
			it('should refresh search trail list with current pagination', async () => {
				const mockResponse = {
					results: [],
					total: 0,
					page: 1,
					pages: 1,
					limit: 50,
					offset: 0,
				}

				fetch.mockResolvedValueOnce({
					ok: true,
					json: async () => mockResponse,
				})

				const result = await store.refreshSearchTrailList()

				expect(fetch).toHaveBeenCalledWith(
					'/index.php/apps/openregister/api/v1/search-trails?limit=50&page=1',
					{
						method: 'GET',
						headers: {
							'Content-Type': 'application/json',
							requesttoken: OC.requestToken,
						},
					},
				)
				expect(result).toEqual(mockResponse)
			})
		})

		describe('getStatistics', () => {
			it('should get statistics with error handling', async () => {
				fetch.mockResolvedValueOnce({
					ok: false,
					json: async () => ({ error: 'Server error' }),
				})

				const result = await store.getStatistics()

				expect(result).toEqual({
					total: 0,
					totalResults: 0,
					averageResultsPerSearch: 0,
					averageExecutionTime: 0,
					successRate: 0,
					uniqueSearchTerms: 0,
					uniqueUsers: 0,
					uniqueOrganizations: 0,
					queryComplexity: {
						simple: 0,
						medium: 0,
						complex: 0,
					},
				})
			})
		})

		describe('clearSearchTrailStore', () => {
			it('should clear all store data', () => {
				// Set some data first
				store.searchTrailList = [{ id: 1 }]
				store.searchTrailItem = { id: 1 }
				store.searchTrailFilters = { test: true }
				store.statistics = { total: 100 }

				store.clearSearchTrailStore()

				expect(store.searchTrailList).toEqual([])
				expect(store.searchTrailItem).toBe(null)
				expect(store.searchTrailFilters).toEqual({})
				expect(store.statistics).toEqual({
					total: 0,
					totalResults: 0,
					averageResultsPerSearch: 0,
					averageExecutionTime: 0,
					successRate: 0,
					uniqueSearchTerms: 0,
					uniqueUsers: 0,
					uniqueOrganizations: 0,
					queryComplexity: {
						simple: 0,
						medium: 0,
						complex: 0,
					},
				})
			})
		})
	})
})

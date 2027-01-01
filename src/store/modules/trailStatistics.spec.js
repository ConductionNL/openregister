import { statisticsOrEmpty, storeRequest } from '../../services/listPage.js'
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */
import { mergedStatisticsActions, statisticsGetter } from './trailStatistics.js'

jest.mock('../../services/listPage.js', () => ({
	storeRequest: jest.fn(),
	statisticsOrEmpty: jest.fn(),
}))

describe('mergedStatisticsActions', () => {
	beforeEach(() => jest.clearAllMocks())

	it('merges new statistics over the held ones without dropping the rest', () => {
		const store = { statistics: { total: 5, byAction: { create: 2 } } }
		mergedStatisticsActions('audit-trails').setStatistics.call(store, {
			total: 9,
		})
		expect(store.statistics).toEqual({ total: 9, byAction: { create: 2 } })
	})

	it('requests the resource statistics flagged as loading and keeps the answer', async () => {
		storeRequest.mockImplementation(async (store, job) => {
			job.keep({ total: 3 })
			return { total: 3 }
		})
		const store = { statistics: {}, setStatistics: jest.fn() }
		const answer =
			await mergedStatisticsActions('deleted').fetchStatistics.call(store)
		const [passedStore, job] = storeRequest.mock.calls[0]
		expect(passedStore).toBe(store)
		expect(job.flag).toBe('statisticsLoading')
		expect(job.url).toBe(
			'/index.php/apps/openregister/api/v1/deleted/statistics',
		)
		expect(job.request).toEqual({
			method: 'GET',
			failure: 'Failed to fetch statistics',
		})
		expect(store.setStatistics).toHaveBeenCalledWith({ total: 3 })
		expect(answer).toEqual({ total: 3 })
	})

	it('logs a failed fetch with the statistics text', () => {
		const spy = jest.spyOn(console, 'error').mockImplementation(() => {})
		storeRequest.mockResolvedValue({})
		mergedStatisticsActions('audit-trails').fetchStatistics.call({})
		storeRequest.mock.calls[0][1].log(new Error('boom'))
		expect(spy).toHaveBeenCalledWith(
			'Error fetching statistics:',
			expect.any(Error),
		)
		spy.mockRestore()
	})
})

describe('statisticsGetter', () => {
	it('answers the fetched statistics, or the empty ones the caller supplies', async () => {
		const empty = () => ({ total: 0 })
		statisticsOrEmpty.mockResolvedValue({ total: 4 })
		const store = {}
		await expect(
			statisticsGetter(empty).getStatistics.call(store),
		).resolves.toEqual({ total: 4 })
		const [passedStore, job] = statisticsOrEmpty.mock.calls[0]
		expect(passedStore).toBe(store)
		expect(job.empty).toBe(empty)
	})

	it('logs a failed read with the getting-statistics text', () => {
		const spy = jest.spyOn(console, 'error').mockImplementation(() => {})
		statisticsOrEmpty.mockResolvedValue({})
		statisticsGetter(() => ({})).getStatistics.call({})
		statisticsOrEmpty.mock.calls.at(-1)[1].log(new Error('x'))
		expect(spy).toHaveBeenCalledWith(
			'Error getting statistics:',
			expect.any(Error),
		)
		spy.mockRestore()
	})
})

/*!
 * The operations console's actions: each marks what is busy while it runs,
 * clears the last error, shows the server's own refusal in the field the
 * endpoint words it in, and falls back to one sentence without one.
 *
 * @spec exclude Unit coverage of the client-side console actions.
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import axios from '@nextcloud/axios'
import OperationsConsoleIndex from './OperationsConsoleIndex.vue'

jest.mock('vue-codemirror6', () => ({ name: 'CodeMirror', render: () => null }))
jest.mock('@codemirror/lang-json', () => ({ json: () => ({}) }))
jest.mock('@nextcloud/axios', () => ({
	__esModule: true,
	default: { get: jest.fn(), post: jest.fn(), delete: jest.fn() },
}))
jest.mock('@nextcloud/l10n', () => ({
	__esModule: true,
	t: (app, text) => `t:${text}`,
	n: (app, one, many) => many,
}))
jest.mock('@nextcloud/router', () => ({ generateUrl: (path) => `/gen${path}` }))
jest.mock('@nextcloud/vue', () => ({}))
jest.mock('vue-material-design-icons/CogOutline.vue', () => ({}))

/**
 * A bare console context with its data and bound methods; the reads stubbed.
 *
 * @return {object} The context
 */
function consoleContext() {
	const ctx = { ...OperationsConsoleIndex.data.call({}), error: 'old', seen: [] }
	for (const [name, method] of Object.entries(OperationsConsoleIndex.methods)) {
		ctx[name] = method.bind(ctx)
	}
	ctx.load = jest.fn(async () => ctx.seen.push(['load', ctx.acting, ctx.error]))
	ctx.loadRuns = jest.fn(async () =>
		ctx.seen.push(['loadRuns', ctx.acting, ctx.error]),
	)
	return ctx
}

/**
 * A refused request with an answer body.
 *
 * @param {object} data The answer body
 * @return {Error} The refusal
 */
function refusal(data) {
	return Object.assign(new Error('refused'), { response: { data } })
}

beforeEach(() => jest.clearAllMocks())

describe('OperationsConsoleIndex actions', () => {
	it('runs a job verb marked by the job id, then reads the console again', async () => {
		axios.post.mockResolvedValue({})
		const ctx = consoleContext()
		await ctx.act({ id: 7 }, 'retry')
		expect(axios.post).toHaveBeenCalledWith(
			'/gen/apps/openregister/api/v1/bulk-jobs/7/retry',
		)
		expect(ctx.seen).toEqual([['load', 7, '']])
		expect(ctx.acting).toBeNull()
	})

	it('shows a job refusal from the error field, else the fallback sentence', async () => {
		const ctx = consoleContext()
		axios.post.mockRejectedValueOnce(
			refusal({ error: 'Not yours', message: 'ignored' }),
		)
		await ctx.act({ id: 7 }, 'pause')
		expect(ctx.error).toBe('Not yours')

		axios.post.mockRejectedValueOnce(new Error('down'))
		await ctx.act({ id: 7 }, 'pause')
		expect(ctx.error).toBe('t:That did not go through.')
		expect(ctx.acting).toBeNull()
		expect(ctx.load).not.toHaveBeenCalled()
	})

	it('runs a job now and words its refusal from the message field', async () => {
		const ctx = consoleContext()
		axios.post.mockResolvedValueOnce({})
		await ctx.runNow('cache-clear-and-warm')
		expect(axios.post).toHaveBeenCalledWith(
			'/gen/apps/openregister/api/v1/operations/run-now',
			{ job: 'cache-clear-and-warm' },
		)
		expect(ctx.seen).toEqual([['loadRuns', 'cache-clear-and-warm', '']])

		axios.post.mockRejectedValueOnce(
			refusal({ error: 'ignored', message: 'Already running' }),
		)
		await ctx.runNow('cache-clear-and-warm')
		expect(ctx.error).toBe('Already running')
	})

	it('enters and leaves maintenance, keeping the server state', async () => {
		const ctx = consoleContext()
		ctx.maintenance.message = ''
		axios.post.mockResolvedValueOnce({
			data: { holds: true, message: 'm', actor: 'admin' },
		})
		await ctx.enterMaintenance()
		expect(axios.post).toHaveBeenCalledWith(
			'/gen/apps/openregister/api/v1/operations/maintenance',
			{ message: undefined },
		)
		expect(ctx.maintenance).toEqual({
			holds: true,
			message: 'm',
			actor: 'admin',
		})

		axios.delete.mockResolvedValueOnce({
			data: { holds: false, message: '', actor: null },
		})
		await ctx.leaveMaintenance()
		expect(ctx.maintenance.holds).toBe(false)

		axios.delete.mockRejectedValueOnce(refusal({}))
		await ctx.leaveMaintenance()
		expect(ctx.error).toBe('t:That did not go through.')
		expect(ctx.acting).toBeNull()
	})

	it('offers the three maintenance actions with their words', () => {
		expect(OperationsConsoleIndex.computed.maintenanceActions.call({})).toEqual([
			{ slug: 'search-index-rebuild', label: 't:Rebuild the search index' },
			{ slug: 'cache-clear-and-warm', label: 't:Clear and warm the cache' },
			{ slug: 'consistency-check', label: 't:Check the data' },
		])
	})

	it('starts with empty panes, a 24-hour window and an open instance', () => {
		expect(OperationsConsoleIndex.data.call({})).toEqual({
			loading: true,
			error: '',
			acting: null,
			panes: [],
			windowHours: 24,
			bulkJobs: [],
			unobserved: [],
			flowRunJobs: [],
			rulesHoldingAnError: [],
			runs: [],
			runOutcome: '',
			runWindowHours: 24,
			maintenance: { holds: false, message: '', actor: null },
			facts: {},
		})
	})
})

/*!
 * The flow runs that changed an object, from its audit rows.
 *
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import { describeFlowRuns, flowRunsOf, objectAddress } from './objectFlowRuns.js'

describe('flowRunsOf', () => {
	it('groups rows by run, newest run first, nodes in step order', () => {
		const rows = [
			{
				flowRun: 'run-a',
				flowNode: 'enrich',
				flowStep: 2,
				created: '2026-11-01T10:02:00Z',
			},
			{
				flowRun: 'run-a',
				flowNode: 'create',
				flowStep: 1,
				created: '2026-11-01T10:01:00Z',
			},
			{
				flowRun: 'run-b',
				flowNode: 'update',
				flowStep: 3,
				created: '2026-11-03T09:00:00Z',
			},
			{
				flowRun: 'run-a',
				flowNode: 'enrich',
				flowStep: 2,
				created: '2026-11-01T10:03:00Z',
			},
			{ flowRun: null, flowNode: null, created: '2026-11-04T00:00:00Z' },
			{ created: '2026-11-05T00:00:00Z' },
		]

		expect(flowRunsOf(rows)).toEqual([
			{
				run: 'run-b',
				nodes: ['update'],
				lastAt: '2026-11-03T09:00:00Z',
				changes: 1,
			},
			{
				run: 'run-a',
				nodes: ['create', 'enrich'],
				lastAt: '2026-11-01T10:03:00Z',
				changes: 3,
			},
		])
	})

	it('lists a run from its identifiers alone, without node or step', () => {
		expect(flowRunsOf([{ flowRun: ' pruned-run ' }])).toEqual([
			{ run: 'pruned-run', nodes: [], lastAt: '', changes: 1 },
		])
	})

	it('keeps a node at its first step, puts a node without a step last and ignores a non-text time', () => {
		const rows = [
			{ flowRun: 'run-a', flowNode: 'late', created: 5 },
			{
				flowRun: 'run-a',
				flowNode: 'first',
				flowStep: 1,
				created: '2026-11-01T10:00:00Z',
			},
			{ flowRun: 'run-a', flowNode: 'first', flowStep: 9 },
			{ flowRun: 'run-a', flowNode: 7, flowStep: 0 },
			null,
		]

		expect(flowRunsOf(rows)).toEqual([
			{
				run: 'run-a',
				nodes: ['first', 'late'],
				lastAt: '2026-11-01T10:00:00Z',
				changes: 4,
			},
		])
	})

	it('keeps the order of runs last changed at the same time', () => {
		const rows = [
			{ flowRun: 'one', created: '2026-11-01T10:00:00Z' },
			{ flowRun: 'two', created: '2026-11-01T10:00:00Z' },
			{ flowRun: 'three', created: '2026-11-02T10:00:00Z' },
		]

		expect(flowRunsOf(rows).map(({ run }) => run)).toEqual([
			'three',
			'one',
			'two',
		])
	})

	it('answers no runs for no rows or rows outside any run', () => {
		expect(flowRunsOf(undefined)).toEqual([])
		expect(flowRunsOf([{ flowRun: '' }, { action: 'update' }])).toEqual([])
	})
})

describe('describeFlowRuns', () => {
	const listed = [
		{ run: 'run-kept', nodes: ['create'], lastAt: '2026-11-02T10:00:00Z', changes: 1 },
		{ run: 'run-twin', nodes: ['update'], lastAt: '2026-11-01T10:00:00Z', changes: 1 },
		{ run: 'run-pruned', nodes: ['enrich'], lastAt: '2026-10-01T10:00:00Z', changes: 2 },
	]
	const runs = {
		'run-kept': { uuid: 'run-kept', flowId: '7', status: 'completed' },
		'run-twin': { uuid: 'run-twin', flowId: '7', status: 'failed' },
	}

	it('adds the flow name and run status, reading each flow once', async () => {
		const flow = jest.fn(async () => ({ id: '7', name: 'Jira sync' }))
		const described = await describeFlowRuns(listed, {
			run: async (uuid) => runs[uuid] || null,
			flow,
		})

		expect(described.map(({ run, kept, status, flowName }) => ({ run, kept, status, flowName }))).toEqual([
			{ run: 'run-kept', kept: true, status: 'completed', flowName: 'Jira sync' },
			{ run: 'run-twin', kept: true, status: 'failed', flowName: 'Jira sync' },
			{ run: 'run-pruned', kept: false, status: '', flowName: '' },
		])
		expect(flow).toHaveBeenCalledTimes(1)
	})

	it('keeps a pruned run with its nodes and time', async () => {
		const [pruned] = await describeFlowRuns([listed[2]], {
			run: async () => null,
			flow: async () => null,
		})

		expect(pruned).toEqual(expect.objectContaining({
			run: 'run-pruned',
			nodes: ['enrich'],
			lastAt: '2026-10-01T10:00:00Z',
			kept: false,
		}))
	})
})

describe('objectAddress', () => {
	it('reads the section context, falling back on the object\'s @self', () => {
		expect(objectAddress({ objectId: 'o', register: 'r', schema: 's' })).toEqual({ objectId: 'o', register: 'r', schema: 's' })
		expect(objectAddress({ object: { '@self': { id: 'o', register: 5, schema: 7 } } })).toEqual({ objectId: 'o', register: '5', schema: '7' })
		expect(objectAddress(null)).toEqual({ objectId: '', register: '', schema: '' })
	})
})

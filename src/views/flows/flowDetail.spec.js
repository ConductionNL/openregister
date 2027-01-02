/*!
 * The flow overview and the run page (flow-and-run-detail-pages).
 *
 * The derivations are plain functions. The two pages are exercised as
 * options objects against a synthetic `this`, as the other view specs here
 * do: computed properties become getters on that object, so a test reads
 * the page the way its template does.
 *
 * @spec openspec/specs/flow-and-run-detail-pages/spec.md
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import axios from '@nextcloud/axios'
import fs from 'fs'
import path from 'path'
import FlowOverview from './FlowOverview.vue'
import FlowRunDetail from './FlowRunDetail.vue'
import {
	averageDuration,
	failedStep,
	matchesRunFilter,
	orderedNodes,
	placeLabel,
	runCounts,
	runDuration,
	runStepTime,
	runWriteOutcomes,
	shownStatus,
	splitReads,
	stepRows,
	triggerLabel,
} from './flowDetail.js'

jest.mock('@nextcloud/axios', () => ({
	__esModule: true,
	default: { get: jest.fn(), post: jest.fn(), put: jest.fn() },
}))
jest.mock('@nextcloud/router', () => ({
	__esModule: true,
	generateUrl: jest.fn((p) => p),
}))
jest.mock('vue-material-design-icons/SitemapOutline.vue', () => ({
	__esModule: true,
	default: { name: 'SitemapOutline', render: () => null },
}))
jest.mock('vue-material-design-icons/PlayCircleOutline.vue', () => ({
	__esModule: true,
	default: { name: 'PlayCircleOutline', render: () => null },
}))
jest.mock(
	'@nextcloud/vue',
	() =>
		new Proxy(
			{ __esModule: true },
			{
				get: (target, prop) =>
					prop in target
						? target[prop]
						: { name: String(prop), render: () => null },
			},
		),
)

const ROOT = path.resolve(__dirname, '..', '..', '..')

/**
 * An options-API component as a plain object: data, props, bound methods
 * and computed getters, plus a router spy.
 *
 * @param {object} component The component options.
 * @param {object} props The props.
 * @return {object} The synthetic `this`.
 */
function makeVm(component, props) {
	const vm = {
		...component.data(),
		...props,
		$router: { push: jest.fn(), replace: jest.fn() },
		$nextTick: (fn) => fn?.(),
	}
	for (const [key, method] of Object.entries(component.methods)) {
		vm[key] = method.bind(vm)
	}
	for (const [key, getter] of Object.entries(component.computed)) {
		Object.defineProperty(vm, key, {
			get: () => getter.call(vm),
			configurable: true,
		})
	}
	return vm
}

const FLOW = {
	id: 'flow-1',
	uuid: 'flow-1',
	name: 'Enquiry to lead',
	enabled: true,
	trigger: 'object.updated',
	nodes: [
		{
			id: 'write',
			type: 'openregister.object-write',
			config: { register: 'pipelinq', schema: 'lead' },
		},
		{
			id: 'read',
			type: 'openregister.object-read',
			config: { register: 'pipelinq', schema: 'pipeline' },
		},
		{ id: 'trigger', type: 'openregister.trigger-object' },
		{ id: 'filter', type: 'openregister.filter' },
	],
	edges: [
		{ id: 'e0', from: 'trigger', to: 'filter' },
		{ id: 'e1', from: 'filter', to: 'read' },
		{ id: 'e2', from: 'read', to: 'write' },
	],
}

const CATALOG = {
	results: [
		{ id: 'openregister.trigger-object', displayName: 'When an object changes' },
		{ id: 'openregister.filter', displayName: 'Filter' },
		{ id: 'openregister.object-read', displayName: 'Read objects' },
		{ id: 'openregister.object-write', displayName: 'Write an object' },
	],
}

const FAILED_RUN = {
	uuid: 'run-1',
	flowId: 'flow-1',
	flowVersion: 1,
	status: 'failed',
	error: 'Subject "e2236ef7" no longer exists.',
	created: '2026-09-19T15:02:22+00:00',
	updated: '2026-09-19T15:02:22+00:00',
	log: [
		{
			transition: 'trigger',
			type: 'openregister.trigger-object',
			status: 'completed',
			itemsIn: 1,
			itemsOut: 1,
			durationMs: 4,
		},
		{
			transition: 'filter',
			type: 'openregister.filter',
			status: 'completed',
			itemsIn: 1,
			itemsOut: 1,
			durationMs: 1,
		},
		{
			transition: 'read',
			type: 'openregister.object-read',
			status: 'failed',
			input: { subject: 'e2236ef7' },
			error: 'Subject "e2236ef7" no longer exists.',
			durationMs: 7,
		},
	],
}

describe('the flow overview route', () => {
	it('opens from an index row instead of the editor', () => {
		const manifest = JSON.parse(
			fs.readFileSync(path.join(ROOT, 'src', 'manifest.json'), 'utf8'),
		)
		const flows = manifest.pages.find((page) => page.id === 'flows')
		expect(flows.config.rowRoute).toBe('flow-overview')
		// The editor keeps its address: /flows/new and ?run= links land there.
		expect(manifest.pages.find((page) => page.id === 'flowDetail').route).toBe(
			'/flows/:id',
		)
	})

	it('is registered as a named route in main.js', () => {
		const main = fs.readFileSync(path.join(ROOT, 'src', 'main.js'), 'utf8')
		expect(main).toMatch(
			/name: 'flow-overview',\s+path: '\/flows\/:id\/overview',\s+component: \(\) => import\('\.\/views\/flows\/FlowOverview\.vue'\)/,
		)
	})
})

describe('the derivations', () => {
	it('orders steps along the edges, not the storage order', () => {
		expect(orderedNodes(FLOW.nodes, FLOW.edges).map((node) => node.id)).toEqual([
			'trigger',
			'filter',
			'read',
			'write',
		])
	})

	it('keeps a node the edges never reach, at the end', () => {
		const nodes = [...FLOW.nodes, { id: 'orphan', type: 'openregister.end' }]
		const ids = orderedNodes(nodes, FLOW.edges).map((node) => node.id)
		expect(ids).toContain('orphan')
	})

	it('counts the loaded runs by outcome', () => {
		const runs = [
			{ status: 'completed' },
			...Array.from({ length: 9 }, () => ({ status: 'failed' })),
			{ status: 'stopped' },
		]
		expect(runCounts(runs)).toEqual({
			total: 11,
			completed: 1,
			failed: 9,
			stopped: 1,
			active: 0,
		})
	})

	it('counts a clean End as completed and a stop from a check as stopped', () => {
		const runs = [
			{ status: 'stopped', outcome: 'completed' },
			{ status: 'stopped', outcome: 'stopped' },
		]
		expect(runCounts(runs)).toMatchObject({ completed: 1, stopped: 1 })
	})

	it('shows the outcome of a run, else its status', () => {
		expect(shownStatus({ status: 'stopped', outcome: 'completed' })).toBe(
			'completed',
		)
		expect(shownStatus({ status: 'stopped' })).toBe('stopped')
	})

	it('has no average when no step recorded a duration', () => {
		expect(
			averageDuration([{ log: [] }, { log: [{ status: 'completed' }] }]),
		).toBeNull()
		expect(
			averageDuration([
				{ ...FAILED_RUN, status: 'running' },
				{ log: [{ durationMs: 8 }] },
			]),
		).toBe(10)
	})

	it('sums the step durations of one run', () => {
		expect(runStepTime(FAILED_RUN)).toBe(12)
	})

	it('measures a finished run from its start to its end, not by its step time', () => {
		const parent = {
			status: 'completed',
			created: '2026-12-30T11:45:09+00:00',
			updated: '2026-12-30T11:49:17+00:00',
			log: [{ durationMs: 4000 }, { durationMs: 800 }],
		}
		expect(runDuration(parent)).toBe(248000)
		expect(runStepTime(parent)).toBe(4800)
	})

	it('measures a finished run to its stored end time, not to the last update of its row', () => {
		const run = {
			status: 'completed',
			created: '2026-12-30T11:45:09+00:00',
			finishedAt: '2026-12-30T11:49:17+00:00',
			updated: '2026-12-30T12:49:17+00:00',
			log: [],
		}
		expect(runDuration(run)).toBe(248000)
		expect(runDuration({ ...run, finishedAt: null })).toBe(3848000)
	})

	it('falls back to the step time for a run that has not finished', () => {
		const running = {
			status: 'running',
			created: '2026-12-30T11:45:09+00:00',
			updated: '2026-12-30T11:49:17+00:00',
			log: [{ durationMs: 30 }],
		}
		expect(runDuration(running)).toBe(30)
		expect(runDuration({ status: 'completed', log: [{ durationMs: 7 }] })).toBe(
			7,
		)
		expect(runDuration({ status: 'completed', log: [] })).toBeNull()
	})

	it('names the ways a run starts in a sentence, not by its key', () => {
		expect(triggerLabel('sub-flow')).toBe('Started by another flow')
		expect(triggerLabel('retry')).toBe('A retry of an earlier run')
		expect(triggerLabel('schedule')).toBe('On a schedule')
		expect(triggerLabel('something-new')).toBe('something-new')
	})

	it('reads the write outcomes in total and per write step', () => {
		const outcomes = runWriteOutcomes({
			summary: {
				outcomes: { created: 0, updated: 0, unchanged: 1, failed: 0 },
				steps: {
					upsert: {
						type: 'openregister.upsert',
						outcomes: { unchanged: 1 },
					},
				},
			},
		})
		expect(outcomes.total.map((row) => [row.key, row.count])).toEqual([
			['created', 0],
			['updated', 0],
			['unchanged', 1],
			['failed', 0],
		])
		expect(outcomes.steps.upsert.map((row) => [row.key, row.count])).toEqual([
			['created', 0],
			['updated', 0],
			['unchanged', 1],
			['failed', 0],
		])
	})

	it('lists the rarer outcomes only when they happened', () => {
		const outcomes = runWriteOutcomes({
			summary: {
				outcomes: { created: 2, deleted: 1, failed: 3 },
				steps: {
					write: { outcomes: { created: 2, deleted: 1, failed: 3 } },
				},
			},
		})
		expect(outcomes.total.map((row) => row.key)).toEqual([
			'created',
			'updated',
			'unchanged',
			'deleted',
			'failed',
		])
		expect(outcomes.total.find((row) => row.key === 'failed').count).toBe(3)
	})

	it('keeps plain reads apart from the objects a run changed', () => {
		const { changed, read } = splitReads([
			{
				node: 'poll',
				objects: [{ action: 'read', objectUuid: 'r1' }],
			},
			{
				node: 'upsert',
				objects: [
					{ action: 'read', objectUuid: 'r2' },
					{ action: 'update', objectUuid: 'w1' },
				],
			},
		])
		expect(changed).toEqual([
			{ node: 'upsert', objects: [{ action: 'update', objectUuid: 'w1' }] },
		])
		expect(read.map((object) => object.objectUuid)).toEqual(['r1', 'r2'])
		expect(splitReads(null)).toEqual({ changed: [], read: [] })
	})

	it('names where an object lives, keeping the id of a name it could not read', () => {
		const names = { registers: { 37: 'Jira' }, schemas: { 529: 'Issue' } }
		expect(placeLabel({ register: 37, schema: 529 }, names)).toBe('Jira › Issue')
		expect(placeLabel({ register: 37, schema: 530 }, names)).toBe('Jira › 530')
		expect(placeLabel({ register: 'zaken', schema: 'zaak' })).toBe(
			'zaken › zaak',
		)
		expect(placeLabel({})).toBe('')
	})

	it('has no write outcomes for a run without a write step', () => {
		expect(runWriteOutcomes({ summary: { outcomes: {}, steps: {} } })).toBeNull()
		expect(runWriteOutcomes({})).toBeNull()
		expect(runWriteOutcomes(null)).toBeNull()
	})

	it('treats queued, running and suspended as running', () => {
		expect(
			['queued', 'running', 'suspended', 'completed'].map((status) =>
				matchesRunFilter({ status }, 'running'),
			),
		).toEqual([true, true, true, false])
	})

	it('names the failed step and its place in the graph', () => {
		const ordered = orderedNodes(FLOW.nodes, FLOW.edges)
		const names = { 'openregister.object-read': 'Read objects' }
		expect(failedStep(FAILED_RUN, { ordered, names })).toEqual({
			nodeId: 'read',
			position: 3,
			label: 'Read objects',
			error: 'Subject "e2236ef7" no longer exists.',
		})
	})

	it('reads an End step as completed and a stop from a check as stopped', () => {
		const nodes = [
			{ id: 'end', type: 'openregister.end' },
			{ id: 'gate', type: 'x' },
		]
		const log = [
			{ transition: 'end', status: 'stopped', checkId: null },
			{ transition: 'gate', status: 'stopped', checkId: 'budget' },
		]
		const rows = stepRows({ log }, { ordered: orderedNodes(nodes, []) })
		expect(rows.map((row) => row.status)).toEqual(['completed', 'stopped'])
	})

	it('merges a node logged many times and lists unreached nodes', () => {
		const run = {
			log: [
				{ transition: 'trigger', status: 'completed', durationMs: 2 },
				{ transition: 'filter', status: 'suspended', reason: 'waiting' },
				{ transition: 'filter', status: 'suspended', reason: 'waiting' },
			],
		}
		const rows = stepRows(run, { ordered: orderedNodes(FLOW.nodes, FLOW.edges) })
		expect(rows.map((row) => [row.nodeId, row.times, row.reached])).toEqual([
			['trigger', 1, true],
			['filter', 2, true],
			['read', 0, false],
			['write', 0, false],
		])
	})
})

describe('the run page', () => {
	beforeEach(() => jest.clearAllMocks())

	/**
	 * Answer the run page's reads.
	 *
	 * @param {object} run The run the API serves.
	 * @return {void}
	 */
	function serve(run) {
		axios.get.mockImplementation((url) => {
			if (url === `/apps/openregister/api/v1/flow-runs/${run.uuid}`) {
				return Promise.resolve({ data: run })
			}
			if (url === '/apps/openregister/api/v1/flows/flow-1') {
				return Promise.resolve({ data: FLOW })
			}
			if (url === '/apps/openregister/api/v1/flows/flow-1/versions') {
				return Promise.resolve({
					data: {
						results: [
							{ version: 1, semver: '1.0.0', status: 'published' },
						],
					},
				})
			}
			if (url === '/apps/openregister/api/v1/flow/node-catalog') {
				return Promise.resolve({ data: CATALOG })
			}
			if (url.endsWith('/objects')) {
				return Promise.resolve({ data: { nodes: [] } })
			}
			return Promise.resolve({ data: { results: [] } })
		})
	}

	it('renders the run at its own address instead of handing over to the editor', async () => {
		serve(FAILED_RUN)
		const vm = makeVm(FlowRunDetail, { uuid: 'run-1' })
		await vm.load()
		expect(vm.$router.replace).not.toHaveBeenCalled()
		expect(vm.run.uuid).toBe('run-1')
		expect(vm.loading).toBe(false)
		expect(vm.versionLabel).toBe('v1.0.0')
		expect(vm.canvasRoute).toEqual({
			path: '/flows/flow-1',
			query: { run: 'run-1' },
		})
	})

	it('links the runs it started and names the flow of the run that started it', async () => {
		const parent = { uuid: 'parent-1', flowId: 'flow-poll', status: 'completed' }
		const child = {
			uuid: 'child-1',
			flowId: 'flow-upsert',
			parentRunUuid: 'run-1',
			status: 'completed',
			created: '2026-12-30T11:46:00+00:00',
		}
		const stray = {
			uuid: 'child-2',
			flowId: 'flow-x',
			parentRunUuid: 'other',
			status: 'failed',
		}
		const run = { ...FAILED_RUN, parentRunUuid: 'parent-1' }
		serve(run)
		const served = axios.get.getMockImplementation()
		axios.get.mockImplementation((url, options) => {
			if (url === '/apps/openregister/api/v1/flow-runs') {
				expect(options.params.parentRunUuid).toBe('run-1')
				return Promise.resolve({ data: { results: [child, stray] } })
			}
			if (url === '/apps/openregister/api/v1/flow-runs/parent-1') {
				return Promise.resolve({ data: parent })
			}
			if (url === '/apps/openregister/api/v1/flows/flow-poll') {
				return Promise.resolve({ data: { name: 'jira-issues-poll' } })
			}
			if (url === '/apps/openregister/api/v1/flows/flow-upsert') {
				return Promise.resolve({ data: { name: 'jira-issue-upsert' } })
			}
			return served(url, options)
		})
		const vm = makeVm(FlowRunDetail, { uuid: 'run-1' })
		await vm.load()
		expect(vm.childRuns.map((row) => row.uuid)).toEqual(['child-1'])
		expect(vm.childFlowName(child)).toBe('jira-issue-upsert')
		expect(vm.parentFlowName).toBe('jira-issues-poll')
	})

	it('lists no started runs and shows the parent by its id when they cannot be read', async () => {
		serve({ ...FAILED_RUN, parentRunUuid: 'parent-9' })
		const served = axios.get.getMockImplementation()
		axios.get.mockImplementation((url, options) => {
			if (url.startsWith('/apps/openregister/api/v1/flow-runs/parent-9')) {
				return Promise.reject(new Error('gone'))
			}
			return served(url, options)
		})
		const vm = makeVm(FlowRunDetail, { uuid: 'run-1' })
		await vm.load()
		expect(vm.childRuns).toEqual([])
		expect(vm.parentFlowName).toBe('')
	})

	it('reads the titles of the objects it changed, but not of deleted or read ones', async () => {
		serve(FAILED_RUN)
		const served = axios.get.getMockImplementation()
		const asked = []
		axios.get.mockImplementation((url, options) => {
			if (url.endsWith('/objects')) {
				return Promise.resolve({
					data: {
						nodes: [
							{
								node: 'write',
								objects: [
									{
										action: 'update',
										register: 37,
										schema: 529,
										objectUuid: 'o-1',
									},
									{
										action: 'delete',
										register: 37,
										schema: 529,
										objectUuid: 'o-2',
									},
									{
										action: 'read',
										register: 37,
										schema: 529,
										objectUuid: 'o-3',
									},
									{
										action: 'create',
										register: 37,
										schema: 529,
										objectUuid: 'o-4',
									},
								],
							},
						],
					},
				})
			}
			if (url.startsWith('/apps/openregister/api/objects/')) {
				asked.push(url)
				if (url.endsWith('/o-1')) {
					return Promise.resolve({
						data: { '@self': { name: 'PROJ-12 Login fails' } },
					})
				}
				return Promise.reject(new Error('forbidden'))
			}
			return served(url, options)
		})
		const vm = makeVm(FlowRunDetail, { uuid: 'run-1' })
		await vm.load()
		expect(asked).toEqual([
			'/apps/openregister/api/objects/37/529/o-1',
			'/apps/openregister/api/objects/37/529/o-4',
		])
		expect(vm.objectTitles).toEqual({ 'o-1': 'PROJ-12 Login fails' })
	})

	it('titles the browser tab after the run and the flow', async () => {
		serve(FAILED_RUN)
		const vm = makeVm(FlowRunDetail, { uuid: 'run-1' })
		await vm.load()
		expect(vm.documentTitle).toBe(`Run of ${FLOW.name} - Register`)
	})

	it('shows the wall-clock duration, the step time and the write outcomes', async () => {
		serve({
			...FAILED_RUN,
			status: 'completed',
			error: null,
			created: '2026-12-30T11:45:09+00:00',
			updated: '2026-12-30T11:49:17+00:00',
			summary: {
				outcomes: { created: 0, updated: 0, unchanged: 1, failed: 0 },
				steps: { write: { outcomes: { unchanged: 1 } } },
			},
		})
		const vm = makeVm(FlowRunDetail, { uuid: 'run-1' })
		await vm.load()
		expect(vm.durationMs).toBe(248000)
		expect(vm.stepTimeMs).toBe(12)
		expect(vm.outcomeText(vm.outcomes.total)).toBe(
			'Created 0, Updated 0, Unchanged 1, Failed 0',
		)
		expect(vm.outcomeText(vm.outcomes.steps.write)).toBe(
			'Created 0, Updated 0, Unchanged 1, Failed 0',
		)
	})
	it('names the failed step in the alert', async () => {
		serve(FAILED_RUN)
		const vm = makeVm(FlowRunDetail, { uuid: 'run-1' })
		await vm.load()
		expect(vm.failure).toEqual({
			title: 'Stopped at step 3, Read objects',
			error: 'Subject "e2236ef7" no longer exists.',
		})
		expect(vm.steps.map((step) => step.reached)).toEqual([
			true,
			true,
			true,
			false,
		])
	})

	it('still shows the error of a failed run without a step log', async () => {
		serve({ ...FAILED_RUN, log: [] })
		const vm = makeVm(FlowRunDetail, { uuid: 'run-1' })
		await vm.load()
		expect(vm.failure).toEqual({
			title: 'This run failed',
			error: FAILED_RUN.error,
		})
	})

	it('shows a run parked for consent as waiting, not as failed', async () => {
		const parked = {
			...FAILED_RUN,
			status: 'awaiting_consent',
			log: [],
			error: 'Waiting for "m.jansen" to allow "admin" to act as them.',
		}
		serve(parked)
		const vm = makeVm(FlowRunDetail, { uuid: 'run-1' })
		await vm.load()
		expect(vm.failure).toBeNull()
		expect(vm.consentWait).toEqual({
			title: 'Waiting for consent',
			error: parked.error,
		})
	})

	it('says a dry run wrote nothing, and only for a dry run', async () => {
		serve({ ...FAILED_RUN, mode: 'dry-run' })
		const vm = makeVm(FlowRunDetail, { uuid: 'run-1' })
		await vm.load()
		expect(vm.isDryRun).toBe(true)

		serve({ ...FAILED_RUN, mode: 'run' })
		const real = makeVm(FlowRunDetail, { uuid: 'run-1' })
		await real.load()
		expect(real.isDryRun).toBe(false)
	})

	it('says there is no such run and stays put', async () => {
		axios.get.mockRejectedValue({ response: { status: 404 } })
		const vm = makeVm(FlowRunDetail, { uuid: 'gone' })
		await vm.load()
		expect(vm.run).toBeNull()
		expect(vm.loading).toBe(false)
		expect(vm.$router.replace).not.toHaveBeenCalled()
		expect(vm.$router.push).not.toHaveBeenCalled()
	})

	it('offers retry on a finished run and opens the new run', async () => {
		serve(FAILED_RUN)
		axios.post.mockResolvedValue({ data: { uuid: 'run-2' } })
		const vm = makeVm(FlowRunDetail, { uuid: 'run-1' })
		await vm.load()
		expect(vm.canRetry).toBe(true)
		expect(vm.canResume).toBe(false)
		await vm.retry()
		expect(axios.post).toHaveBeenCalledWith(
			'/apps/openregister/api/v1/flow-runs/run-1/retry',
			{},
		)
		expect(vm.$router.push).toHaveBeenCalledWith({
			name: 'flow-run-detail',
			params: { uuid: 'run-2' },
		})
	})

	it('offers resume only on a suspended run', async () => {
		serve({ ...FAILED_RUN, status: 'completed', error: null })
		const vm = makeVm(FlowRunDetail, { uuid: 'run-1' })
		await vm.load()
		expect(vm.canResume).toBe(false)
		vm.run = { ...vm.run, status: 'suspended' }
		expect(vm.canResume).toBe(true)
		expect(vm.canRetry).toBe(false)
	})

	it("shows a refusal in the server's own words", async () => {
		serve(FAILED_RUN)
		axios.post.mockRejectedValue({
			response: {
				data: {
					error: 'Only a finished run can be retried; this one is running.',
				},
			},
		})
		const vm = makeVm(FlowRunDetail, { uuid: 'run-1' })
		await vm.load()
		await vm.retry()
		expect(vm.actionError).toBe(
			'Only a finished run can be retried; this one is running.',
		)
		expect(vm.busy).toBe(false)
	})
})

describe('the flow overview', () => {
	beforeEach(() => jest.clearAllMocks())

	it('loads the flow, its versions, step names and runs', async () => {
		axios.get.mockImplementation((url, options) => {
			if (url === '/apps/openregister/api/v1/flows/flow-1') {
				return Promise.resolve({ data: FLOW })
			}
			if (url === '/apps/openregister/api/v1/flow/node-catalog') {
				return Promise.resolve({ data: CATALOG })
			}
			if (url === '/apps/openregister/api/v1/flow-runs') {
				expect(options.params.flowId).toBe('flow-1')
				return Promise.resolve({
					data: {
						results: [
							FAILED_RUN,
							{
								uuid: 'run-0',
								status: 'completed',
								log: [{ durationMs: 8 }],
							},
						],
					},
				})
			}
			return Promise.resolve({
				data: {
					results: [{ version: 1, semver: '1.0.0', status: 'published' }],
				},
			})
		})
		const vm = makeVm(FlowOverview, { id: 'flow-1' })
		await vm.load()
		expect(vm.flow.name).toBe('Enquiry to lead')
		expect(vm.steps.map((node) => node.id)).toEqual([
			'trigger',
			'filter',
			'read',
			'write',
		])
		expect(vm.lastRun.uuid).toBe('run-1')
		expect(vm.counts).toMatchObject({ total: 2, completed: 1, failed: 1 })
		// A finished run counts its wall-clock time: the failed run started and
		// ended in the same second, the other one recorded only step time.
		expect(vm.averageMs).toBe(4)
		expect(vm.stoppedAt(FAILED_RUN)).toBe(
			'Read objects: Subject "e2236ef7" no longer exists.',
		)
		expect(vm.versionLabel(1)).toBe('v1.0.0')
		vm.setFilter('failed')
		expect(vm.filteredRuns.map((run) => run.uuid)).toEqual(['run-1'])
	})

	it('a queued or running run is not yet the last run (REQ-FS-012)', () => {
		const vm = makeVm(FlowOverview, { id: 'flow-1' })
		vm.runs = [
			{ uuid: 'run-q', status: 'queued' },
			{ uuid: 'run-r', status: 'running' },
			{ uuid: 'run-done', status: 'completed' },
		]
		expect(vm.lastRun.uuid).toBe('run-done')
		vm.runs = [{ uuid: 'run-q', status: 'queued' }]
		expect(vm.lastRun).toBeNull()
	})

	it('says there is no such flow', async () => {
		axios.get.mockRejectedValue({ response: { status: 404 } })
		const vm = makeVm(FlowOverview, { id: 'gone' })
		await vm.load()
		expect(vm.flow).toBeNull()
		expect(vm.loading).toBe(false)
	})

	it('switches the flow off by sending only enabled', async () => {
		axios.put.mockResolvedValue({ data: { ...FLOW, enabled: false } })
		const vm = makeVm(FlowOverview, { id: 'flow-1' })
		vm.flow = { ...FLOW }
		await vm.toggleEnabled()
		expect(axios.put).toHaveBeenCalledWith(
			'/apps/openregister/api/v1/flows/flow-1',
			{ enabled: false },
		)
		expect(vm.flow.enabled).toBe(false)
	})

	it('opens the run that run now started', async () => {
		axios.post.mockResolvedValue({ data: { uuid: 'run-9' } })
		const vm = makeVm(FlowOverview, { id: 'flow-1' })
		vm.flow = { ...FLOW }
		await vm.runNow()
		expect(vm.$router.push).toHaveBeenCalledWith({
			name: 'flow-run-detail',
			params: { uuid: 'run-9' },
		})
	})

	it('shows why run now was refused', async () => {
		axios.post.mockRejectedValue({
			response: {
				status: 403,
				data: {
					error: 'This flow has no owner, so it cannot run. Adopt it first.',
					verdict: 'no-owner',
				},
			},
		})
		const vm = makeVm(FlowOverview, { id: 'flow-1' })
		vm.flow = { ...FLOW, owner: null }
		await vm.runNow()
		expect(vm.actionError).toBe(
			'This flow has no owner, so it cannot run. Adopt it first.',
		)
	})

	it('adopts a flow that has no owner', async () => {
		axios.post.mockResolvedValue({ data: { ...FLOW, owner: 'admin' } })
		const vm = makeVm(FlowOverview, { id: 'flow-1' })
		vm.flow = { ...FLOW, owner: null }
		await vm.adopt()
		expect(axios.post).toHaveBeenCalledWith(
			'/apps/openregister/api/v1/flows/flow-1/adopt',
			{},
		)
		expect(vm.flow.owner).toBe('admin')
	})
})

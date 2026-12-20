import type { APIRequestContext, Locator, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * THE OBJECT-WRITE STEP, READ ON THE RUN PAGE.
 *
 * Each test builds a small flow around one "Write an object" step, runs it
 * with seed items through the editor's synchronous test-run endpoint, and then
 * opens the run's own page (/flow-runs/:uuid) in the browser. The assertions
 * are what an author sees there: the run's status, the step's status, its
 * items in and out, and the step's input, output or error as the page prints
 * them. Where a scenario's outcome is a stored object (an untouched title, a
 * removed row) the page's output is cross-checked against the register.
 *
 * Why a run page and not the canvas: the canvas journeys of the three seed
 * flows live in ci/flow-object-write.spec.ts. A run started from the editor
 * is the same run an author debugs, and the run page is the only screen that
 * shows a step's payload and its refusal. That is the outcome every scenario
 * here describes.
 *
 * HERMETIC. It creates its own register, schemas, objects and flows, and
 * removes them.
 *
 * @spec openspec/specs/flow-object-write-node/spec.md
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import * as path from 'path'
import { FlowRunPage } from '../_page-routes.ts'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const API = '/index.php/apps/openregister/api'

/** A short unique suffix so a re-run against the same instance never collides. */
const RUN = Math.random().toString(36).slice(2, 10)
const REGISTER = `e2e write run page ${RUN}`

test.use({ storageState: STORAGE_STATE, viewport: { width: 1400, height: 1000 } })
test.describe.configure({ mode: 'serial', timeout: 120_000 })

let admin: APIRequestContext
let registerId = ''

const schemas: Record<string, string> = {}
const schemaSlugs: Record<string, string> = {}
const flows: string[] = []

/** One node of a flow graph. */
interface FlowNode {
	id: string
	type: string
	config: Record<string, unknown>
	exit?: boolean
	onError?: string
}

/** What a test run answered. */
interface RunResult {
	uuid: string
	status: string
	log: Array<Record<string, any>>
}

/** An object id from either the `@self` envelope or a flat body. */
function idOf(body: Record<string, any>): string {
	return String(body?.['@self']?.id ?? body?.id ?? body?.uuid ?? '')
}

/**
 * Create an object in one of this suite's schemas and return its id.
 *
 * @param schema The schema key.
 * @param data The object's data.
 */
async function create(
	schema: string,
	data: Record<string, unknown>,
): Promise<string> {
	const res = await admin.post(`${API}/objects/${registerId}/${schemas[schema]}`, {
		data,
	})
	expect(res.ok(), `create in ${schema} failed: ${await res.text()}`).toBeTruthy()

	return idOf(await res.json())
}

/**
 * Read one object back, or null when it is gone.
 *
 * @param schema The schema key.
 * @param id The object's id.
 */
async function read(
	schema: string,
	id: string,
): Promise<Record<string, any> | null> {
	const res = await admin.get(
		`${API}/objects/${registerId}/${schemas[schema]}/${id}`,
	)
	if (res.status() === 404) {
		return null
	}
	expect(res.ok(), `read ${id} failed: ${await res.text()}`).toBeTruthy()

	return res.json()
}

/**
 * Whether an object sits in the deleted-objects list, i.e. it was soft-deleted
 * and can still be restored, rather than physically removed.
 *
 * @param id The object's id.
 */
async function softDeleted(id: string): Promise<boolean> {
	const res = await admin.get(`${API}/deleted?_limit=500`)
	expect(res.ok(), `the deleted list failed: ${await res.text()}`).toBeTruthy()
	const rows = ((await res.json()).results ?? []) as Array<Record<string, any>>

	return rows.some((row) => String(row.id ?? row?.['@self']?.id) === id)
}

/**
 * Every object of a schema whose data holds the given value under the key.
 *
 * @param schema The schema key.
 * @param key The property.
 * @param value The value.
 */
async function find(
	schema: string,
	key: string,
	value: string,
): Promise<Array<Record<string, any>>> {
	const res = await admin.get(
		`${API}/objects/${registerId}/${schemas[schema]}?${key}=${encodeURIComponent(value)}&_limit=100`,
	)
	expect(res.ok(), `list ${schema} failed: ${await res.text()}`).toBeTruthy()
	const rows = ((await res.json()).results ?? []) as Array<Record<string, any>>

	return rows.filter(
		(row) => String(row[key] ?? row?.object?.[key] ?? '') === value,
	)
}

/**
 * The config of a write step aimed at one of this suite's schemas.
 *
 * @param schema The schema key.
 * @param config The rest of the step's config.
 */
function writeTo(
	schema: string,
	config: Record<string, unknown>,
): Record<string, unknown> {
	return { register: registerId, schema: schemas[schema], ...config }
}

/**
 * Save a flow as a draft and test-run it with seed items, the way the editor's
 * test run does. A test run walks the draft synchronously, so the run is over
 * when this returns.
 *
 * @param name A label for the flow.
 * @param nodes The flow's nodes; consecutive nodes are connected in order.
 * @param seedItems The items the first step receives.
 */
async function runFlow(
	name: string,
	nodes: FlowNode[],
	seedItems: Array<Record<string, unknown>>,
): Promise<RunResult> {
	const edges = nodes
		.slice(1)
		.map((node, i) => ({ id: `e${i}`, from: nodes[i].id, to: node.id }))
	const saved = await admin.post(`${API}/flows`, {
		data: {
			name: `${REGISTER} ${name}`,
			description: 'e2e',
			trigger: 'manual',
			nodes,
			edges,
		},
	})
	expect(saved.status(), await saved.text()).toBe(201)
	const flow = await saved.json()
	flows.push(String(flow.id))

	const ran = await admin.post(`${API}/flow-runs/test`, {
		data: { flowId: flow.id, seedItems },
	})
	expect(ran.status(), await ran.text()).toBe(200)
	const run = await ran.json()
	expect(String(run.uuid ?? '')).not.toBe('')

	return run as RunResult
}

/**
 * Open a run's page and return the step row of the write step.
 *
 * @param page The page.
 * @param run The run.
 * @param label The step's label as the page names it.
 */
async function openRun(
	page: Page,
	run: RunResult,
	label = 'Write an object',
): Promise<Locator> {
	await page.goto(`/index.php/apps/openregister${FlowRunPage(run.uuid)}`, {
		waitUntil: 'domcontentloaded',
	})
	const steps = page.getByTestId('run-detail-steps')
	await expect(steps).toBeVisible({ timeout: 30_000 })
	const row = steps.locator('li.runSteps__row', { hasText: label }).first()
	await expect(row, `the run page shows no "${label}" step`).toBeVisible()

	return row
}

/**
 * The step's printed output, opening the "Show input and output" fold first.
 *
 * @param row The step row.
 */
async function outputOf(row: Locator): Promise<string> {
	const fold = row.locator('summary', { hasText: 'Show input and output' })
	await expect(fold, 'a succeeded step offers its input and output').toBeVisible()
	await fold.click()
	const output = row
		.locator('.runSteps__io > div', {
			has: row
				.page()
				.locator('.runSteps__term', { hasText: /^\s*Output\s*$/ }),
		})
		.locator('pre')
	await expect(output).toBeVisible()

	return (await output.textContent()) ?? ''
}

/**
 * The step's printed error. A failed step shows it without a fold.
 *
 * @param row The step row.
 */
async function errorOf(row: Locator): Promise<string> {
	await expect(row).toHaveClass(/runSteps__row--failed/)
	const error = row
		.locator('.runSteps__io > div', {
			has: row.page().locator('.runSteps__term', { hasText: /^\s*Error\s*$/ }),
		})
		.locator('pre')
	await expect(error).toBeVisible()

	return (await error.textContent()) ?? ''
}

/**
 * Everything the step's "Show input and output" fold prints: input, output and
 * any note. A step that failed under onError continue is not marked failed; the
 * engine carries the failure on in the item, and this is where the page shows it.
 *
 * @param row The step row.
 */
async function foldOf(row: Locator): Promise<string> {
	const fold = row.locator('summary', { hasText: 'Show input and output' })
	await expect(fold).toBeVisible()
	await fold.click()
	const io = row.locator('.runSteps__io')
	await expect(io).toBeVisible()

	return (await io.textContent()) ?? ''
}

/**
 * The output items as the page printed them.
 *
 * @param row The step row.
 */
async function itemsOf(row: Locator): Promise<Array<Record<string, any>>> {
	const parsed = JSON.parse(await outputOf(row))

	return (Array.isArray(parsed) ? parsed : (parsed.items ?? [parsed])) as Array<
		Record<string, any>
	>
}

/** The `json` of an output item, whichever shape the page printed. */
function jsonOf(item: Record<string, any>): Record<string, any> {
	return (item.json ?? item) as Record<string, any>
}

test.beforeAll(async () => {
	admin = await pwRequest.newContext({
		baseURL: BASE,
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
			'OCS-APIRequest': 'true',
			Accept: 'application/json',
		},
	})

	const reg = await admin.post(`${API}/registers`, {
		data: { title: REGISTER, description: 'e2e' },
	})
	expect(reg.ok(), `register create failed: ${await reg.text()}`).toBeTruthy()
	const regBody = await reg.json()
	registerId = String(regBody.id)

	const shapes: Record<
		string,
		{
			properties: Record<string, unknown>
			required?: string[]
			appendOnly?: boolean
		}
	> = {
		item: {
			properties: {
				title: { type: 'string' },
				status: { type: 'string' },
				sourceId: { type: 'string' },
				tenant: { type: 'string' },
				source: { type: 'string' },
				count: { type: 'integer' },
				tags: { type: 'array', items: { type: 'string' } },
				address: {
					type: 'object',
					properties: {
						streetName: { type: 'string' },
						houseNumber: { type: 'integer' },
					},
				},
			},
		},
		strict: {
			properties: { title: { type: 'string' }, note: { type: 'string' } },
			required: ['title'],
		},
		named: {
			properties: { name: { type: 'string' }, label: { type: 'string' } },
		},
		ledger: {
			properties: { entry: { type: 'string' } },
			appendOnly: true,
		},
	}
	for (const [key, shape] of Object.entries(shapes)) {
		const sch = await admin.post(`${API}/schemas`, {
			data: {
				title: `e2e ${key} ${RUN}`,
				description: 'e2e',
				properties: shape.properties,
				required: shape.required ?? [],
				appendOnly: shape.appendOnly ?? false,
			},
		})
		expect(
			sch.ok(),
			`schema ${key} create failed: ${await sch.text()}`,
		).toBeTruthy()
		const body = await sch.json()
		schemas[key] = String(body.id)
		schemaSlugs[key] = String(body.slug ?? '')
	}

	const linked = await admin.put(`${API}/registers/${registerId}`, {
		data: { title: REGISTER, schemas: Object.values(schemas).map(Number) },
	})
	expect(
		linked.ok(),
		`linking the schemas failed: ${await linked.text()}`,
	).toBeTruthy()
})

test.afterAll(async () => {
	for (const flow of flows) {
		await admin.delete(`${API}/flows/${flow}`)
	}
	for (const schema of Object.values(schemas)) {
		await admin.delete(`${API}/schemas/${schema}`)
	}
	if (registerId !== '') {
		await admin.delete(`${API}/registers/${registerId}`)
	}
	await admin.dispose()
})

test.describe('flow-object-write-node: what the run page shows of a write', () => {
	// @e2e flow-object-write-node::each-item-produces-one-write
	// @e2e flow-object-write-node::provenance-is-preserved
	// @e2e flow-object-write-node::the-output-item-carries-the-saved-object
	// @e2e flow-object-write-node::a-step-under-the-cap-writes-normally
	test('three items make three objects, each output item naming its object and its input', async ({
		page,
	}) => {
		const tag = `three-${RUN}`
		const run = await runFlow(
			'three',
			[
				{
					id: 'write',
					type: 'openregister.object-write',
					exit: true,
					config: writeTo('item', {
						operation: 'create',
						fields: { title: '{{name}}', sourceId: tag },
						maxWrites: 5,
					}),
				},
			],
			[{ name: 'Alpha' }, { name: 'Bravo' }, { name: 'Charlie' }],
		)

		const row = await openRun(page, run)
		await expect(page.getByTestId('run-detail-status')).toContainText(
			'Completed',
		)
		await expect(row).toContainText('Items in: 3')
		await expect(row).toContainText('Items out: 3')

		const items = await itemsOf(row)
		expect(items).toHaveLength(3)
		expect(items.map((item) => jsonOf(item).title)).toEqual([
			'Alpha',
			'Bravo',
			'Charlie',
		])
		for (const [index, item] of items.entries()) {
			expect(
				String(jsonOf(item).uuid ?? jsonOf(item)?.['@self']?.id ?? ''),
				'the output item names the saved object',
			).toMatch(/^[0-9a-f-]{36}$/)
			expect(
				item.pairedItem?.item ?? item.pairedItem,
				'each output item points at its input item',
			).toBe(index)
		}

		expect(await find('item', 'sourceId', tag)).toHaveLength(3)
	})

	// @e2e flow-object-write-node::an-address-is-written-from-case-answers
	test('a nested address is templated from the answers, and its house number cast to the schema type', async ({
		page,
	}) => {
		const run = await runFlow(
			'address',
			[
				{
					id: 'write',
					type: 'openregister.object-write',
					exit: true,
					config: writeTo('item', {
						operation: 'create',
						fields: {
							title: `address ${RUN}`,
							address: {
								streetName: '{{answers.straat}}',
								houseNumber: '{{answers.nr}}',
							},
						},
					}),
				},
			],
			[{ answers: { straat: 'Korenmolenstraat', nr: '8' } }],
		)

		const row = await openRun(page, run)
		await expect(page.getByTestId('run-detail-status')).toContainText(
			'Completed',
		)
		const [item] = await itemsOf(row)
		expect(jsonOf(item).address).toEqual({
			streetName: 'Korenmolenstraat',
			houseNumber: 8,
		})
	})

	// @e2e flow-object-write-node::a-missing-nested-value-fails-with-its-path
	test('with onMissing fail, a nested value that resolves to nothing fails the step naming its path', async ({
		page,
	}) => {
		const run = await runFlow(
			'nested-missing',
			[
				{
					id: 'write',
					type: 'openregister.object-write',
					exit: true,
					config: writeTo('item', {
						operation: 'create',
						onMissing: 'fail',
						fields: {
							title: `nested ${RUN}`,
							address: {
								streetName: '{{answers.straat}}',
								houseNumber: '{{answers.nr}}',
							},
						},
					}),
				},
			],
			[{ answers: { straat: 'Korenmolenstraat' } }],
		)

		const row = await openRun(page, run)
		await expect(page.getByTestId('run-detail-status')).not.toContainText(
			'Completed',
		)
		expect(await errorOf(row)).toContain('address.houseNumber')
		expect(await find('item', 'title', `nested ${RUN}`)).toHaveLength(0)
	})

	// @e2e flow-object-write-node::text-that-is-not-a-number-stays-text
	test('text that is not a number reaches the save as text, and the validator decides', async ({
		page,
	}) => {
		const run = await runFlow(
			'acht',
			[
				{
					id: 'write',
					type: 'openregister.object-write',
					exit: true,
					config: writeTo('item', {
						operation: 'create',
						fields: { title: `acht ${RUN}`, count: '{{nr}}' },
					}),
				},
			],
			[{ nr: 'acht' }],
		)

		const row = await openRun(page, run)
		await expect(page.getByTestId('run-detail-status')).not.toContainText(
			'Completed',
		)
		const error = await errorOf(row)
		expect(error, 'the validator, not the cast, refuses "acht"').toMatch(
			/count/i,
		)
		expect(error).not.toMatch(/could not be cast|cast failed/i)
		expect(await find('item', 'title', `acht ${RUN}`)).toHaveLength(0)
	})

	// @e2e flow-object-write-node::a-dotted-path-is-substituted
	// @e2e flow-object-write-node::a-whole-value-template-keeps-its-type
	// @e2e flow-object-write-node::a-literal-value-is-passed-through
	// @e2e flow-object-write-node::an-unresolved-placeholder-does-not-become-an-empty-string
	// @e2e flow-object-write-node::an-empty-nested-object-is-omitted-rather-than-sent
	test('placeholders, whole-value templates and literals land as authored; an unresolved one is left out', async ({
		page,
	}) => {
		const tag = `tpl-${RUN}`
		const run = await runFlow(
			'templates',
			[
				{
					id: 'write',
					type: 'openregister.object-write',
					exit: true,
					config: writeTo('item', {
						operation: 'create',
						fields: {
							title: '{{contact.name}}',
							tags: '{{tags}}',
							source: 'hydra-console',
							sourceId: tag,
							status: '{{missing.path}}',
							address: {
								streetName: '{{nowhere.street}}',
								houseNumber: '{{nowhere.nr}}',
							},
						},
					}),
				},
			],
			[{ contact: { name: 'Alpha' }, tags: ['a', 'b'] }],
		)

		const row = await openRun(page, run)
		await expect(page.getByTestId('run-detail-status')).toContainText(
			'Completed',
		)
		const json = jsonOf((await itemsOf(row))[0])
		expect(json.title).toBe('Alpha')
		expect(json.tags, 'a whole-value template keeps the array').toEqual([
			'a',
			'b',
		])
		expect(json.source).toBe('hydra-console')
		expect(
			json.status ?? null,
			'an unresolved placeholder never becomes ""',
		).not.toBe('')
		expect(
			json.address ?? null,
			'a nested map that resolved to nothing is not sent as {}',
		).not.toEqual({})

		const [stored] = await find('item', 'sourceId', tag)
		expect(stored, 'the object was written').toBeTruthy()
		expect(stored.status ?? null).toBeNull()
		expect(stored.address ?? null).not.toEqual({})
	})

	// @e2e flow-object-write-node::replacement-is-opt-in-and-honoured
	// @e2e flow-object-write-node::replace-defaults-to-false
	test('an update keeps the unmapped title unless replace is switched on', async ({
		page,
	}) => {
		const kept = await create('item', {
			title: 'Alpha',
			status: 'open',
			sourceId: `keep-${RUN}`,
		})
		const replaced = await create('item', {
			title: 'Alpha',
			status: 'open',
			sourceId: `swap-${RUN}`,
		})

		const patch = await runFlow(
			'patch',
			[
				{
					id: 'write',
					type: 'openregister.object-write',
					exit: true,
					config: writeTo('item', {
						operation: 'update',
						match: [{ property: 'sourceId', value: '{{key}}' }],
						fields: { status: 'closed' },
					}),
				},
			],
			[{ key: `keep-${RUN}` }],
		)
		let row = await openRun(page, patch)
		await expect(page.getByTestId('run-detail-status')).toContainText(
			'Completed',
		)
		let json = jsonOf((await itemsOf(row))[0])
		expect(json.status).toBe('closed')
		expect(json.title, 'with no replace key the update is a patch').toBe('Alpha')
		expect((await read('item', kept))?.title).toBe('Alpha')

		const put = await runFlow(
			'replace',
			[
				{
					id: 'write',
					type: 'openregister.object-write',
					exit: true,
					config: writeTo('item', {
						operation: 'update',
						replace: true,
						match: [{ property: 'sourceId', value: '{{key}}' }],
						fields: { status: 'closed', sourceId: '{{key}}' },
					}),
				},
			],
			[{ key: `swap-${RUN}` }],
		)
		row = await openRun(page, put)
		await expect(page.getByTestId('run-detail-status')).toContainText(
			'Completed',
		)
		json = jsonOf((await itemsOf(row))[0])
		expect(json.status).toBe('closed')
		expect(json.title ?? null, 'replace sends only the mapped fields').toBeNull()
		expect((await read('item', replaced))?.title ?? null).toBeNull()
	})

	// @e2e flow-object-write-node::a-rejected-write-surfaces-as-a-step-failure
	// @e2e flow-object-write-node::a-validation-error-reaches-the-run-log
	// @e2e flow-object-write-node::failure-never-yields-a-hollow-success
	test('a payload the schema rejects fails the step with the validator message and no items out', async ({
		page,
	}) => {
		const run = await runFlow(
			'invalid',
			[
				{
					id: 'write',
					type: 'openregister.object-write',
					exit: true,
					onError: 'stop',
					config: writeTo('strict', {
						operation: 'create',
						fields: { note: `no title ${RUN}` },
					}),
				},
			],
			[{ any: 'thing' }],
		)

		const row = await openRun(page, run)
		await expect(page.getByTestId('run-detail-status')).not.toContainText(
			'Completed',
		)
		await expect(page.getByTestId('run-detail-failure')).toBeVisible()
		expect(await errorOf(row)).toContain('title')
		await expect(row).not.toContainText('Items out: 1')
		expect(await find('strict', 'note', `no title ${RUN}`)).toHaveLength(0)
	})

	// @e2e flow-object-write-node::the-onerror-policy-is-honoured
	test('the same failing step with onError continue lets the run go on and still records the failure', async ({
		page,
	}) => {
		const run = await runFlow(
			'continue',
			[
				{
					id: 'write',
					type: 'openregister.object-write',
					onError: 'continue',
					config: writeTo('strict', {
						operation: 'create',
						fields: { note: `continue ${RUN}` },
					}),
				},
				{
					id: 'after',
					type: 'openregister.set-fields',
					exit: true,
					config: { set: { after: RUN } },
				},
			],
			[{ any: 'thing' }],
		)

		const row = await openRun(page, run)
		await expect(
			row,
			'under continue the step is not reported as having stopped the run',
		).not.toHaveClass(/runSteps__row--failed/)
		expect(
			await foldOf(row),
			'the failure is still on the page, with the validator naming title',
		).toContain('title')
		const after = page
			.getByTestId('run-detail-steps')
			.locator('li.runSteps__row', { hasText: 'Edit fields' })
			.first()
		await expect(after, 'the run went on past the failed step').toBeVisible()
		await expect(after).not.toContainText('Not reached')
	})

	// @e2e flow-object-write-node::a-deleted-register-fails-the-step
	test('a register that no longer exists fails the step, naming it', async ({
		page,
	}) => {
		const gone = `gone-register-${RUN}`
		const run = await runFlow(
			'gone',
			[
				{
					id: 'write',
					type: 'openregister.object-write',
					exit: true,
					config: {
						register: gone,
						schema: schemas.item,
						operation: 'create',
						fields: { title: 'x' },
					},
				},
			],
			[{ any: 'thing' }],
		)

		const row = await openRun(page, run)
		await expect(page.getByTestId('run-detail-status')).not.toContainText(
			'Completed',
		)
		expect(await errorOf(row)).toContain(gone)
	})
})

test.describe('flow-object-write-node: a guarded delete, read on the run page', () => {
	// @e2e flow-object-write-node::delete-removes-exactly-the-matched-object
	// @e2e flow-object-write-node::a-delete-reports-what-it-removed
	// @e2e flow-object-write-node::delete-is-soft-delete-and-is-audited
	// @e2e flow-object-write-node::the-delete-is-attributed-to-the-run-owner
	// @e2e flow-object-write-node::the-write-is-attributed-to-the-run-owner
	test('a delete removes the one matched object, says so, and the trail names the run owner', async ({
		page,
	}) => {
		const target = await create('item', {
			title: 'Delete me',
			sourceId: `del-${RUN}`,
		})
		const bystander = await create('item', {
			title: 'Keep me',
			sourceId: `bystander-${RUN}`,
		})

		const run = await runFlow(
			'delete',
			[
				{
					id: 'write',
					type: 'openregister.object-write',
					exit: true,
					config: writeTo('item', {
						operation: 'delete',
						confirmDelete: true,
						match: [{ property: 'sourceId', value: '{{key}}' }],
					}),
				},
			],
			[{ key: `del-${RUN}` }],
		)

		const row = await openRun(page, run)
		await expect(page.getByTestId('run-detail-status')).toContainText(
			'Completed',
		)
		await expect(page.getByText('Started by').locator('..')).toContainText(ADMIN)
		const json = jsonOf((await itemsOf(row))[0])
		expect(json.deleted).toBe(true)
		expect(JSON.stringify(json)).toContain(target)

		expect(
			await read('item', target),
			'the matched object is gone from the register',
		).toBeNull()
		expect(
			await softDeleted(target),
			'it was soft-deleted, not physically removed',
		).toBe(true)
		expect(
			(await read('item', bystander))?.title,
			'nothing else was touched',
		).toBe('Keep me')

		const trail = await admin.get(
			`${API}/objects/${registerId}/${schemas.item}/${target}/audit-trails`,
		)
		expect(trail.ok(), await trail.text()).toBeTruthy()
		const entries = ((await trail.json()).results ?? []) as Array<
			Record<string, any>
		>
		const actions = entries.map((entry) => String(entry.action))
		expect(actions, 'a soft delete leaves an audit entry').toContain('delete')
		expect(actions).toContain('create')
		for (const entry of entries) {
			expect(entry.user, 'every write is attributed to the run owner').toBe(
				ADMIN,
			)
		}
	})

	// @e2e flow-object-write-node::an-ambiguous-delete-match-fails-rather-than-choosing
	test('a delete whose match finds three objects fails naming the count and deletes none', async ({
		page,
	}) => {
		const ids = [
			await create('item', { title: 'one', sourceId: `triple-${RUN}` }),
			await create('item', { title: 'two', sourceId: `triple-${RUN}` }),
			await create('item', { title: 'three', sourceId: `triple-${RUN}` }),
		]
		const run = await runFlow(
			'ambiguous-delete',
			[
				{
					id: 'write',
					type: 'openregister.object-write',
					exit: true,
					config: writeTo('item', {
						operation: 'delete',
						confirmDelete: true,
						match: [{ property: 'sourceId', value: `triple-${RUN}` }],
					}),
				},
			],
			[{ any: 'thing' }],
		)

		const row = await openRun(page, run)
		expect(await errorOf(row)).toContain('3 objects')
		for (const id of ids) {
			expect(
				await read('item', id),
				'none of the three was deleted',
			).not.toBeNull()
		}
	})

	// @e2e flow-object-write-node::a-delete-matching-nothing-errors-by-default
	// @e2e flow-object-write-node::a-delete-matching-nothing-can-be-configured-as-a-no-op
	// @e2e flow-object-write-node::a-skipped-delete-is-distinguishable-from-a-performed-one
	test('a delete matching nothing fails by default, and with onNoMatch skip emits deleted false', async ({
		page,
	}) => {
		const strict = await runFlow(
			'nomatch',
			[
				{
					id: 'write',
					type: 'openregister.object-write',
					exit: true,
					config: writeTo('item', {
						operation: 'delete',
						confirmDelete: true,
						match: [{ property: 'sourceId', value: `nobody-${RUN}` }],
					}),
				},
			],
			[{ any: 'thing' }],
		)
		let row = await openRun(page, strict)
		await expect(page.getByTestId('run-detail-status')).not.toContainText(
			'Completed',
		)
		expect(await errorOf(row)).toMatch(/match/i)

		const skip = await runFlow(
			'skip',
			[
				{
					id: 'write',
					type: 'openregister.object-write',
					exit: true,
					config: writeTo('item', {
						operation: 'delete',
						confirmDelete: true,
						onNoMatch: 'skip',
						match: [{ property: 'sourceId', value: `nobody-${RUN}` }],
					}),
				},
			],
			[{ marker: `skip-${RUN}` }],
		)
		row = await openRun(page, skip)
		await expect(page.getByTestId('run-detail-status')).toContainText(
			'Completed',
		)
		const json = jsonOf((await itemsOf(row))[0])
		expect(json.deleted).toBe(false)
		expect(json.marker, 'a skipped delete carries the input item on').toBe(
			`skip-${RUN}`,
		)
	})

	// @e2e flow-object-write-node::a-delete-is-scoped-to-the-configured-register-and-schema
	test('a delete matching a uuid that lives in another schema finds nothing and leaves it alone', async ({
		page,
	}) => {
		const elsewhere = await create('named', { name: `elsewhere ${RUN}` })
		const run = await runFlow(
			'scoped',
			[
				{
					id: 'write',
					type: 'openregister.object-write',
					exit: true,
					config: writeTo('item', {
						operation: 'delete',
						confirmDelete: true,
						match: [{ property: 'uuid', value: '{{uuid}}' }],
					}),
				},
			],
			[{ uuid: elsewhere }],
		)

		const row = await openRun(page, run)
		await expect(page.getByTestId('run-detail-status')).not.toContainText(
			'Completed',
		)
		expect(await errorOf(row)).toMatch(/match/i)
		expect((await read('named', elsewhere))?.name).toBe(`elsewhere ${RUN}`)
	})

	// @e2e flow-object-write-node::no-hard-delete-or-retention-sweep-key-is-reachable
	// @e2e flow-object-write-node::a-bypass-key-in-the-configuration-has-no-effect
	test('hardDelete, _retentionSweep and _rbac in a step config change nothing: the delete stays soft', async ({
		page,
	}) => {
		const target = await create('item', {
			title: 'soft',
			sourceId: `soft-${RUN}`,
		})
		const run = await runFlow(
			'bypass',
			[
				{
					id: 'write',
					type: 'openregister.object-write',
					exit: true,
					config: writeTo('item', {
						operation: 'delete',
						confirmDelete: true,
						hardDelete: true,
						_retentionSweep: true,
						_rbac: false,
						match: [{ property: 'sourceId', value: `soft-${RUN}` }],
					}),
				},
			],
			[{ any: 'thing' }],
		)
		const row = await openRun(page, run)
		await expect(page.getByTestId('run-detail-status')).toContainText(
			'Completed',
		)
		expect(jsonOf((await itemsOf(row))[0]).deleted).toBe(true)
		expect(
			await softDeleted(target),
			'hardDelete had no effect: the object can still be restored',
		).toBe(true)

		const trail = await admin.get(
			`${API}/objects/${registerId}/${schemas.item}/${target}/audit-trails`,
		)
		const actions = (
			((await trail.json()).results ?? []) as Array<Record<string, any>>
		).map((entry) => String(entry.action))
		expect(
			actions,
			'the delete is still audited, so it went the ordinary soft path',
		).toContain('delete')
	})
})

test.describe('flow-object-write-node: matches, read on the run page', () => {
	// @e2e flow-object-write-node::a-match-on-uuid-resolves-the-object-a-read-emitted
	test('a read step hands a uuid to a delete step, which removes exactly that object', async ({
		page,
	}) => {
		const target = await create('named', {
			name: `read-then-delete ${RUN}`,
			label: 'target',
		})
		const other = await create('named', { name: `stays ${RUN}`, label: 'other' })
		const run = await runFlow(
			'read-delete',
			[
				{
					id: 'read',
					type: 'openregister.object-read',
					config: {
						register: registerId,
						schema: schemas.named,
						filters: { label: 'target' },
						fanOut: true,
					},
				},
				{
					id: 'write',
					type: 'openregister.object-write',
					exit: true,
					config: writeTo('named', {
						operation: 'delete',
						confirmDelete: true,
						match: [{ property: 'uuid', value: '{{uuid}}' }],
					}),
				},
			],
			[{ any: 'thing' }],
		)

		const row = await openRun(page, run)
		await expect(page.getByTestId('run-detail-status')).toContainText(
			'Completed',
		)
		const json = jsonOf((await itemsOf(row))[0])
		expect(json.deleted).toBe(true)
		expect(JSON.stringify(json)).toContain(target)
		expect(await read('named', target)).toBeNull()
		expect((await read('named', other))?.label).toBe('other')
	})

	// @e2e flow-object-write-node::a-schema-property-shadows-a-metadata-field-of-the-same-name
	test('a match on name addresses the schema property name, not the metadata name', async ({
		page,
	}) => {
		const id = await create('named', { name: `shadow ${RUN}`, label: 'before' })
		const run = await runFlow(
			'shadow',
			[
				{
					id: 'write',
					type: 'openregister.object-write',
					exit: true,
					config: writeTo('named', {
						operation: 'update',
						match: [{ property: 'name', value: `shadow ${RUN}` }],
						fields: { label: 'after' },
					}),
				},
			],
			[{ any: 'thing' }],
		)

		const row = await openRun(page, run)
		await expect(page.getByTestId('run-detail-status')).toContainText(
			'Completed',
		)
		expect(jsonOf((await itemsOf(row))[0]).label).toBe('after')
		expect((await read('named', id))?.label).toBe('after')
	})

	// @e2e flow-object-write-node::a-match-that-could-never-resolve-is-refused
	test('a match naming a key the schema does not have fails the item naming that key', async ({
		page,
	}) => {
		const run = await runFlow(
			'nonsense',
			[
				{
					id: 'write',
					type: 'openregister.object-write',
					exit: true,
					config: writeTo('item', {
						operation: 'update',
						match: [{ property: 'nonsense', value: 'x' }],
						fields: { status: 'x' },
					}),
				},
			],
			[{ any: 'thing' }],
		)

		const row = await openRun(page, run)
		await expect(page.getByTestId('run-detail-status')).not.toContainText(
			'Completed',
		)
		expect(await errorOf(row)).toContain('nonsense')
	})

	// @e2e flow-object-write-node::two-pairs-narrow-to-one-object
	// @e2e flow-object-write-node::pairs-are-anded-not-ored
	// @e2e flow-object-write-node::an-ambiguous-composite-match-fails
	test('two pairs narrow to one tenant, are ANDed, and a pair two objects share is ambiguous', async ({
		page,
	}) => {
		const key = `pair-${RUN}`
		const a = await create('item', {
			sourceId: key,
			tenant: 'A',
			status: 'open',
		})
		const b = await create('item', {
			sourceId: key,
			tenant: 'B',
			status: 'open',
		})
		const c = await create('item', {
			sourceId: `other-${RUN}`,
			tenant: 'A',
			status: 'open',
		})

		const narrow = await runFlow(
			'narrow',
			[
				{
					id: 'write',
					type: 'openregister.object-write',
					exit: true,
					config: writeTo('item', {
						operation: 'update',
						match: [
							{ property: 'sourceId', value: key },
							{ property: 'tenant', value: '{{tenant}}' },
						],
						fields: { status: 'closed' },
					}),
				},
			],
			[{ tenant: 'A' }],
		)
		let row = await openRun(page, narrow)
		await expect(page.getByTestId('run-detail-status')).toContainText(
			'Completed',
		)
		expect(JSON.stringify(jsonOf((await itemsOf(row))[0]))).toContain(a)
		expect((await read('item', a))?.status).toBe('closed')
		expect(
			(await read('item', b))?.status,
			'the other tenant is not matched',
		).toBe('open')
		expect(
			(await read('item', c))?.status,
			'matching one pair only is not a match',
		).toBe('open')

		await create('item', { sourceId: key, tenant: 'C', status: 'open' })
		const both = await runFlow(
			'both',
			[
				{
					id: 'write',
					type: 'openregister.object-write',
					exit: true,
					config: writeTo('item', {
						operation: 'update',
						match: [
							{ property: 'sourceId', value: key },
							{ property: 'status', value: '{{status}}' },
						],
						fields: { title: 'written' },
					}),
				},
			],
			[{ status: 'open' }],
		)
		row = await openRun(page, both)
		await expect(page.getByTestId('run-detail-status')).not.toContainText(
			'Completed',
		)
		expect(await errorOf(row)).toContain('2 objects')
		expect(
			(await read('item', b))?.title ?? null,
			'neither object is written',
		).toBeNull()
	})

	// @e2e flow-object-write-node::an-unresolved-placeholder-in-a-match-value-fails-the-item
	test('a match value that does not resolve fails the item instead of matching on the rest', async ({
		page,
	}) => {
		const key = `unresolved-${RUN}`
		const id = await create('item', {
			sourceId: key,
			tenant: 'A',
			status: 'open',
		})
		const run = await runFlow(
			'unresolved-match',
			[
				{
					id: 'write',
					type: 'openregister.object-write',
					exit: true,
					config: writeTo('item', {
						operation: 'update',
						match: [
							{ property: 'sourceId', value: key },
							{ property: 'tenant', value: '{{missing.path}}' },
						],
						fields: { status: 'closed' },
					}),
				},
			],
			[{ any: 'thing' }],
		)

		const row = await openRun(page, run)
		expect(await errorOf(row)).toContain('tenant')
		expect((await read('item', id))?.status).toBe('open')
	})
})

test.describe('flow-object-write-node: the write cap, read on the run page', () => {
	// @e2e flow-object-write-node::exceeding-the-cap-fails-the-step
	// @e2e flow-object-write-node::the-cap-is-never-silently-truncated
	test('fifty items against a cap of ten fail the step, naming the cap and the writes done', async ({
		page,
	}) => {
		const tag = `cap-${RUN}`
		const items = Array.from({ length: 50 }, (_, i) => ({ n: String(i) }))
		const run = await runFlow(
			'cap',
			[
				{
					id: 'write',
					type: 'openregister.object-write',
					exit: true,
					config: writeTo('item', {
						operation: 'create',
						maxWrites: 10,
						fields: { title: '{{n}}', sourceId: tag },
					}),
				},
			],
			items,
		)

		const row = await openRun(page, run)
		await expect(page.getByTestId('run-detail-status')).not.toContainText(
			'Completed',
		)
		const error = await errorOf(row)
		expect(error).toContain('write cap of 10')
		expect(error, 'the error says how many writes were done').toContain(
			'10 writes were performed',
		)
		expect(
			await find('item', 'sourceId', tag),
			'writes done before the cap stay, the rest are not silently dropped as success',
		).toHaveLength(10)
	})

	// @e2e flow-object-write-node::exceeding-the-cap-honours-onerror
	test('a cap failure under onError continue lets the run go on', async ({
		page,
	}) => {
		const run = await runFlow(
			'cap-continue',
			[
				{
					id: 'write',
					type: 'openregister.object-write',
					onError: 'continue',
					config: writeTo('item', {
						operation: 'create',
						maxWrites: 1,
						fields: { title: '{{n}}', sourceId: `capc-${RUN}` },
					}),
				},
				{
					id: 'after',
					type: 'openregister.set-fields',
					exit: true,
					config: { set: { after: RUN } },
				},
			],
			[{ n: '1' }, { n: '2' }],
		)

		const row = await openRun(page, run)
		expect(
			await errorOf(row),
			'the cap failure is recorded on the step',
		).toContain('write cap of 1')
		const after = page
			.getByTestId('run-detail-steps')
			.locator('li.runSteps__row', { hasText: 'Edit fields' })
			.first()
		await expect(after).toBeVisible()
		await expect(after).not.toContainText('Not reached')
	})

	// @e2e flow-object-write-node::deletes-count-against-the-cap
	test('deletes count against the cap: two deletes under a cap of one stop after the first', async ({
		page,
	}) => {
		const first = await create('item', { sourceId: `capdel-1-${RUN}` })
		const second = await create('item', { sourceId: `capdel-2-${RUN}` })
		const run = await runFlow(
			'cap-delete',
			[
				{
					id: 'write',
					type: 'openregister.object-write',
					exit: true,
					config: writeTo('item', {
						operation: 'delete',
						confirmDelete: true,
						maxWrites: 1,
						match: [{ property: 'sourceId', value: '{{key}}' }],
					}),
				},
			],
			[{ key: `capdel-1-${RUN}` }, { key: `capdel-2-${RUN}` }],
		)

		const row = await openRun(page, run)
		await expect(page.getByTestId('run-detail-status')).not.toContainText(
			'Completed',
		)
		expect(await errorOf(row)).toContain('write cap of 1')
		expect(await read('item', first)).toBeNull()
		expect(
			await read('item', second),
			'the second delete was over the cap',
		).not.toBeNull()
	})
})

test.describe('flow-object-write-node: guards that hold whatever the step says', () => {
	// @e2e flow-object-write-node::an-append-only-schema-refuses-the-delete
	test('a guarded delete on an append-only schema fails with the append-only refusal and the entry stays', async ({
		page,
	}) => {
		const entry = await create('ledger', { entry: `kept ${RUN}` })
		const run = await runFlow(
			'append-only',
			[
				{
					id: 'write',
					type: 'openregister.object-write',
					exit: true,
					config: writeTo('ledger', {
						operation: 'delete',
						confirmDelete: true,
						match: [{ property: 'uuid', value: '{{uuid}}' }],
					}),
				},
			],
			[{ uuid: entry }],
		)

		const row = await openRun(page, run)
		await expect(page.getByTestId('run-detail-status')).not.toContainText(
			'Completed',
		)
		expect(await errorOf(row)).toMatch(/append-only/i)
		expect((await read('ledger', entry))?.entry, 'the entry is unchanged').toBe(
			`kept ${RUN}`,
		)
	})

	// @e2e flow-object-write-node::a-silent-key-does-not-suppress-the-audit-trail
	test('silent true in a step config still leaves the audit entry', async ({
		page,
	}) => {
		const tag = `silent-${RUN}`
		const run = await runFlow(
			'silent',
			[
				{
					id: 'write',
					type: 'openregister.object-write',
					exit: true,
					config: writeTo('item', {
						operation: 'create',
						silent: true,
						fields: { title: 'quiet', sourceId: tag },
					}),
				},
			],
			[{ any: 'thing' }],
		)

		const row = await openRun(page, run)
		await expect(page.getByTestId('run-detail-status')).toContainText(
			'Completed',
		)
		const json = jsonOf((await itemsOf(row))[0])
		const id = String(json.uuid ?? json?.['@self']?.id ?? '')
		expect(id).toMatch(/^[0-9a-f-]{36}$/)

		const trail = await admin.get(
			`${API}/objects/${registerId}/${schemas.item}/${id}/audit-trails`,
		)
		expect(trail.ok(), await trail.text()).toBeTruthy()
		const actions = (
			((await trail.json()).results ?? []) as Array<Record<string, any>>
		).map((entry) => String(entry.action))
		expect(actions, 'silent did not suppress the audit trail').toContain(
			'create',
		)
	})

	// @e2e flow-object-write-node::the-default-applies-when-no-cap-is-configured
	test('with no maxWrites on the step, the instance default cap stops the step', async ({
		page,
	}) => {
		const key = `/ocs/v2.php/apps/provisioning_api/api/v1/config/apps/openregister/flowObjectWriteMaxWrites?format=json`
		// The provisioning config routes demand a password confirmed in the last
		// 30 minutes. The shared admin context rides the session cookie of its
		// first request, which this late in the file is older than that, so the
		// write goes through a context of its own: a fresh basic-auth login.
		const config = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		const set = await config.post(key, { form: { value: '2' } })
		expect(
			set.ok(),
			`setting the instance cap failed: ${await set.text()}`,
		).toBeTruthy()
		try {
			const tag = `default-cap-${RUN}`
			const run = await runFlow(
				'default-cap',
				[
					{
						id: 'write',
						type: 'openregister.object-write',
						exit: true,
						config: writeTo('item', {
							operation: 'create',
							fields: { title: '{{n}}', sourceId: tag },
						}),
					},
				],
				[{ n: '1' }, { n: '2' }, { n: '3' }],
			)

			const row = await openRun(page, run)
			await expect(page.getByTestId('run-detail-status')).not.toContainText(
				'Completed',
			)
			expect(await errorOf(row)).toContain('write cap of 2')
			expect(await find('item', 'sourceId', tag)).toHaveLength(2)
		} finally {
			await config.delete(key)
			await config.dispose()
		}
	})
})

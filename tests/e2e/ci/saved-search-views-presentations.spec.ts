import type { APIRequestContext, Locator, Page, Request } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * SAVED SEARCH VIEWS: board and calendar presentations on the Tables page
 * (openspec/specs/saved-search-views/spec.md, REQ-VIEW-PRES-01, REQ-VIEW-KANBAN-02,
 * REQ-VIEW-KANBAN-03, REQ-VIEW-CAL-04, REQ-VIEW-PRES-05), driven in the browser.
 *
 * @e2e saved-search-views::legacy-view-still-renders-as-table
 * @e2e saved-search-views::save-a-kanban-view
 * @e2e saved-search-views::reject-an-unrenderable-presentation
 * @e2e saved-search-views::columns-from-an-enum-status
 * @e2e saved-search-views::or-dispatches-to-the-shared-component
 * @e2e saved-search-views::legal-move-persists
 * @e2e saved-search-views::illegal-transition-snaps-back
 * @e2e saved-search-views::objects-appear-on-their-date
 *
 * The task schema carries a lifecycle on `status` (todo -> doing -> done, and
 * nothing back to todo), so dragging a card is judged by the real guarded
 * object write path: a legal move is stored, an illegal one is refused by the
 * server and the card returns with the server's reason on screen.
 *
 * Hermetic: its own schema, register, records and views, removed at the end.
 * It replaces spec-coverage/object-views-kanban-calendar.spec.ts, which was
 * never admitted and activated views by reaching into the Pinia store.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const VIEWS = `${API}/v1/views`
const RUN = Math.random().toString(36).slice(2, 10)
const SCHEMA_TITLE = `Taken ${RUN}`
const REGISTER_TITLE = `Takenregister ${RUN}`

const PROPERTIES = {
	title: { type: 'string', title: 'Title' },
	status: { type: 'string', title: 'Status', enum: ['todo', 'doing', 'done'] },
	priority: { type: 'string', title: 'Priority', enum: ['low', 'high'] },
	dueDate: { type: 'string', title: 'Due date', format: 'date' },
}
const LIFECYCLE = {
	field: 'status',
	initial: 'todo',
	transitions: {
		start: { from: ['todo'], to: 'doing' },
		finish: { from: ['doing'], to: 'done' },
	},
}

/** A day of the month the calendar opens on, `months` months from now. */
function day(dayOfMonth: number, months = 0): string {
	const now = new Date()
	return new Date(
		Date.UTC(now.getUTCFullYear(), now.getUTCMonth() + months, dayOfMonth),
	)
		.toISOString()
		.slice(0, 10)
}

// One todo, two doing, one done this month, and one todo two months out
// (outside the calendar's visible range, padding days included).
const TASKS = [
	{ title: `Aanvraag ${RUN}`, status: 'todo', priority: 'low', dueDate: day(3) },
	{
		title: `Beoordeling ${RUN}`,
		status: 'doing',
		priority: 'high',
		dueDate: day(8),
	},
	{ title: `Controle ${RUN}`, status: 'doing', priority: 'low', dueDate: day(14) },
	{ title: `Decharge ${RUN}`, status: 'done', priority: 'high', dueDate: day(20) },
	{ title: `Later ${RUN}`, status: 'todo', priority: 'low', dueDate: day(10, 2) },
]

let api: APIRequestContext
let registerId = ''
let schemaId = ''
const uuids: Record<string, string> = {}
const views: string[] = []

/** Create a view over the API and remember it for cleanup. */
async function seedView(
	name: string,
	presentation: Record<string, unknown> | null,
): Promise<string> {
	const res = await api.post(VIEWS, {
		data: {
			name,
			isPublic: false,
			isDefault: false,
			query: {
				registers: [Number(registerId)],
				schemas: [Number(schemaId)],
				searchTerms: [],
				facetFilters: {},
				enabledFacets: {},
			},
			...(presentation ? { presentation } : {}),
		},
	})
	expect(res.status(), await res.text()).toBeLessThan(300)
	const body = await res.json()
	const id = String((body.view ?? body).id)
	views.push(id)
	return id
}

/** The stored view, as the API reads it. */
async function storedView(id: string): Promise<Record<string, any>> {
	const res = await api.get(`${VIEWS}/${id}`)
	expect(res.ok(), await res.text()).toBeTruthy()
	const body = await res.json()
	return body.view ?? body
}

/** The stored record, as the API reads it. */
async function storedTask(title: string): Promise<Record<string, any>> {
	const res = await api.get(
		`${API}/objects/${registerId}/${schemaId}/${uuids[title]}`,
	)
	expect(res.ok(), await res.text()).toBeTruthy()
	return res.json()
}

/** Open the Tables page and load a view from the sidebar's Views tab. */
async function openView(page: Page, name: string): Promise<void> {
	await page.goto('/index.php/apps/openregister/tables')
	const support = page.locator('[data-testid-modal="cn-support-dialog"]')
	if (
		await support.waitFor({ state: 'visible', timeout: 3_000 }).then(
			() => true,
			() => false,
		)
	) {
		await support.getByRole('button', { name: 'Close' }).click()
		await support.waitFor({ state: 'hidden' })
	}
	await page.getByRole('tab', { name: 'Views' }).click()
	await page
		.locator('.viewRow', { hasText: name })
		.getByRole('button', { name: 'Load view' })
		.click()
}

/** A board column by its title. */
function column(page: Page, value: string): Locator {
	return page.locator('.cn-object-kanban__column').filter({
		has: page.locator('.cn-object-kanban__column-title', {
			hasText: new RegExp(`^\\s*${value}\\s*$`),
		}),
	})
}

/** A card on the board by its record's title. */
function card(page: Page, title: string): Locator {
	return page.locator('.cn-object-kanban__card').filter({ hasText: title })
}

/** Drag a card onto another column's card list, as a user does with the mouse. */
async function dragCard(page: Page, title: string, toValue: string): Promise<void> {
	const from = await card(page, title).boundingBox()
	const to = await column(page, toValue)
		.locator('.cn-object-kanban__column-cards')
		.boundingBox()
	expect(from, 'the card is on screen').not.toBeNull()
	expect(to, 'the target column is on screen').not.toBeNull()
	await page.mouse.move(from!.x + from!.width / 2, from!.y + from!.height / 2)
	await page.mouse.down()
	await page.mouse.move(
		from!.x + from!.width / 2 + 10,
		from!.y + from!.height / 2 + 10,
		{ steps: 5 },
	)
	await page.mouse.move(
		to!.x + to!.width / 2,
		to!.y + Math.min(to!.height - 10, 40),
		{ steps: 20 },
	)
	await page.mouse.up()
}

/** Whether a request is the object write for one record. */
function objectWrite(title: string) {
	return (req: Request) =>
		req.method() === 'PUT'
		&& req.url().includes('/objects/')
		&& req.url().includes(uuids[title])
}

test.describe.configure({ mode: 'serial' })

test.describe('saved views shown as a board or a calendar', () => {
	test.use({ viewport: { width: 1600, height: 1000 } })

	test.beforeAll(async () => {
		api = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		const schema = await api.post(`${API}/schemas`, {
			data: {
				title: SCHEMA_TITLE,
				slug: `taken-${RUN}`,
				properties: PROPERTIES,
				'x-openregister-lifecycle': LIFECYCLE,
			},
		})
		expect(schema.status(), await schema.text()).toBe(201)
		schemaId = String((await schema.json()).id)
		const register = await api.post(`${API}/registers`, {
			data: {
				title: REGISTER_TITLE,
				slug: `takenregister-${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.status(), await register.text()).toBe(201)
		registerId = String((await register.json()).id)

		// Every record starts in `todo` and walks the lifecycle to its state.
		const path = {
			doing: ['doing'],
			done: ['doing', 'done'],
			todo: [] as string[],
		}
		for (const task of TASKS) {
			const created = await api.post(
				`${API}/objects/${registerId}/${schemaId}`,
				{ data: { ...task, status: 'todo' } },
			)
			expect(created.status(), await created.text()).toBe(201)
			const body = await created.json()
			const uuid = String(body['@self']?.id ?? body.id)
			uuids[task.title] = uuid
			for (const status of path[task.status as keyof typeof path]) {
				const moved = await api.put(
					`${API}/objects/${registerId}/${schemaId}/${uuid}`,
					{ data: { ...task, status } },
				)
				expect(moved.ok(), await moved.text()).toBeTruthy()
			}
		}
	})

	test.afterAll(async () => {
		for (const id of views) await api.delete(`${VIEWS}/${id}`)
		for (const uuid of Object.values(uuids))
			await api.delete(`${API}/objects/${registerId}/${schemaId}/${uuid}`)
		if (registerId !== '') await api.delete(`${API}/registers/${registerId}`)
		if (schemaId !== '') await api.delete(`${API}/schemas/${schemaId}`)
		await api.dispose()
	})

	test('a view saved without a presentation reads as a table and renders the table', async ({
		page,
	}) => {
		const name = `Lijst ${RUN}`
		const id = await seedView(name, null)
		const stored = await storedView(id)
		expect(stored.presentation?.viewType ?? 'table').toBe('table')

		await openView(page, name)
		await expect(
			page.locator('table tbody tr').filter({ hasText: RUN }),
		).toHaveCount(TASKS.length)
		await expect(page.locator('.cn-object-kanban')).toHaveCount(0)
		await expect(page.locator('.cn-object-calendar')).toHaveCount(0)
	})

	test('an editor saves the view as a board grouped by status and reads it back', async ({
		page,
	}) => {
		const name = `Lijst ${RUN}`
		await openView(page, name)
		await expect(
			page.locator('table tbody tr').filter({ hasText: RUN }),
		).toHaveCount(TASKS.length)

		await page.getByTestId('view-presentation-switch-open').click()
		const dialog = page.getByRole('dialog', { name: 'Presentation' })
		await dialog.getByText('Board', { exact: true }).click()
		await dialog.getByTestId('cn-view-presentation-group').click()
		await page.getByRole('option', { name: 'Status' }).click()
		const saved = page.waitForRequest(
			(req) => req.method() === 'PUT' && req.url().includes('/api/v1/views/'),
		)
		await page.getByTestId('view-presentation-apply').click()
		expect((await saved).postDataJSON().presentation).toMatchObject({
			viewType: 'kanban',
			kanban: { groupByField: 'status' },
		})

		await expect(page.locator('.cn-object-kanban__column')).toHaveCount(3)
		const stored = await storedView(views[0])
		expect(stored.presentation).toMatchObject({
			viewType: 'kanban',
			kanban: { groupByField: 'status' },
		})

		// Opened again, the stored view is a board.
		await openView(page, name)
		await expect(page.locator('.cn-object-kanban__column')).toHaveCount(3)
		await expect(page.locator('table tbody tr')).toHaveCount(0)
	})

	test('a board grouped by a field the schema no longer has is refused with the field named', async ({
		page,
	}) => {
		const name = `Prioriteit ${RUN}`
		const id = await seedView(name, null)
		await openView(page, name)
		await page.getByTestId('view-presentation-switch-open').click()
		const dialog = page.getByRole('dialog', { name: 'Presentation' })
		await dialog.getByText('Board', { exact: true }).click()
		await dialog.getByTestId('cn-view-presentation-group').click()
		await page.getByRole('option', { name: 'Priority' }).click()

		// The schema loses `priority` after the picker offered it.
		const { priority, ...withoutPriority } = PROPERTIES
		expect(priority.enum).toHaveLength(2)
		const stripped = await api.put(`${API}/schemas/${schemaId}`, {
			data: {
				title: SCHEMA_TITLE,
				properties: withoutPriority,
				'x-openregister-lifecycle': LIFECYCLE,
				acknowledgeBreaking: true,
			},
		})
		expect(stripped.ok(), await stripped.text()).toBeTruthy()
		try {
			const refused = page.waitForResponse(
				(res) =>
					res.request().method() === 'PUT'
					&& res.url().includes(`/api/v1/views/${id}`),
			)
			await page.getByTestId('view-presentation-apply').click()
			expect((await refused).status()).toBeGreaterThanOrEqual(400)
			await expect(
				dialog.getByTestId('cn-view-presentation-error-kanban.groupByField'),
			).toBeVisible()
			await expect(dialog).toBeVisible()
			expect(
				(await storedView(id)).presentation?.viewType ?? 'table',
				'nothing was stored',
			).toBe('table')
		} finally {
			const restored = await api.put(`${API}/schemas/${schemaId}`, {
				data: {
					title: SCHEMA_TITLE,
					properties: PROPERTIES,
					'x-openregister-lifecycle': LIFECYCLE,
				},
			})
			expect(restored.ok(), await restored.text()).toBeTruthy()
		}
	})

	test('a calendar over a date field the schema no longer has is refused and the modal stays open with the message under the date picker', async ({
		page,
	}) => {
		// @e2e saved-search-views::a-refused-field-stays-on-screen
		const name = `Datum ${RUN}`
		const id = await seedView(name, null)
		await openView(page, name)
		await page.getByTestId('view-presentation-switch-open').click()
		const dialog = page.getByRole('dialog', { name: 'Presentation' })
		await dialog.getByText('Calendar', { exact: true }).click()
		await dialog.getByTestId('cn-view-presentation-date').click()
		await page.getByRole('option', { name: 'Due date' }).click()

		// The schema loses `dueDate` after the picker offered it.
		const { dueDate, ...withoutDueDate } = PROPERTIES
		expect(dueDate.format).toBe('date')
		const stripped = await api.put(`${API}/schemas/${schemaId}`, {
			data: {
				title: SCHEMA_TITLE,
				properties: withoutDueDate,
				'x-openregister-lifecycle': LIFECYCLE,
				acknowledgeBreaking: true,
			},
		})
		expect(stripped.ok(), await stripped.text()).toBeTruthy()
		try {
			const refused = page.waitForResponse(
				(res) =>
					res.request().method() === 'PUT'
					&& res.url().includes(`/api/v1/views/${id}`),
			)
			await page.getByTestId('view-presentation-apply').click()
			expect((await refused).status()).toBeGreaterThanOrEqual(400)
			await expect(
				dialog.getByTestId('cn-view-presentation-error-calendar.dateField'),
			).toBeVisible()
			await expect(dialog).toBeVisible()
			expect(
				(await storedView(id)).presentation?.viewType ?? 'table',
				'nothing was stored',
			).toBe('table')
		} finally {
			const restored = await api.put(`${API}/schemas/${schemaId}`, {
				data: {
					title: SCHEMA_TITLE,
					properties: PROPERTIES,
					'x-openregister-lifecycle': LIFECYCLE,
				},
			})
			expect(restored.ok(), await restored.text()).toBeTruthy()
		}
	})

	test('a board grouped by an enum renders one column per value, in enum order, through the shared board', async ({
		page,
	}) => {
		const name = `Bord ${RUN}`
		await seedView(name, {
			viewType: 'kanban',
			kanban: { groupByField: 'status', cardFields: ['title'] },
		})
		await openView(page, name)

		// The shared nextcloud-vue board, not the table and not a local board.
		await expect(page.locator('.cn-object-kanban__board')).toBeVisible()
		await expect(page.locator('table tbody tr')).toHaveCount(0)
		await expect(page.locator('.cn-object-kanban__column-title')).toHaveText([
			'todo',
			'doing',
			'done',
		])
		await expect(page.locator('.cn-object-kanban__column-count')).toHaveText([
			'2',
			'2',
			'1',
		])
		for (const task of TASKS) {
			await expect(
				column(page, task.status)
					.locator('.cn-object-kanban__card')
					.filter({ hasText: task.title }),
			).toHaveCount(1)
		}
	})

	test('dragging a card from todo to doing stores the new status and the card stays', async ({
		page,
	}) => {
		const title = TASKS[0].title
		await openView(page, `Bord ${RUN}`)
		await expect(
			column(page, 'todo')
				.locator('.cn-object-kanban__card')
				.filter({ hasText: title }),
		).toHaveCount(1)

		const write = page.waitForRequest(objectWrite(title))
		await dragCard(page, title, 'doing')
		const req = await write
		expect(req.postDataJSON().status).toBe('doing')
		expect((await req.response())!.ok()).toBeTruthy()

		await expect(
			column(page, 'doing')
				.locator('.cn-object-kanban__card')
				.filter({ hasText: title }),
		).toHaveCount(1)
		await expect(
			column(page, 'todo')
				.locator('.cn-object-kanban__card')
				.filter({ hasText: title }),
		).toHaveCount(0)
		expect((await storedTask(title)).status).toBe('doing')

		// Opened again, the board reads the stored status.
		await openView(page, `Bord ${RUN}`)
		await expect(
			column(page, 'doing')
				.locator('.cn-object-kanban__card')
				.filter({ hasText: title }),
		).toHaveCount(1)
	})

	test('dragging a done card back to todo is refused and the card returns with the reason', async ({
		page,
	}) => {
		const title = TASKS[3].title
		await openView(page, `Bord ${RUN}`)
		await expect(
			column(page, 'done')
				.locator('.cn-object-kanban__card')
				.filter({ hasText: title }),
		).toHaveCount(1)

		const write = page.waitForResponse((res) =>
			objectWrite(title)(res.request()),
		)
		await dragCard(page, title, 'todo')
		const res = await write
		expect(res.status()).toBeGreaterThanOrEqual(400)
		const problem = await res.json().catch(() => ({}))
		const reason = String(
			problem.detail ?? problem.error ?? problem.message ?? '',
		)
		expect(reason, 'the server names why').not.toBe('')

		await expect(
			column(page, 'done')
				.locator('.cn-object-kanban__card')
				.filter({ hasText: title }),
		).toHaveCount(1)
		await expect(
			column(page, 'todo')
				.locator('.cn-object-kanban__card')
				.filter({ hasText: title }),
		).toHaveCount(0)
		await expect(page.getByText(reason, { exact: false }).first()).toBeVisible()
		expect((await storedTask(title)).status).toBe('done')
	})

	test('a calendar over the due date shows each record on its day and only the visible range', async ({
		page,
	}) => {
		const name = `Kalender ${RUN}`
		await seedView(name, {
			viewType: 'calendar',
			calendar: { dateField: 'dueDate' },
		})
		const fetched = page.waitForResponse(
			(res) => res.url().includes('/calendar?') && res.ok(),
		)
		await openView(page, name)
		const range = await (await fetched).json()
		const titles = JSON.stringify(range)

		const calendar = page.locator('.cn-object-calendar')
		await expect(calendar).toBeVisible()
		await expect(page.locator('table tbody tr')).toHaveCount(0)
		for (const task of TASKS.slice(0, 4)) {
			const cell = calendar
				.locator('.cn-object-calendar__month-cell:not(.is-other-month)')
				.nth(Number(task.dueDate.slice(8)) - 1)
			await expect(cell, `${task.title} on ${task.dueDate}`).toContainText(
				task.title,
			)
			expect(titles).toContain(task.title)
		}
		// Two months out is outside the visible range: not fetched, not drawn.
		expect(titles).not.toContain(TASKS[4].title)
		await expect(calendar.getByText(TASKS[4].title)).toHaveCount(0)
	})
})

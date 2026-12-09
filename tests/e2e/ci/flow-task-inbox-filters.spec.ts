import type { APIRequestContext, Browser, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * THE TASK INBOX PAGE NARROWS, FILTERS AND SORTS IN THE DATASTORE.
 *
 * 1. Typing a word in the inbox's search box lists only the task whose title
 *    holds it, and the inbox request carries the term as `_search`, so the
 *    narrowing happened on the server and the total counts that one task.
 * 2. Opening the inbox with `?kind=reminder` lists the reminder and not the
 *    ordinary task next to it.
 * 3. Sorting the Due column puts an open task due 7 October before a
 *    finished task due 6 October (`openFirst`).
 * 4. A task with a kind is picked up and finished from its page exactly as
 *    the same task without one, reaches the same state with the same audit
 *    entries, and a stranger is refused both the same way.
 *
 * HERMETIC. It creates its own record, tasks and user; tasks are cancelled
 * (there is no task delete route) and the rest removed.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import * as fs from 'fs'
import * as path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const STORAGE_STATE = path.resolve(__dirname, '../.auth/admin.json')

test.use({ ...(fs.existsSync(STORAGE_STATE) ? { storageState: STORAGE_STATE } : {}), viewport: { width: 1600, height: 1000 } })
test.describe.configure({ mode: 'serial', timeout: 120_000 })

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const RUN = Math.random().toString(36).slice(2, 10)
const API = '/index.php/apps/openregister/api'
const APP = '/index.php/apps/openregister'
const STRANGER = `e2e-vreemde-${RUN}`
const PASS = `Wachtwoord-${RUN}-x9!`

let admin: APIRequestContext
let registerId = ''
let schemaId = ''
let caseUuid = ''
const tasks: string[] = []

/**
 * Create a task on the spec's record.
 *
 * @param data The task's fields.
 * @return The task uuid.
 */
async function task(data: Record<string, unknown>): Promise<string> {
	const made = await admin.post(`${API}/flow-tasks`, { data: { objectUuid: caseUuid, ...data } })
	expect(made.status(), await made.text()).toBe(201)
	const uuid = String((await made.json()).uuid)
	tasks.push(uuid)
	return uuid
}

/**
 * Open the inbox page, optionally with address query keys, on the Everything tab.
 *
 * @param page The page.
 * @param query The query string, without `?`.
 */
async function openInbox(page: Page, query = ''): Promise<void> {
	await page.goto(`${APP}/flow-tasks${query ? `?${query}` : ''}`, { waitUntil: 'domcontentloaded' })
	await expect(page.getByRole('heading', { name: 'Tasks' }).first()).toBeVisible({ timeout: 60_000 })
}

/**
 * The inbox rows whose task title holds this run's tag.
 *
 * @param page The page.
 */
function runRows(page: Page) {
	return page.locator('tbody tr').filter({ hasText: RUN })
}

/**
 * Type a term in the inbox's search box and wait for the inbox read that carries it.
 *
 * @param page The page.
 * @param term The search term.
 * @return The URL the inbox was read with.
 */
async function search(page: Page, term: string): Promise<URL> {
	const read = page.waitForResponse((response) => {
		const url = new URL(response.url())
		return url.pathname.endsWith('/api/flow-tasks') && url.searchParams.get('_search') === term && url.searchParams.get('limit') !== null
	})
	// The search box sits in the index sidebar, which opens on demand.
	const box = page.locator('.cn-index-sidebar').getByRole('textbox').first()
	if (!(await box.isVisible())) {
		const toggle = page.getByTestId('cn-actions-bar-filter-button').or(page.getByRole('button', { name: 'Search and columns' })).first()
		await toggle.click()
	}
	await expect(box).toBeVisible()
	await box.fill(term)
	const response = await read
	expect(response.status()).toBe(200)
	return new URL(response.url())
}

test.beforeAll(async () => {
	admin = await pwRequest.newContext({
		baseURL: BASE,
		storageState: { cookies: [], origins: [] },
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
			'OCS-APIRequest': 'true',
			Accept: 'application/json',
		},
	})

	const schema = await admin.post(`${API}/schemas`, {
		data: { title: `Inbox filters ${RUN}`, slug: `inboxfilters${RUN}`, properties: { title: { type: 'string' } } },
	})
	expect(schema.ok(), await schema.text()).toBe(true)
	schemaId = String((await schema.json()).id)

	const register = await admin.post(`${API}/registers`, {
		data: { title: `Inbox filters ${RUN}`, slug: `inboxfiltersregister${RUN}`, schemas: [Number(schemaId)] },
	})
	expect(register.ok(), await register.text()).toBe(true)
	registerId = String((await register.json()).id)

	const record = await admin.post(`${API}/objects/${registerId}/${schemaId}`, { data: { title: `Omgevingsvergunning ${RUN}` } })
	expect(record.status(), await record.text()).toBe(201)
	caseUuid = (await record.json())['@self'].id

	const made = await admin.post('/ocs/v2.php/cloud/users?format=json', { data: { userid: STRANGER, password: PASS } })
	expect(made.ok(), await made.text()).toBeTruthy()
})

test.afterAll(async () => {
	for (const uuid of tasks) {
		await admin.post(`${API}/flow-tasks/${uuid}/cancel`, { data: { reason: 'e2e teardown' } }).catch(() => undefined)
	}
	if (caseUuid !== '') {
		await admin.delete(`${API}/objects/${registerId}/${schemaId}/${caseUuid}`).catch(() => undefined)
		await admin.delete(`${API}/deleted/${caseUuid}?force=true`).catch(() => undefined)
	}
	if (registerId !== '') {
		await admin.delete(`${API}/registers/${registerId}`).catch(() => undefined)
	}
	if (schemaId !== '') {
		await admin.delete(`${API}/schemas/${schemaId}`).catch(() => undefined)
	}
	await admin.delete(`/ocs/v2.php/cloud/users/${STRANGER}?format=json`).catch(() => undefined)
	await admin.dispose()
})

// @e2e flow-tasks::the-inbox-narrows-to-a-search-term
test('a word typed in the inbox search lists only the task that holds it', async ({ page }) => {
	await task({ title: `Check bouwtekeningen ${RUN}`, assignee: ADMIN })
	await task({ title: `Check constructie ${RUN}`, assignee: ADMIN })
	await task({ title: `Check situatie ${RUN}`, assignee: ADMIN })

	await openInbox(page)
	await search(page, RUN)
	await expect(runRows(page)).toHaveCount(3)

	const term = `bouwtekeningen ${RUN}`
	const url = await search(page, term)
	// Narrowed by the server: the term went out as `_search`, and the same
	// read answers a total of one.
	const direct = await (await admin.get(`${API}/flow-tasks?${url.searchParams.toString()}`)).json()
	expect(direct.total).toBe(1)

	await expect(runRows(page)).toHaveCount(1)
	await expect(runRows(page).first()).toContainText(`Check bouwtekeningen ${RUN}`)
	await expect(page.locator('tbody tr', { hasText: `Check constructie ${RUN}` })).toHaveCount(0)
	await expect(page.locator('tbody tr', { hasText: `Check situatie ${RUN}` })).toHaveCount(0)
})

// @e2e flow-tasks::the-inbox-answers-one-kind
test('the inbox opened for reminders lists the reminder and not the plain task', async ({ page }) => {
	await task({ title: `Herinnering verlenging ${RUN}`, assignee: ADMIN, kind: 'reminder' })
	await task({ title: `Beoordeel verlenging ${RUN}`, assignee: ADMIN })

	await openInbox(page, 'kind=reminder')
	await search(page, `verlenging ${RUN}`)

	await expect(runRows(page)).toHaveCount(1)
	await expect(runRows(page).first()).toContainText(`Herinnering verlenging ${RUN}`)
	await expect(page.locator('tbody tr', { hasText: `Beoordeel verlenging ${RUN}` })).toHaveCount(0)

	// Without the kind both are listed, so the narrowing is the kind's.
	await openInbox(page)
	await search(page, `verlenging ${RUN}`)
	await expect(runRows(page)).toHaveCount(2)
})

// @e2e flow-tasks::a-months-tasks-by-deadline
test('sorting the inbox by deadline lists an open task before a finished one due earlier', async ({ page }) => {
	const year = new Date().getUTCFullYear() + 1
	const finished = await task({ title: `Termijn afgerond ${RUN}`, assignee: ADMIN, dueAt: `${year}-10-06T09:00:00Z` })
	await task({ title: `Termijn open ${RUN}`, assignee: ADMIN, dueAt: `${year}-10-07T09:00:00Z` })
	const done = await admin.post(`${API}/flow-tasks/${finished}/complete`, { data: {} })
	expect(done.status(), await done.text()).toBeLessThan(300)

	await openInbox(page, 'scope=all')
	await search(page, `Termijn ${RUN}`)
	await expect(runRows(page)).toHaveCount(2)

	const sorted = page.waitForResponse((response) => {
		const url = new URL(response.url())
		return url.pathname.endsWith('/api/flow-tasks') && url.searchParams.get('sort') === 'dueAt' && url.searchParams.get('openFirst') === 'true'
	})
	await page.locator('thead th', { hasText: 'Due' }).first().click()
	await sorted

	await expect(runRows(page).nth(0)).toContainText(`Termijn open ${RUN}`)
	await expect(runRows(page).nth(1)).toContainText(`Termijn afgerond ${RUN}`)
})

/**
 * A browser page signed in as another user.
 *
 * @param browser The browser.
 * @param user The uid.
 * @return The page.
 */
async function signedIn(browser: Browser, user: string): Promise<Page> {
	// Its own credentials, stated outright: the suite's config sends the
	// admin's Authorization header from every context unless replaced here.
	const context = await browser.newContext({
		baseURL: BASE,
		storageState: { cookies: [], origins: [] },
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${user}:${PASS}`).toString('base64')}`,
			'OCS-APIRequest': 'true',
		},
	})
	const page = await context.newPage()
	await page.goto('/index.php/apps/dashboard/', { waitUntil: 'domcontentloaded' })
	await expect(page.locator('#user-menu, header [aria-label="Settings menu"]').first()).toBeVisible({ timeout: 60_000 })
	return page
}

/**
 * Pick a pooled task up and finish it from its own page.
 *
 * @param page The page.
 * @param uuid The task uuid.
 * @param title The task's title.
 */
async function pickUpAndFinish(page: Page, uuid: string, title: string): Promise<void> {
	await page.goto(`${APP}/flow-tasks/${uuid}`, { waitUntil: 'domcontentloaded' })
	await expect(page.getByRole('heading', { name: title })).toBeVisible({ timeout: 30_000 })
	await page.getByRole('button', { name: 'Pick up' }).click()
	await expect(page.getByRole('button', { name: 'Hand back' })).toBeVisible()
	await page.getByRole('button', { name: 'Finish' }).click()
	await expect(page.getByRole('button', { name: 'Hand back' })).toHaveCount(0)
	await expect(page.getByRole('button', { name: 'Pick up' })).toHaveCount(0)
}

/**
 * The task's state and the actions of its audit trail.
 *
 * @param uuid The task uuid.
 */
async function lifecycleOf(uuid: string): Promise<{ state: string, assignee: string, audit: string[] }> {
	const row = await (await admin.get(`${API}/flow-tasks/${uuid}`)).json()
	const trail = await admin.get(`${API}/flow-tasks/${uuid}/audit`)
	let audit: string[] = []
	if (trail.ok()) {
		const body = await trail.json()
		const entries = Array.isArray(body) ? body : (body.results ?? [])
		audit = entries.map((entry: { action?: string, event?: string }) => String(entry.action ?? entry.event ?? '')).sort()
	}
	return { state: String(row.state), assignee: String(row.assignee ?? ''), audit }
}

// @e2e flow-tasks::a-kind-changes-nothing-about-the-lifecycle
test('a reminder is picked up and finished from its page exactly as a plain task, and refused to a stranger the same way', async ({ page, browser }) => {
	const plainTitle = `Controleer aanvraag ${RUN}`
	const kindTitle = `Herinner aanvrager ${RUN}`
	const plain = await task({ title: plainTitle, candidateUsers: [ADMIN] })
	const kinded = await task({ title: kindTitle, candidateUsers: [ADMIN], kind: 'reminder' })

	// The stranger is refused both, the same way.
	const stranger = await signedIn(browser, STRANGER)
	for (const uuid of [plain, kinded]) {
		await stranger.goto(`${APP}/flow-tasks/${uuid}`, { waitUntil: 'domcontentloaded' })
		await expect(stranger.getByText('No such task').first()).toBeVisible({ timeout: 30_000 })
		await expect(stranger.getByRole('button', { name: 'Pick up' })).toHaveCount(0)
	}
	await stranger.context().close()

	await pickUpAndFinish(page, plain, plainTitle)
	await pickUpAndFinish(page, kinded, kindTitle)

	const a = await lifecycleOf(plain)
	const b = await lifecycleOf(kinded)
	expect(a.state).toBe('completed')
	expect(b).toEqual(a)
})

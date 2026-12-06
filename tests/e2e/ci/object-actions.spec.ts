/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * OBJECT ACTIONS ON A HOST PAGE — end to end.
 *
 * openspec/changes/object-actions-declared-and-run task 6.1. OpenRegister
 * renders no page of its own that offers declared actions; the host is a
 * consuming app's detail page with `actionsFrom: "openregister"`. The first
 * host that ships one is pipelinq: its ticket schema declares `assign-to-me`
 * (selfAssign of `assignee`, granted to `sales`) and `convert-to-case`
 * (inputs, a `when` with its reason), and TicketDetail offers
 * `assign-to-me` in its header menu.
 *
 * What runs here:
 *   - the list: OpenRegister lists the actions a person may run, an
 *     unavailable one with its reason;
 *   - the run: a colleague takes the ticket on from the page's menu, and
 *     the record carries her as assignee;
 *   - the precondition: for a second colleague OpenRegister lists the action
 *     unavailable with its reason, the page item is disabled, and a direct
 *     run answers 409, and the disabled item shows the reason;
 *   - the history line: the run is one `action.run` entry by the colleague.
 *
 * Not here: a run with inputs through a dialog. The pipelinq ticket page
 * offers only `assign-to-me` (`actionsInclude`), which has no inputs.
 *
 * Skips when pipelinq is not installed (no `pipelinq` register or no
 * `sales` group). Makes its own users and ticket and removes them.
 *
 * @spec openspec/changes/object-actions-declared-and-run/specs/object-actions/spec.md
 */
import type { APIRequestContext, Browser, Page } from '@playwright/test'

import { seedFirstVisitOverlaysSeen } from '@conduction/nextcloud-vue/testing/playwright'
import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const RUN = Math.random().toString(36).slice(2, 8)
const PASS = `Fictief-${RUN}-2026!`
const TAKER = `oa-hanna-${RUN}`
const SECOND = `oa-piet-${RUN}`
// The listed entry (`or-action-assign-to-me`), or a page's own declared object-action for the same
// key (pipelinq's simple layout: `assign-to-me` in its Status group), which takes the listed state.
const ACTION_ITEM = '[data-testid="cn-action-or-action-assign-to-me"], [data-testid="cn-action-assign-to-me"]'

/** An API context signed in as one user, without a session cookie that would override it. */
async function contextFor(user: string, password: string): Promise<APIRequestContext> {
	return pwRequest.newContext({
		baseURL: BASE,
		storageState: { cookies: [], origins: [] },
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${user}:${password}`).toString('base64')}`,
			'OCS-APIRequest': 'true',
			Accept: 'application/json',
		},
	})
}

/** A browser page signed in as one user, with the first-visit overlays stood down. */
async function pageFor(browser: Browser, user: string): Promise<Page> {
	const context = await browser.newContext({
		baseURL: BASE,
		// Neither the suite's admin session nor its admin Basic header: this page is the colleague's.
		storageState: { cookies: [], origins: [] },
		extraHTTPHeaders: {},
		httpCredentials: undefined,
		viewport: { width: 1440, height: 900 },
	})
	await seedFirstVisitOverlaysSeen(context, ['pipelinq', 'openregister'])
	const page = await context.newPage()
	await page.goto('/index.php/login')
	await page.fill('#user', user)
	await page.fill('#password', PASS)
	await page.click('button[type=submit]')
	await page.waitForURL((url) => !url.pathname.includes('/login'))
	return page
}

/** Open the ticket's header menu on its detail page. */
async function openTicketMenu(page: Page, ticketId: string): Promise<void> {
	await page.goto(`/index.php/apps/pipelinq/tickets/${ticketId}`)
	await expect(page.getByRole('heading', { name: `Vraag over afval ${RUN}` })).toBeVisible({ timeout: 30_000 })
	await page.getByRole('button', { name: 'More' }).click()
	await expect(page.locator(ACTION_ITEM)).toBeVisible()
	// Offered once: a declared entry and the listing for the same key are one item.
	await expect(page.locator(ACTION_ITEM)).toHaveCount(1)
}

test.describe('object actions on a host page', () => {
	test.describe.configure({ mode: 'serial' })
	test.setTimeout(120_000)

	let admin: APIRequestContext
	let taker: APIRequestContext
	let second: APIRequestContext
	let ticketId = ''
	let skipReason = ''

	test.beforeAll(async () => {
		admin = await contextFor(ADMIN, ADMIN_PASS)
		const registers = await admin.get(`${API}/registers`, { params: { _limit: 200 } })
		const listed = registers.ok() ? ((await registers.json()).results ?? []) : []
		const group = await admin.get('/ocs/v2.php/cloud/groups/sales?format=json')
		if (!listed.some((r: { slug?: string }) => r.slug === 'pipelinq') || !group.ok()) {
			skipReason = 'pipelinq is not installed: no host page offers object actions'
			return
		}
		// The ticket page sits behind pipelinq's required setup step.
		await admin.post('/index.php/apps/pipelinq/api/setup/config', { data: { currency: 'EUR' } })
		for (const user of [TAKER, SECOND]) {
			const res = await admin.post('/ocs/v2.php/cloud/users?format=json', {
				form: { userid: user, password: PASS, displayName: user, 'groups[]': 'sales' },
			})
			expect(res.ok(), await res.text()).toBe(true)
		}
		taker = await contextFor(TAKER, PASS)
		second = await contextFor(SECOND, PASS)
		const created = await admin.post(`${API}/objects/pipelinq/ticket`, {
			data: { title: `Vraag over afval ${RUN}`, ticketType: 'request', channel: 'phone' },
		})
		expect(created.status(), await created.text()).toBe(201)
		ticketId = (await created.json()).id
	})

	test.afterAll(async () => {
		if (ticketId !== '') {
			await admin.delete(`${API}/objects/pipelinq/ticket/${ticketId}`)
		}
		if (skipReason === '') {
			for (const user of [TAKER, SECOND]) {
				await admin.delete(`/ocs/v2.php/cloud/users/${user}?format=json`)
			}
		}
	})

	test('lists the actions a person may run, an unavailable one with its reason', async () => {
		test.skip(skipReason !== '', skipReason)
		const res = await taker.get(`${API}/objects/pipelinq/ticket/${ticketId}/actions`)
		expect(res.status(), await res.text()).toBe(200)
		const actions = (await res.json()).actions as Array<Record<string, unknown>>
		const assign = actions.find((a) => a.key === 'assign-to-me')
		expect(assign?.available).toBe(true)
		const convert = actions.find((a) => a.key === 'convert-to-case')
		expect(convert?.available).toBe(false)
		expect(convert?.reason).toBe('Only a request in progress can become a case.')
		expect((convert?.inputs as { properties?: object })?.properties).toHaveProperty('caseType')
	})

	test('a colleague takes the ticket on from the page menu', async ({ browser }) => {
		test.skip(skipReason !== '', skipReason)
		const page = await pageFor(browser, TAKER)
		await openTicketMenu(page, ticketId)
		const run = page.waitForResponse((r) => r.request().method() === 'POST'
			&& r.url().includes(`/objects/pipelinq/ticket/${ticketId}/actions/assign-to-me`))
		await page.locator(ACTION_ITEM).getByRole('menuitem').click()
		expect((await run).status()).toBe(200)
		await page.context().close()

		const ticket = await admin.get(`${API}/objects/pipelinq/ticket/${ticketId}`)
		expect((await ticket.json()).assignee).toBe(TAKER)
	})

	test('a second colleague finds the action unavailable, the item disabled', async ({ browser }) => {
		test.skip(skipReason !== '', skipReason)
		const listed = await second.get(`${API}/objects/pipelinq/ticket/${ticketId}/actions`)
		const assign = ((await listed.json()).actions as Array<Record<string, unknown>>).find((a) => a.key === 'assign-to-me')
		expect(assign?.available).toBe(false)
		const reason = String(assign?.reason ?? '')
		expect(reason).not.toBe('')

		const direct = await second.post(`${API}/objects/pipelinq/ticket/${ticketId}/actions/assign-to-me`, { data: {} })
		expect(direct.status()).toBe(409)

		const page = await pageFor(browser, SECOND)
		await openTicketMenu(page, ticketId)
		const item = page.locator(ACTION_ITEM).getByRole('menuitem')
		await expect(item).toBeDisabled()
		await page.context().close()
	})

	// The reason is the item's visible description (nextcloud-vue#3049): a disabled item gets no
	// hover, so a title attribute alone was never seen.
	test('a second colleague reads the reason on the disabled item', async ({ browser }) => {
		test.skip(skipReason !== '', skipReason)
		const listed = await second.get(`${API}/objects/pipelinq/ticket/${ticketId}/actions`)
		const assign = ((await listed.json()).actions as Array<Record<string, unknown>>).find((a) => a.key === 'assign-to-me')
		const page = await pageFor(browser, SECOND)
		await openTicketMenu(page, ticketId)
		await expect(page.locator(ACTION_ITEM)).toContainText(String(assign?.reason ?? ''))
		await page.context().close()
	})

	test('the run is one history line by the colleague', async () => {
		test.skip(skipReason !== '', skipReason)
		const res = await admin.get(`${API}/objects/pipelinq/ticket/${ticketId}/actions/history`)
		expect(res.status()).toBe(200)
		const lines = (await res.json()).results as Array<Record<string, unknown>>
		expect(lines).toHaveLength(1)
		expect(lines[0]).toMatchObject({ action: 'assign-to-me', auditAction: 'action.run', outcome: 'completed', user: TAKER })
	})
})

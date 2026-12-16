import type { APIRequestContext, Browser, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * WHO MAY RUN A FLOW: its owner, and whoever the owner invites to use it.
 *
 * @e2e flow-engine::the-owner-may-run-their-own-flow
 * @e2e flow-engine::a-colleague-cannot-run-a-flow-that-is-not-theirs
 * @e2e flow-engine::an-invited-colleague-runs-a-private-flow
 * @e2e flow-engine::a-withdrawn-invitation-refuses-again
 * @e2e flow-engine::an-invitation-to-a-group-admits-its-members
 * @e2e flow-engine::only-the-owner-or-an-administrator-invites
 * @e2e flow-engine::a-run-records-both-values
 * @e2e flow-engine::a-manual-run-acts-as-the-caller-not-the-flows-author
 *
 * Two ordinary users, an owner and a colleague, each in their own browser. The
 * owner's published manual flow runs from its own page. The colleague, not
 * invited, cannot open it and no run is stored for them. The owner invites the
 * colleague in the Sharing tab with "Use"; the colleague then runs it from the
 * flow page. The owner removes the invitation; the colleague is refused again
 * and no new run is stored. Invited through a group, the colleague runs it
 * again. Finally the colleague, who may now use the flow but does not own it,
 * gets no way to invite anyone in the Sharing tab, and the share list the owner
 * sees is unchanged.
 *
 * WHAT THIS PROVES THAT THE UNIT SUITES CANNOT. FlowRunAuthorizationTest decides
 * each case; whether the Sharing tab writes the `run` entry the resolver reads,
 * and whether the colleague's page then offers and starts the run, is only
 * visible here.
 *
 * HERMETIC. It creates its own users, group and flow and removes them.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const OCS = '/ocs/v1.php/cloud'
const RUN = `${Date.now().toString(36)}${process.pid.toString(36)}`
const OWNER = `eigenaar${RUN}`
const COLLEAGUE = `collega${RUN}`
const GROUP = `uitvoerders${RUN}`
const PASS = `Uitnodiging-${RUN}-e2e!`

test.describe.configure({ mode: 'serial', timeout: 120_000 })

let admin: APIRequestContext
let owner: APIRequestContext
let flowUuid = ''
let ownerPage: Page
let colleaguePage: Page

/**
 * An API context for one user.
 *
 * @param uid The user.
 * @param pass Their password.
 */
async function apiAs(uid: string, pass: string): Promise<APIRequestContext> {
	return pwRequest.newContext({
		baseURL: BASE,
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${uid}:${pass}`).toString('base64')}`,
			'OCS-APIRequest': 'true',
			Accept: 'application/json',
		},
	})
}

/**
 * A browser page signed in as one user.
 *
 * @param browser The browser.
 * @param uid The user.
 */
async function signedInAs(browser: Browser, uid: string): Promise<Page> {
	const context = await browser.newContext({
		baseURL: BASE,
		viewport: { width: 1600, height: 1000 },
		storageState: { cookies: [], origins: [] },
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${uid}:${PASS}`).toString('base64')}`,
			'OCS-APIRequest': 'true',
		},
	})
	await context.addInitScript(() => {
		const read = Storage.prototype.getItem
		Storage.prototype.getItem = function (key: string) {
			if (
				typeof key === 'string'
				&& key.startsWith('cn-support-dialog-shown:')
			) {
				return '1'
			}
			return read.call(this, key)
		}
	})
	const page = await context.newPage()
	await page.goto('/index.php/apps/dashboard/', { waitUntil: 'domcontentloaded' })
	await expect(
		page.locator('#user-menu, header [aria-label="Settings menu"]').first(),
	).toBeVisible({ timeout: 60_000 })
	const me = await page.evaluate(
		() =>
			(
				window as unknown as {
					OC?: { getCurrentUser?: () => { uid: string } }
				}
			).OC?.getCurrentUser?.().uid,
	)
	expect(me).toBe(uid)

	return page
}

/**
 * The runs stored for the flow, read by the administrator.
 */
async function runCount(): Promise<number> {
	const runs = await (
		await admin.get(`${API}/flow-runs?flowId=${flowUuid}&limit=100`)
	).json()

	return (runs.results ?? []).length
}

/**
 * Open the run the given user started on its run page and expect the "About
 * this run" card to name who started it and whose identity it ran as.
 *
 * @param page A page allowed to read the flow's runs (the owner's).
 * @param startedBy The user who pressed Run.
 * @param ranAs The identity the run must have acted as.
 */
async function expectRunAttribution(
	page: Page,
	startedBy: string,
	ranAs: string,
): Promise<void> {
	const runs =
		(
			await (
				await admin.get(`${API}/flow-runs?flowId=${flowUuid}&limit=100`)
			).json()
		).results ?? []
	const mine = runs.find(
		(run: Record<string, unknown>) => run.triggeredBy === startedBy,
	)
	expect(mine, `no run started by ${startedBy}`).toBeTruthy()
	await page.goto(
		`/index.php/apps/openregister/flow-runs/${mine.uuid ?? mine.id}`,
		{ waitUntil: 'domcontentloaded' },
	)
	const fact = (label: string) =>
		page
			.locator('dl > div', {
				has: page.locator('dt', {
					hasText: new RegExp(`^\\s*${label}\\s*$`),
				}),
			})
			.locator('dd')
	await expect(fact('Started by')).toHaveText(startedBy, { timeout: 30_000 })
	await expect(fact('Ran as')).toHaveText(ranAs)
}

/**
 * Open the flow's page.
 *
 * @param page The page.
 */
async function openFlow(page: Page): Promise<void> {
	await page.goto(`/index.php/apps/openregister/flows/${flowUuid}`, {
		waitUntil: 'domcontentloaded',
	})
}

/**
 * Press Run on the flow page and return the server's answer to it.
 *
 * @param page The page.
 */
async function pressRun(page: Page): Promise<number> {
	const run = page
		.getByRole('toolbar', { name: 'Flow editor' })
		.getByRole('button', { name: 'Run', exact: true })
	await expect(run).toBeEnabled({ timeout: 30_000 })
	const answered = page.waitForResponse(
		(response) =>
			response.request().method() === 'POST'
			&& new URL(response.url()).pathname.endsWith(`/flows/${flowUuid}/run`),
		{ timeout: 20_000 },
	)
	await run.dispatchEvent('click')

	return (await answered).status()
}

/**
 * Expect the page to say the flow is not there for this user, with Run unusable.
 *
 * A caller who may not see the flow gets the same answer as for a flow that
 * does not exist.
 *
 * @param page The page.
 */
async function expectNotThere(page: Page): Promise<void> {
	await expect(
		page.locator('.cn-flow-canvas-messages__text', {
			hasText: 'This flow could not be found.',
		}),
		'the colleague is not told the flow is not there',
	).toBeVisible({ timeout: 30_000 })
	await expect(
		page
			.getByRole('toolbar', { name: 'Flow editor' })
			.getByRole('button', { name: 'Run', exact: true }),
	).toBeDisabled()
}

/**
 * Expect the colleague's page to show that it ran: a run in the Runs tab.
 *
 * @param page The colleague's page.
 */
async function expectRunListed(page: Page): Promise<void> {
	await page.reload({ waitUntil: 'domcontentloaded' })
	await expect(
		page.locator('[data-testid="flow-run-link"]').first(),
		'the flow page lists no run',
	).toBeVisible({ timeout: 30_000 })
}

/**
 * Add one entry with "Use" in the owner's Sharing tab.
 *
 * @param page The owner's page.
 * @param who What to search for.
 * @param label The option text to pick.
 */
async function invite(page: Page, who: string, label: RegExp): Promise<void> {
	await openFlow(page)
	await page.getByRole('tab', { name: 'Sharing' }).click()
	const panel = page.getByTestId('flow-share-panel')
	await expect(panel).toBeVisible({ timeout: 30_000 })
	const select = panel.getByTestId('flow-share-who').locator('input')
	await select.click()
	await select.fill(who)
	const option = page.locator('.vs__dropdown-option', { hasText: label }).first()
	await expect(option, `the share search does not offer ${who}`).toBeVisible({
		timeout: 20_000,
	})
	await option.click()
	await panel.getByTestId('flow-share-add-permission').selectOption('run')
	const saved = page.waitForResponse(
		(response) =>
			response.request().method() === 'PUT'
			&& new URL(response.url()).pathname.endsWith(
				`/flows/${flowUuid}/shares`,
			),
	)
	await panel.getByTestId('flow-share-add').click()
	expect((await saved).status(), 'the invitation was not stored').toBeLessThan(300)
	await expect(
		panel.getByTestId('flow-share-row').filter({ hasText: who }),
	).toHaveCount(1)
}

/**
 * The share list as the owner reads it.
 */
async function sharesSeenByOwner(): Promise<Array<Record<string, unknown>>> {
	const body = await (await owner.get(`${API}/flows/${flowUuid}/shares`)).json()

	return body.sharedWith ?? []
}

test.beforeAll(async ({ browser }) => {
	admin = await apiAs(ADMIN, ADMIN_PASS)
	for (const uid of [OWNER, COLLEAGUE]) {
		const made = await admin.post(`${OCS}/users`, {
			form: { userid: uid, password: PASS },
		})
		expect((await made.json())?.ocs?.meta?.statuscode, `creating ${uid}`).toBe(
			100,
		)
	}
	const group = await admin.post(`${OCS}/groups`, { form: { groupid: GROUP } })
	expect((await group.json())?.ocs?.meta?.statuscode).toBe(100)

	owner = await apiAs(OWNER, PASS)
	const created = await owner.post(`${API}/flows`, {
		data: {
			name: `e2e uitnodiging ${RUN}`,
			enabled: true,
			executionMode: 'sync',
			nodes: [
				{ id: 'start', type: 'openregister.trigger-manual', config: {} },
				{ id: 'end', type: 'openregister.end', config: {} },
			],
			edges: [{ id: 'a', from: 'start', to: 'end' }],
		},
	})
	expect(created.status(), await created.text()).toBe(201)
	flowUuid = String((await created.json()).id)
	const published = await owner.post(`${API}/flows/${flowUuid}/publish`, {
		data: {},
	})
	expect(published.status(), await published.text()).toBe(200)

	ownerPage = await signedInAs(browser, OWNER)
	colleaguePage = await signedInAs(browser, COLLEAGUE)
})

test.afterAll(async () => {
	await ownerPage?.context().close()
	await colleaguePage?.context().close()
	if (flowUuid !== '') {
		await admin.delete(`${API}/flows/${flowUuid}`)
	}
	await owner?.dispose()
	for (const uid of [OWNER, COLLEAGUE]) {
		await admin.delete(`${OCS}/users/${uid}`)
	}
	await admin.delete(`${OCS}/groups/${GROUP}`)
	await admin.dispose()
})

test('the owner runs their own flow from its page', async () => {
	await openFlow(ownerPage)
	expect(await pressRun(ownerPage), 'the owner was refused').toBeLessThan(300)
	await expect.poll(runCount).toBe(1)
	await expectRunListed(ownerPage)
	// The run records both who started it and whose identity it acted as.
	await expectRunAttribution(ownerPage, OWNER, OWNER)
})

test('a colleague who is not invited cannot open or run it, and no run is stored', async () => {
	await openFlow(colleaguePage)
	await expectNotThere(colleaguePage)
	const colleague = await apiAs(COLLEAGUE, PASS)
	expect(
		(
			await colleague.post(`${API}/flows/${flowUuid}/run`, { data: {} })
		).status(),
	).toBe(404)
	await colleague.dispose()
	expect(await runCount()).toBe(1)
})

test('invited with "Use" in the Sharing tab, the colleague runs it', async () => {
	await invite(ownerPage, COLLEAGUE, new RegExp(COLLEAGUE))
	expect(await sharesSeenByOwner()).toEqual([
		expect.objectContaining({ type: 'user', id: COLLEAGUE, permission: 'run' }),
	])

	await openFlow(colleaguePage)
	expect(
		await pressRun(colleaguePage),
		'the invited colleague was refused',
	).toBeLessThan(300)
	await expect.poll(runCount).toBe(2)
	await expectRunListed(colleaguePage)
	// A manual run acts as the caller, never as the flow's author.
	await expectRunAttribution(ownerPage, COLLEAGUE, COLLEAGUE)
})

test('the colleague cannot invite anyone: the Sharing tab offers no way to, and the list is unchanged', async () => {
	await openFlow(colleaguePage)
	await colleaguePage.getByRole('tab', { name: 'Sharing' }).click()
	const panel = colleaguePage.getByTestId('flow-share-panel')
	await expect(panel).toBeVisible({ timeout: 30_000 })
	await expect(panel.getByTestId('flow-share-add')).toHaveCount(0)
	await expect(panel.getByTestId('flow-share-remove')).toHaveCount(0)

	const colleague = await apiAs(COLLEAGUE, PASS)
	const tried = await colleague.put(`${API}/flows/${flowUuid}/shares`, {
		data: {
			sharedWith: [
				{ type: 'user', id: COLLEAGUE, permission: 'run' },
				{ type: 'user', id: ADMIN, permission: 'run' },
			],
		},
	})
	expect(
		tried.status(),
		'a colleague was allowed to change the invitations',
	).toBeGreaterThanOrEqual(400)
	await colleague.dispose()
	expect(await sharesSeenByOwner()).toEqual([
		expect.objectContaining({ type: 'user', id: COLLEAGUE, permission: 'run' }),
	])
})

test('with the invitation removed, the colleague is refused again and no run is stored', async () => {
	await openFlow(ownerPage)
	await ownerPage.getByRole('tab', { name: 'Sharing' }).click()
	const panel = ownerPage.getByTestId('flow-share-panel')
	const row = panel.getByTestId('flow-share-row').filter({ hasText: COLLEAGUE })
	await expect(row).toHaveCount(1, { timeout: 30_000 })
	const saved = ownerPage.waitForResponse(
		(response) =>
			response.request().method() === 'PUT'
			&& new URL(response.url()).pathname.endsWith(
				`/flows/${flowUuid}/shares`,
			),
	)
	await row.getByTestId('flow-share-remove').click()
	expect((await saved).status()).toBeLessThan(300)
	await expect(row).toHaveCount(0)
	expect(await sharesSeenByOwner()).toEqual([])

	await openFlow(colleaguePage)
	await expectNotThere(colleaguePage)
	const colleague = await apiAs(COLLEAGUE, PASS)
	expect(
		(
			await colleague.post(`${API}/flows/${flowUuid}/run`, { data: {} })
		).status(),
	).toBe(404)
	await colleague.dispose()
	expect(await runCount()).toBe(2)
})

test('invited through a group, its member runs it', async () => {
	const added = await admin.post(`${OCS}/users/${COLLEAGUE}/groups`, {
		form: { groupid: GROUP },
	})
	expect((await added.json())?.ocs?.meta?.statuscode).toBe(100)
	await invite(ownerPage, GROUP, new RegExp(GROUP))
	expect(await sharesSeenByOwner()).toEqual([
		expect.objectContaining({ type: 'group', id: GROUP, permission: 'run' }),
	])

	await openFlow(colleaguePage)
	expect(
		await pressRun(colleaguePage),
		'the group member was refused',
	).toBeLessThan(300)
	await expect.poll(runCount).toBe(3)
	await expectRunListed(colleaguePage)
})

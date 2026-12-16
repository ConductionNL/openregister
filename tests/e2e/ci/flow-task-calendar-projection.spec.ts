import type { APIRequestContext, Browser, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * AN ASSIGNED TASK LANDS IN THE ASSIGNEE'S CALENDAR WITH A WORKING LINK
 * (flow-task-projections, "An assigned task appears in the assignee's own
 * calendar").
 *
 * Daan signs in (which gives him his personal calendar), then a task due
 * tomorrow with high priority is assigned to him. In the Calendar app's week
 * view the task is there under its own title. The projected VTODO, read from
 * his calendar over CalDAV, carries the title, the due date, the priority and
 * a URL; opening that URL in his browser lands on the task's own page with
 * the task's title, not on the API or the dashboard.
 *
 * @e2e flow-task-projections::a-task-lands-in-the-assignees-calendar-with-a-working-link
 *
 * Needs the Calendar app (tests/e2e/ci/seed.sh installs it).
 *
 * HERMETIC BY CONSTRUCTION. It creates its own user and task over the OCS and
 * OpenRegister APIs, cancels the task and removes the user.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const RUN = `${Date.now().toString(36)}${process.pid.toString(36)}`
const API = '/index.php/apps/openregister/api'
const PASS = `Agenda-${RUN}-e2e!`

const DAAN = `daan${RUN}`
const TITLE = `Bezwaar afhandelen ${RUN}`

let admin: APIRequestContext
let taskUuid = ''

/**
 * Tomorrow at noon UTC, as the API takes it and as the calendar date of it.
 *
 * @return The ISO timestamp and its YYYY-MM-DD date.
 */
function tomorrowNoon(): { iso: string; day: string } {
	const due = new Date()
	due.setUTCDate(due.getUTCDate() + 1)
	due.setUTCHours(12, 0, 0, 0)
	return {
		iso: due.toISOString().replace('.000Z', '+00:00'),
		day: due.toISOString().slice(0, 10),
	}
}

/**
 * A browser page signed in as the spec's user.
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
	expect(me).toBe(user)
	return page
}

test.describe('the calendar projection of an assigned task', () => {
	// A new user's first sign-in sets up their files, which takes a while.
	test.describe.configure({ mode: 'serial', timeout: 150_000 })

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
		const made = await admin.post('/ocs/v2.php/cloud/users?format=json', {
			data: { userid: DAAN, password: PASS },
		})
		expect(made.ok(), await made.text()).toBeTruthy()
	})

	test.afterAll(async () => {
		if (taskUuid !== '') {
			await admin
				.post(`${API}/flow-tasks/${taskUuid}/cancel`, {
					data: { reason: `e2e ${RUN} cleanup` },
				})
				.catch(() => undefined)
		}
		await admin
			.delete(`/ocs/v2.php/cloud/users/${DAAN}?format=json`)
			.catch(() => undefined)
		await admin.dispose()
	})

	test('the task is in his calendar and its link opens the task', async ({
		browser,
	}) => {
		const daan = await signedIn(browser, DAAN)
		const due = tomorrowNoon()

		const created = await admin.post(`${API}/flow-tasks`, {
			data: {
				title: TITLE,
				state: 'active',
				performerType: 'user',
				assignee: DAAN,
				requester: ADMIN,
				priority: 'high',
				dueAt: due.iso,
			},
		})
		expect(created.status(), await created.text()).toBe(201)
		taskUuid = String((await created.json()).uuid)

		// The VTODO in his own calendar: title, due date, priority and a link.
		// Nextcloud 34's `personal` calendar takes events only, so the task
		// sits in a task list of his: look in each of his calendars.
		const listing = await daan.request.fetch(
			`/remote.php/dav/calendars/${DAAN}/`,
			{ method: 'PROPFIND', headers: { Depth: '1' } },
		)
		expect(listing.status()).toBe(207)
		const calendars = [
			...(await listing.text()).matchAll(/<d:href>([^<]+\/)<\/d:href>/g),
		]
			.map((m) => m[1])
			.filter((href) => href !== `/remote.php/dav/calendars/${DAAN}/`)
		let body = ''
		for (const href of calendars) {
			const ics = await daan.request.get(
				`${href}openregister-task-${taskUuid}.ics`,
				{ headers: { Accept: 'text/calendar' } },
			)
			if (ics.status() === 200) {
				body = (await ics.text()).replace(/\r?\n[ \t]/g, '')
				break
			}
		}
		expect(body).toContain('BEGIN:VTODO')
		expect(body).toContain(`SUMMARY:${TITLE}`)
		expect(body).toMatch(new RegExp(`DUE[^:\\n]*:${due.day.replace(/-/g, '')}`))
		expect(body).toMatch(/PRIORITY:[1-4]\r?\n/)
		const url = body.match(/\nURL[^:\n]*:(\S+)/)?.[1] ?? ''
		expect(url).toContain(`/flow-tasks/${taskUuid}`)
		expect(url).not.toContain('/api/')

		// In the Calendar app, on the day it is due.
		await daan.goto(`/index.php/apps/calendar/timeGridWeek/${due.day}`, {
			waitUntil: 'domcontentloaded',
		})
		await expect(daan.locator('.fc').getByText(TITLE).first()).toBeVisible({
			timeout: 45_000,
		})

		// The link it carries opens the task itself.
		await daan.goto(url, { waitUntil: 'domcontentloaded' })
		await expect(daan.getByTestId('task-title')).toContainText(TITLE, {
			timeout: 30_000,
		})
		expect(daan.url()).toContain(`/flow-tasks/${taskUuid}`)
		await daan.context().close()
	})
})

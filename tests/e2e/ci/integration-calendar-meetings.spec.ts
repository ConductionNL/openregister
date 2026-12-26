/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * MEETINGS ON A RECORD (integration-calendar).
 *
 * Two schemas in one register: one lists `calendar` in its linkedTypes, the
 * other lists only files and notes. On a record of the first, the Integrations
 * tab of the detail page carries a Meetings tab whose meetings are in date
 * order, with an Add meeting button. Adding a meeting through the dialog
 * writes a VEVENT into the user's own calendar, tagged with the record, and it
 * shows in the tab without a reload. Unlinking it removes it from the tab and
 * leaves the event in the calendar. A record of the second schema shows no
 * Meetings tab and no Events tab.
 *
 * Needs the Calendar app (tests/e2e/ci/seed.sh installs it). The VEVENTs are
 * read back over CalDAV, the way the Calendar app reads them.
 *
 * SELF-CLEANING: the events, objects, register and schemas are removed.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const RUN = Math.random().toString(36).slice(2, 10)

let api: APIRequestContext
let registerId = ''
let registerSlug = ''
const schemas: Record<
	'linked' | 'unlinked',
	{ id: string; slug: string; uuid: string }
> = {
	linked: { id: '', slug: '', uuid: '' },
	unlinked: { id: '', slug: '', uuid: '' },
}
/** CalDAV hrefs of every event this spec made, removed in afterAll. */
const davHrefs: string[] = []

/** A local date-time string `days` from now at `hour`:00, as datetime-local and the API take it. */
function at(days: number, hour: number): string {
	const d = new Date()
	d.setDate(d.getDate() + days)
	const pad = (n: number) => String(n).padStart(2, '0')
	return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(hour)}:00`
}

/** Close any modal (support dialog, setup wizard) that opens over the page. */
async function clearDialogs(page: Page): Promise<void> {
	for (let attempt = 0; attempt < 3; attempt++) {
		if ((await page.locator('.modal-mask:visible').count()) === 0) {
			return
		}
		await page.keyboard.press('Escape')
		await page.waitForTimeout(300)
	}
}

/** Open a record's detail page and its Integrations tab. */
async function openIntegrations(
	page: Page,
	which: 'linked' | 'unlinked',
): Promise<void> {
	const s = schemas[which]
	await page.goto(
		`/index.php/apps/openregister/objects/${registerSlug}/${s.slug}/${s.uuid}`,
		{ waitUntil: 'domcontentloaded' },
	)
	const integrations = page.getByRole('tab', { name: 'Integrations', exact: true })
	await expect(
		integrations,
		'no Integrations tab on the object detail page',
	).toBeVisible({ timeout: 30_000 })
	// The page settles its tab after the record's reads land, which can take
	// the first click back: click until the Integrations tab stays selected.
	await expect(async () => {
		await clearDialogs(page)
		await integrations.click()
		await expect(integrations).toHaveAttribute('aria-selected', 'true', {
			timeout: 2_000,
		})
		// The widget draws its tab strip once the registry is read.
		await expect(
			page.locator('[data-testid^="cn-integration-widget-tab-"]').first(),
		).toBeVisible({ timeout: 5_000 })
	}).toPass({ timeout: 40_000 })
}

/** Open the Meetings tab inside the Integrations widget and wait for its list. */
async function openMeetings(page: Page): Promise<void> {
	const tab = page.getByTestId('cn-integration-widget-tab-calendar')
	await expect(
		tab,
		'no Meetings tab for a schema that lists calendar',
	).toBeVisible()
	await expect(tab).toContainText('Meetings')
	// The widget remembers the last tab it showed, so the meetings may already
	// be read on mount: wait for the list, not for a request.
	await tab.click()
	await expect(page.locator('.cn-calendar-tab')).toBeVisible()
	await expect(page.locator('.cn-calendar-tab .loading-icon')).toHaveCount(0, {
		timeout: 20_000,
	})
}

/** The VEVENT at a CalDAV href, or null when the calendar no longer has it. */
async function davEvent(href: string): Promise<string | null> {
	const response = await api.get(href, { headers: { Accept: 'text/calendar' } })
	return response.status() === 200 ? await response.text() : null
}

/** Every VEVENT in the admin's calendars whose SUMMARY is `summary`, by href. */
async function davFind(
	summary: string,
): Promise<Array<{ href: string; ics: string }>> {
	const report = `<?xml version="1.0"?>
<c:calendar-query xmlns:d="DAV:" xmlns:c="urn:ietf:params:xml:ns:caldav">
  <d:prop><c:calendar-data/></d:prop>
  <c:filter><c:comp-filter name="VCALENDAR"><c:comp-filter name="VEVENT">
    <c:prop-filter name="SUMMARY"><c:text-match collation="i;octet">${summary}</c:text-match></c:prop-filter>
  </c:comp-filter></c:comp-filter></c:filter>
</c:calendar-query>`
	const found: Array<{ href: string; ics: string }> = []
	const home = await api.fetch(`/remote.php/dav/calendars/${ADMIN}/`, {
		method: 'PROPFIND',
		headers: { Depth: '1', 'Content-Type': 'application/xml' },
		data: '<?xml version="1.0"?><d:propfind xmlns:d="DAV:"><d:prop><d:resourcetype/></d:prop></d:propfind>',
	})
	const calendars = [...(await home.text()).matchAll(/<d:href>([^<]+)<\/d:href>/g)]
		.map((m) => m[1])
		.filter(
			(href) =>
				href !== `/remote.php/dav/calendars/${ADMIN}/`
				&& !/(inbox|outbox|trashbin)\/$/.test(href),
		)
	for (const calendar of calendars) {
		const response = await api.fetch(calendar, {
			method: 'REPORT',
			headers: { Depth: '1', 'Content-Type': 'application/xml' },
			data: report,
		})
		const body = await response.text()
		for (const m of body.matchAll(
			/<d:response>[\s\S]*?<d:href>([^<]+)<\/d:href>[\s\S]*?<cal:calendar-data[^>]*>([\s\S]*?)<\/cal:calendar-data>/g,
		)) {
			found.push({ href: m[1], ics: m[2] })
		}
	}
	return found
}

test.describe.configure({ mode: 'serial' })
test.setTimeout(90_000)

test.describe('meetings on a record', () => {
	test.beforeAll(async () => {
		api = await pwRequest.newContext({
			baseURL: BASE,
			storageState: { cookies: [], origins: [] },
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
			},
		})

		const apps = await api.get(
			'/ocs/v2.php/cloud/apps?filter=enabled&format=json',
		)
		const enabled: string[] = apps.ok()
			? ((await apps.json()).ocs?.data?.apps ?? [])
			: []
		expect(
			enabled,
			'the Calendar app must be enabled (tests/e2e/ci/seed.sh)',
		).toContain('calendar')

		const linkedTypes = {
			linked: ['calendar', 'files'],
			unlinked: ['files', 'notes'],
		}
		for (const which of ['linked', 'unlinked'] as const) {
			const created = await api.post(`${API}/schemas`, {
				data: {
					title: `Overleg ${which} ${RUN}`,
					slug: `overleg-${which}-${RUN}`,
					properties: { titel: { type: 'string' } },
					configuration: { linkedTypes: linkedTypes[which] },
				},
			})
			expect(
				created.ok(),
				`schema create: ${created.status()} ${await created.text()}`,
			).toBeTruthy()
			const body = await created.json()
			schemas[which].id = String(body.id)
			schemas[which].slug = body.slug
		}

		const register = await api.post(`${API}/registers`, {
			data: {
				title: `Overleg ${RUN}`,
				slug: `overleg-${RUN}`,
				schemas: [Number(schemas.linked.id), Number(schemas.unlinked.id)],
			},
		})
		expect(register.ok(), `register create: ${register.status()}`).toBeTruthy()
		const registerBody = await register.json()
		registerId = String(registerBody.id)
		registerSlug = registerBody.slug

		for (const which of ['linked', 'unlinked'] as const) {
			const object = await api.post(
				`${API}/objects/${registerSlug}/${schemas[which].slug}`,
				{
					data: { titel: `Wijkoverleg ${which}` },
				},
			)
			expect(object.ok(), `object create: ${object.status()}`).toBeTruthy()
			const body = await object.json()
			schemas[which].uuid = body.id ?? body['@self']?.id
		}

		// Two meetings on the linked record, the later one written first, so the
		// tab's order is its own and not the order of writing.
		for (const [summary, days] of [
			[`Later overleg ${RUN}`, 9],
			[`Eerder overleg ${RUN}`, 3],
		] as const) {
			const event = await api.post(
				`${API}/objects/${registerSlug}/${schemas.linked.slug}/${schemas.linked.uuid}/events`,
				{
					data: { summary, dtstart: at(days, 10), dtend: at(days, 11) },
				},
			)
			expect(
				event.ok(),
				`event create: ${event.status()} ${await event.text()}`,
			).toBeTruthy()
		}
	})

	test.afterAll(async () => {
		for (const { href } of await davFind(RUN).catch(() => [])) {
			davHrefs.push(href)
		}
		for (const href of davHrefs) {
			await api.delete(href).catch(() => {})
		}
		for (const which of ['linked', 'unlinked'] as const) {
			if (schemas[which].uuid) {
				await api
					.delete(
						`${API}/objects/${registerSlug}/${schemas[which].slug}/${schemas[which].uuid}`,
					)
					.catch(() => {})
			}
		}
		if (registerId) {
			await api.delete(`${API}/registers/${registerId}`).catch(() => {})
		}
		for (const which of ['linked', 'unlinked'] as const) {
			if (schemas[which].id) {
				await api
					.delete(`${API}/schemas/${schemas[which].id}`)
					.catch(() => {})
			}
		}
		await api?.dispose()
	})

	/**
	 * @e2e integration-calendar::tab-appears-for-schemas-with-calendar-in-linkedtypes
	 * @e2e integration-calendar::detail-page-surface-includes-create-cta
	 */
	test('a schema that lists calendar shows a Meetings tab with its meetings in date order', async ({
		page,
	}) => {
		await openIntegrations(page, 'linked')
		await openMeetings(page)

		const titles = page.locator('.cn-calendar-tab__title')
		await expect(titles).toHaveText([
			`Eerder overleg ${RUN}`,
			`Later overleg ${RUN}`,
		])
		await expect(
			page
				.locator('.cn-calendar-tab')
				.getByRole('button', { name: 'Add meeting' }),
		).toBeVisible()
	})

	/**
	 * @e2e integration-calendar::tab-hidden-for-schemas-without-calendar-in-linkedtypes
	 */
	test('a schema without calendar in linkedTypes shows no Meetings tab', async ({
		page,
	}) => {
		await openIntegrations(page, 'unlinked')

		// The control: the widget drew its other tabs, so the absence is the gating.
		await expect(
			page.getByTestId('cn-integration-widget-tab-files'),
		).toBeVisible()
		await expect(
			page.getByTestId('cn-integration-widget-tab-calendar'),
		).toHaveCount(0)
		await expect(
			page.getByRole('tab', { name: 'Events', exact: true }),
		).toHaveCount(0)
	})

	/**
	 * @e2e integration-calendar::inline-meeting-creation
	 */
	test("a meeting added from the tab is written to the user's calendar and shows without a reload", async ({
		page,
	}) => {
		await openIntegrations(page, 'linked')
		await openMeetings(page)

		const summary = `Nieuw overleg ${RUN}`
		await page
			.locator('.cn-calendar-tab')
			.getByRole('button', { name: 'Add meeting' })
			.click()
		const dialog = page.getByRole('dialog', { name: 'New meeting' })
		await expect(dialog).toBeVisible()
		await dialog.getByLabel('Summary').fill(summary)
		await dialog.locator('#cn-cec-start').fill(at(5, 14))
		await dialog.locator('#cn-cec-end').fill(at(5, 15))

		const posted = page.waitForRequest(
			(r) =>
				r.method() === 'POST'
				&& new URL(r.url()).pathname.endsWith(
					`/${schemas.linked.uuid}/events`,
				),
		)
		const navigations: string[] = []
		page.on(
			'framenavigated',
			(frame) => frame === page.mainFrame() && navigations.push(frame.url()),
		)
		await dialog.getByRole('button', { name: 'Create meeting' }).click()
		const request = await posted
		expect(request.postDataJSON()).toMatchObject({ summary })

		await expect(dialog).toBeHidden()
		await expect(
			page.locator('.cn-calendar-tab__title', { hasText: summary }),
		).toBeVisible()
		// Between the dates of the two seeded meetings, so it sits between them.
		await expect(page.locator('.cn-calendar-tab__title')).toHaveText([
			`Eerder overleg ${RUN}`,
			summary,
			`Later overleg ${RUN}`,
		])
		expect(navigations, 'the meeting appeared through a page reload').toEqual([])

		const events = await davFind(summary)
		expect(events, "one VEVENT in the user's calendar").toHaveLength(1)
		davHrefs.push(events[0].href)
		const ics = events[0].ics
		expect(ics).toContain(`X-OPENREGISTER-OBJECT:${schemas.linked.uuid}`)
		expect(ics).toMatch(/X-OPENREGISTER-REGISTER:/)
		expect(ics).toMatch(/X-OPENREGISTER-SCHEMA:/)
	})

	/**
	 * @e2e integration-calendar::unlink-does-not-delete-the-vevent
	 */
	test('unlinking a meeting removes it from the tab and leaves it in the calendar', async ({
		page,
	}) => {
		const summary = `Eerder overleg ${RUN}`
		const [before] = await davFind(summary)
		expect(before, 'the seeded meeting is in the calendar').toBeTruthy()

		await openIntegrations(page, 'linked')
		await openMeetings(page)
		const row = page.locator('.cn-calendar-tab__event', { hasText: summary })
		await expect(row).toBeVisible()

		await row.getByRole('button', { name: 'Actions' }).click()
		const unlinked = page.waitForResponse(
			(r) =>
				r.request().method() === 'DELETE'
				&& /\/events\/[^/]+\/link$/.test(new URL(r.url()).pathname),
		)
		await page.getByRole('menuitem', { name: 'Unlink' }).click()
		expect((await unlinked).ok()).toBeTruthy()

		await expect(
			page.locator('.cn-calendar-tab__title', { hasText: summary }),
		).toHaveCount(0)
		await expect(
			page.locator('.cn-calendar-tab__title', {
				hasText: `Later overleg ${RUN}`,
			}),
		).toBeVisible()

		const after = await davEvent(before.href)
		expect(after, "the VEVENT is still in the user's calendar").not.toBeNull()
		expect(after).toContain(`SUMMARY:${summary}`)
	})
})

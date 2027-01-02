/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A declared deadline is a platform calendar (platform-caldav-backend 2.1).
 *
 * A schema declares `beslistermijn` as a deadline with an alarm three days
 * before; one object carries that date. The platform calendar the schema
 * becomes is read over CalDAV, the way the Calendar app and every desktop
 * client read it, and must carry the same event as the subscribable feed:
 * an all-day event on the deadline with `TRIGGER;RELATED=START:-P3D`.
 *
 * The last test opens the Calendar app on the deadline's month. It is skipped,
 * not failed, on an instance without the Calendar app (it is not in the server
 * release tarball).
 *
 * SELF-CLEANING: the feed token, the object, the register and the schema are removed.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const API = '/index.php/apps/openregister/api'
const RUN = `e2e-${Date.now().toString(36)}`
const DEADLINE = '2027-03-18'
const TITLE = `Bezwaar ${RUN}`

let admin: APIRequestContext
let schemaId = 0
let registerId = 0
let objectId = ''
let feedId = 0
let feedToken = ''

/**
 * The calendar URL of the schema in the administrator's CalDAV home.
 *
 * @return The collection URL
 */
function calendarUrl(): string {
	return `/remote.php/dav/calendars/${ADMIN}/app-generated--dav-wrapper--openregister-schema-${schemaId}/`
}

/**
 * The VEVENT blocks of an iCalendar text, unfolded, with DTSTAMP and URL left out
 * (DTSTAMP is the read time; Sabre adds VALUE=URI to URL on CalDAV only).
 *
 * @param ics The iCalendar text
 * @return One string per event
 */
function events(ics: string): string[] {
	const unfolded = ics.replace(/\r?\n[ \t]/g, '')
	return [...unfolded.matchAll(/BEGIN:VEVENT\r?\n([\s\S]*?)END:VEVENT/g)].map(
		(match) =>
			match[1]
				.split(/\r?\n/)
				.filter(
					(line) =>
						line !== ''
						&& !line.startsWith('DTSTAMP')
						&& !line.startsWith('URL'),
				)
				.join('\n'),
	)
}

test.describe('platform caldav: a declared deadline', () => {
	test.beforeAll(async () => {
		admin = await pwRequest.newContext({
			baseURL: BASE,
			httpCredentials: {
				username: ADMIN,
				password: ADMIN_PASS,
				send: 'always',
			},
			extraHTTPHeaders: { 'OCS-APIRequest': 'true' },
		})

		const schema = await admin.post(`${API}/schemas`, {
			data: {
				title: `Bezwaren ${RUN}`,
				slug: `${RUN}-bezwaren`,
				properties: {
					title: { type: 'string' },
					beslistermijn: { type: 'string', format: 'date' },
				},
				configuration: {
					calendarProvider: {
						enabled: true,
						dtstart: 'beslistermijn',
						titleTemplate: '{{title}}',
						dates: {
							beslistermijn: { kind: 'deadline', alarmOffsetDays: 3 },
						},
					},
				},
			},
		})
		expect(schema.status(), await schema.text()).toBeLessThan(300)
		schemaId = (await schema.json()).id

		const register = await admin.post(`${API}/registers`, {
			data: {
				title: `Zaken ${RUN}`,
				slug: `${RUN}-zaken`,
				schemas: [schemaId],
			},
		})
		expect(register.status(), await register.text()).toBeLessThan(300)
		registerId = (await register.json()).id

		const object = await admin.post(`${API}/objects/${registerId}/${schemaId}`, {
			data: { title: TITLE, beslistermijn: DEADLINE },
		})
		expect(object.status(), await object.text()).toBeLessThan(300)
		objectId = (await object.json()).id

		const feed = await admin.post(`${API}/calendar-feeds`, {
			data: {
				scopeType: 'schema',
				scopeId: String(schemaId),
				name: `Bezwaren ${RUN}`,
			},
		})
		expect(feed.status(), await feed.text()).toBeLessThan(300)
		const minted = await feed.json()
		feedId = minted.id
		feedToken = minted.token
	})

	test.afterAll(async () => {
		if (feedId) {
			await admin.delete(`${API}/calendar-feeds/${feedId}`)
		}
		if (objectId) {
			await admin.delete(
				`${API}/objects/${registerId}/${schemaId}/${objectId}`,
			)
		}
		if (registerId) {
			await admin.delete(`${API}/registers/${registerId}`)
		}
		if (schemaId) {
			await admin.delete(`${API}/schemas/${schemaId}`)
		}
		await admin.dispose()
	})

	test('the schema is a calendar in the CalDAV home', async () => {
		const response = await admin.fetch(`/remote.php/dav/calendars/${ADMIN}/`, {
			method: 'PROPFIND',
			headers: { Depth: '1' },
		})
		expect(response.status()).toBe(207)
		expect(await response.text()).toContain(calendarUrl())
	})

	test('a calendar-query REPORT answers the deadline, matching the feed', async () => {
		const report = await admin.fetch(calendarUrl(), {
			method: 'REPORT',
			headers: {
				Depth: '1',
				'Content-Type': 'application/xml; charset=utf-8',
			},
			data:
				'<?xml version="1.0"?>'
				+ '<c:calendar-query xmlns:d="DAV:" xmlns:c="urn:ietf:params:xml:ns:caldav">'
				+ '<d:prop><d:getetag/><c:calendar-data/></d:prop>'
				+ '<c:filter><c:comp-filter name="VCALENDAR"><c:comp-filter name="VEVENT">'
				+ '<c:time-range start="20270301T000000Z" end="20270401T000000Z"/>'
				+ '</c:comp-filter></c:comp-filter></c:filter>'
				+ '</c:calendar-query>',
		})
		const body = await report.text()
		expect(report.status(), body).toBe(207)

		const calDav = events(body.replace(/&#13;/g, ''))
		expect(calDav).toHaveLength(1)
		expect(calDav[0]).toContain('DTSTART;VALUE=DATE:20270318')
		expect(calDav[0]).toContain('TRIGGER;RELATED=START:-P3D')
		expect(calDav[0]).toContain(`SUMMARY:${TITLE}`)

		const feed = await admin.get(`${API}/public/calendar-feeds/${feedToken}.ics`)
		expect(feed.status()).toBe(200)
		expect(calDav).toEqual(events(await feed.text()))
	})

	test('the event is readable on its own by its file name', async () => {
		const uid = `openregister-${schemaId}-${objectId}-beslistermijn@openregister.app`
		const response = await admin.get(
			`${calendarUrl()}${encodeURIComponent(uid)}.ics`,
		)
		expect(response.status()).toBe(200)
		expect(events(await response.text())[0]).toContain(
			'DTSTART;VALUE=DATE:20270318',
		)
	})

	test('a client write is refused', async () => {
		const response = await admin.put(`${calendarUrl()}${RUN}.ics`, {
			headers: { 'Content-Type': 'text/calendar' },
			data: `BEGIN:VCALENDAR\r\nVERSION:2.0\r\nBEGIN:VEVENT\r\nUID:${RUN}\r\nDTSTART:20270318T090000Z\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n`,
		})
		expect(response.status()).toBe(403)
	})

	test.describe('in the Calendar app', () => {
		test.use({ storageState: STORAGE_STATE })

		test('the deadline shows on its day', async ({ page }) => {
			const apps = await admin.get(
				'/ocs/v2.php/cloud/apps?filter=enabled&format=json',
			)
			const enabled: string[] = (await apps.json())?.ocs?.data?.apps ?? []
			test.skip(
				!enabled.includes('calendar'),
				'the Calendar app is not installed on this instance',
			)

			await page.goto(`/index.php/apps/calendar/dayGridMonth/${DEADLINE}`)
			await expect(page.getByText(TITLE).first()).toBeVisible({
				timeout: 30_000,
			})
		})
	})
})

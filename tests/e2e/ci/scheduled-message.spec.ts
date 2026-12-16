import type { APIRequestContext } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * SEND AT: schedule a message from a case, list it, cancel it.
 *
 * @e2e integration-message-dispatch::a-cancelled-message-never-leaves
 *
 * A handler schedules an e-mail for a moment in the future, bound to a case.
 * The case lists it as pending, with the Message-ID it will leave with and no
 * attempt made; the case's audit trail says it was scheduled. The handler
 * cancels it: the list reads cancelled, a second cancel is a conflict, and the
 * audit trail says it was cancelled. The sweep that sends a due message runs
 * in cron and is covered by ScheduledMessageSweepTest; the routes in full by
 * the scheduled-messages Newman collection.
 *
 * Hermetic: it creates its own register, schema and case and removes them.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const RUN = Math.random().toString(36).slice(2, 10)
const API = '/index.php/apps/openregister/api'
const SEND_AT = new Date(Date.now() + 7 * 24 * 3600 * 1000)
	.toISOString()
	.replace(/\.\d{3}Z$/, '+00:00')

/** Build an API context authenticated as one user. */
async function contextFor(
	user: string,
	password: string,
): Promise<APIRequestContext> {
	return pwRequest.newContext({
		baseURL: BASE,
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${user}:${password}`).toString('base64')}`,
			'OCS-APIRequest': 'true',
			Accept: 'application/json',
		},
	})
}

test.describe.configure({ mode: 'serial' })

test.describe('a message scheduled on a case', () => {
	let admin: APIRequestContext
	let registerId = ''
	let schemaId = ''
	let register = ''
	let schema = ''
	let caseId = ''
	let messageId = ''

	const casePath = (): string => `${API}/objects/${register}/${schema}/${caseId}`
	const auditActions = async (): Promise<string[]> => {
		const response = await admin.get(`${casePath()}/audit-trails?_limit=100`)
		expect(response.status(), await response.text()).toBe(200)

		return ((await response.json()).results as Array<{ action: string }>).map(
			(entry) => entry.action,
		)
	}

	test.beforeAll(async () => {
		admin = await contextFor(ADMIN, ADMIN_PASS)
		register = `e2e-sm-${RUN}`
		schema = `e2e-sm-zaak-${RUN}`
		const sch = await admin.post(`${API}/schemas`, {
			data: {
				title: `e2e zaak ${RUN}`,
				slug: schema,
				properties: { title: { type: 'string' } },
			},
		})
		expect(sch.ok(), `schema: ${await sch.text()}`).toBeTruthy()
		schemaId = String((await sch.json()).id)
		const reg = await admin.post(`${API}/registers`, {
			data: {
				title: `e2e scheduled messages ${RUN}`,
				slug: register,
				schemas: [Number(schemaId)],
			},
		})
		expect(reg.ok(), `register: ${await reg.text()}`).toBeTruthy()
		registerId = String((await reg.json()).id)
		const created = await admin.post(`${API}/objects/${register}/${schema}`, {
			data: { title: 'Aanvraag parkeervergunning' },
		})
		expect(created.ok(), `case: ${await created.text()}`).toBeTruthy()
		const body = await created.json()
		caseId = String(body.id ?? body['@self'].id)
	})

	test.afterAll(async () => {
		if (caseId !== '') {
			await admin.delete(casePath())
		}
		if (registerId !== '') {
			await admin.delete(`${API}/registers/${registerId}`)
		}
		if (schemaId !== '') {
			await admin.delete(`${API}/schemas/${schemaId}`)
		}
	})

	test('the handler schedules an e-mail on the case', async () => {
		const response = await admin.post(`${API}/integrations/email/send`, {
			data: {
				to: 'burger@example.test',
				subject: 'Herinnering afspraak',
				text: 'Uw afspraak is volgende week.',
				sendAt: SEND_AT,
				object: { register, schema, id: caseId },
			},
		})
		expect(response.status(), await response.text()).toBe(202)
		const message = await response.json()
		expect(message.state).toBe('pending')
		expect(Date.parse(message.sendAt)).toBe(Date.parse(SEND_AT))
		expect(message.messageId).toMatch(/^<[^@>]+@[^>]+>$/)
		messageId = String(message.id)
	})

	test('the case lists it, pending, and its audit trail says it was scheduled', async () => {
		const response = await admin.get(`${casePath()}/messages`)
		expect(response.status(), await response.text()).toBe(200)
		const list = await response.json()
		expect(list.total).toBe(1)
		expect(String(list.results[0].id)).toBe(messageId)
		expect(list.results[0].state).toBe('pending')
		expect(list.results[0].attempts).toBe(0)

		expect(await auditActions()).toContain('message.scheduled')
	})

	test('the handler cancels it; it reads cancelled and cannot be cancelled again', async () => {
		const cancelled = await admin.post(
			`${casePath()}/messages/${messageId}/cancel`,
		)
		expect(cancelled.status(), await cancelled.text()).toBe(200)
		expect((await cancelled.json()).state).toBe('cancelled')

		const again = await admin.post(`${casePath()}/messages/${messageId}/cancel`)
		expect(again.status()).toBe(409)

		const list = await (await admin.get(`${casePath()}/messages`)).json()
		expect(list.results.map((m: { state: string }) => m.state)).toEqual([
			'cancelled',
		])

		expect(await auditActions()).toContain('message.cancelled')
	})
})

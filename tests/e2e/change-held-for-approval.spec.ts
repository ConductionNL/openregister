/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A CHANGE HELD FOR APPROVAL: a bank account change waits on the record until a
 * second person approves it.
 *
 * @e2e records-change-held-for-approval::a-gated-change-waits-and-is-applied-on-approval
 *
 * openspec/changes/records-change-held-for-approval task 4.1. The schema declares
 * an approval chain whose `gate.change` covers `iban`, approved by one group.
 * The submitter (e2e-owner) changes the IBAN: the API answers 202 with the
 * pending change, the record still reads the old IBAN, and the record page shows
 * the pending change panel with the delta and the submitter. The submitter's own
 * approve is refused (separation of duties). The approver (e2e-other, a member of
 * the group) approves the task, after which the record reads the new IBAN and the
 * panel is gone.
 *
 * Needs the two non-admin users `tests/e2e/ci/seed.sh` seeds. Hermetic otherwise:
 * it creates its own group, schema, register and record and removes them.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const SUBMITTER = 'e2e-owner'
const APPROVER = 'e2e-other'
const PASS = 'E2e-Share-Pass-123'
const RUN = Math.random().toString(36).slice(2, 10)
const API = '/index.php/apps/openregister/api'
const GROUP = `e2e-financieel-${RUN}`
const OLD_IBAN = 'NL91ABNA0417164300'
const NEW_IBAN = 'NL20INGB0001234567'

/** An API context authenticated as one user. */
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

test.describe('a change held for approval', () => {
	let admin: APIRequestContext
	let submitter: APIRequestContext
	let approver: APIRequestContext
	let registerId = ''
	let schemaId = ''
	let uuid = ''

	test.beforeAll(async () => {
		admin = await contextFor(ADMIN, ADMIN_PASS)
		submitter = await contextFor(SUBMITTER, PASS)
		approver = await contextFor(APPROVER, PASS)

		expect(
			(
				await admin.post('/ocs/v2.php/cloud/groups', {
					form: { groupid: GROUP },
				})
			).ok(),
		).toBeTruthy()
		expect(
			(
				await admin.post(`/ocs/v2.php/cloud/users/${APPROVER}/groups`, {
					form: { groupid: GROUP },
				})
			).ok(),
		).toBeTruthy()

		const schema = await admin.post(`${API}/schemas`, {
			data: {
				title: `Leverancier ${RUN}`,
				slug: `leverancier-${RUN}`,
				properties: {
					name: { type: 'string', title: 'Name' },
					iban: { type: 'string', title: 'IBAN' },
				},
				authorization: {
					read: ['authenticated'],
					create: ['authenticated'],
					update: ['authenticated'],
				},
				configuration: {
					'x-openregister-approval-chains': {
						'bank-details': {
							gate: { change: { properties: ['iban'] } },
							approvers: [{ role: GROUP }],
							onApprove: 'applyChange',
						},
					},
				},
			},
		})
		expect(schema.status(), await schema.text()).toBe(201)
		schemaId = String((await schema.json()).id)

		const register = await admin.post(`${API}/registers`, {
			data: {
				title: `Leveranciers ${RUN}`,
				slug: `leveranciers-${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.status(), await register.text()).toBe(201)
		registerId = String((await register.json()).id)

		// The create carries an IBAN too, so it is created by the administrator before the gate matters.
		const created = await admin.post(
			`${API}/objects/${registerId}/${schemaId}`,
			{
				data: { name: `Bakkerij Jansen ${RUN}` },
			},
		)
		expect(created.status(), await created.text()).toBe(201)
		const body = await created.json()
		uuid = String(body['@self']?.id ?? body.id)
	})

	test.afterAll(async () => {
		if (uuid) {
			await admin.delete(`${API}/objects/${registerId}/${schemaId}/${uuid}`)
		}
		if (registerId) {
			await admin.delete(`${API}/registers/${registerId}`)
		}
		if (schemaId) {
			await admin.delete(`${API}/schemas/${schemaId}`)
		}
		await admin.delete(`/ocs/v2.php/cloud/groups/${GROUP}`)
		await Promise.all([admin.dispose(), submitter.dispose(), approver.dispose()])
	})

	test('the first IBAN is set through the gate as well', async () => {
		// Setting an IBAN where there was none is a change to a gated field too: approve it through the chain.
		const first = await admin.patch(
			`${API}/objects/${registerId}/${schemaId}/${uuid}`,
			{ data: { iban: OLD_IBAN } },
		)
		expect(first.status(), await first.text()).toBe(202)

		const tasks = await approver.get(
			`${API}/flow-tasks?objectUuid=${uuid}&isTerminal=false&scope=all`,
		)
		expect(tasks.status()).toBe(200)
		const task = ((await tasks.json()).results ?? [])[0]
		expect(task, 'the approver sees the approval task').toBeTruthy()
		await approver.post(`${API}/flow-tasks/${task.uuid}/claim`, { data: {} })
		const approved = await approver.post(
			`${API}/flow-tasks/${task.uuid}/complete`,
			{ data: { outcome: 'approved' } },
		)
		expect(approved.status(), await approved.text()).toBe(200)

		const read = await admin.get(
			`${API}/objects/${registerId}/${schemaId}/${uuid}`,
		)
		expect((await read.json()).iban).toBe(OLD_IBAN)
	})

	test('a gated change waits, shows on the record and is applied on approval', async ({
		browser,
	}) => {
		const held = await submitter.patch(
			`${API}/objects/${registerId}/${schemaId}/${uuid}`,
			{ data: { iban: NEW_IBAN } },
		)
		expect(held.status(), await held.text()).toBe(202)
		const pendingKey = String((await held.json()).pendingChange ?? '')
		expect(pendingKey).toMatch(/^pending-\d+$/)

		const unchanged = await admin.get(
			`${API}/objects/${registerId}/${schemaId}/${uuid}`,
		)
		expect(
			(await unchanged.json()).iban,
			'the record still reads the old IBAN',
		).toBe(OLD_IBAN)

		// The record page shows the pending change: the delta and the submitter.
		const context = await browser.newContext({
			baseURL: BASE,
			httpCredentials: { username: ADMIN, password: ADMIN_PASS },
		})
		const page = await context.newPage()
		await page.goto(
			`/index.php/apps/openregister/objects/${registerId}/${schemaId}/${uuid}`,
		)
		const panel = page.getByTestId(`pending-change-${pendingKey}`)
		await expect(panel).toBeVisible()
		await expect(panel).toContainText(OLD_IBAN)
		await expect(panel).toContainText(NEW_IBAN)
		await expect(panel).toContainText(SUBMITTER)
		await expect(page.getByTestId('pending-change-task').first()).toBeVisible()

		// The submitter may not decide their own change.
		const tasks = await approver.get(
			`${API}/flow-tasks?objectUuid=${uuid}&isTerminal=false&scope=all`,
		)
		const task = ((await tasks.json()).results ?? [])[0]
		expect(task, 'the approver sees the approval task').toBeTruthy()
		const own = await submitter.post(`${API}/flow-tasks/${task.uuid}/complete`, {
			data: { outcome: 'approved' },
		})
		expect(own.status(), 'separation of duties refuses the submitter').toBe(403)

		await approver.post(`${API}/flow-tasks/${task.uuid}/claim`, { data: {} })
		const approved = await approver.post(
			`${API}/flow-tasks/${task.uuid}/complete`,
			{ data: { outcome: 'approved' } },
		)
		expect(approved.status(), await approved.text()).toBe(200)

		const applied = await admin.get(
			`${API}/objects/${registerId}/${schemaId}/${uuid}`,
		)
		expect((await applied.json()).iban, 'the approved change is applied').toBe(
			NEW_IBAN,
		)

		await page.reload()
		await expect(page.getByTestId('pending-change-panel')).toHaveCount(0)
		await context.close()
	})
})

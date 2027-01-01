import type { APIRequestContext } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A handler's look at an audited field is on record, and the audit page finds
 * it with the Reveal filter (sensitive-field-reveal-audit task 3.1).
 *
 * The test declares a schema whose `bsn` may be read by one group and is
 * audited (`authorization: {read: [{group}], audit: true}`), creates one
 * person, and reads it as a handler in that group: the trail then holds one
 * `property.revealed` entry naming the handler and `bsn`. A colleague outside
 * the group reads the same object without the field and leaves no reveal.
 * The administrator then chooses "Reveal" in the audit page's action filter
 * and sees the handler's entry for that object.
 *
 * @e2e openspec/changes/archive/2026-12-05-sensitive-field-reveal-audit/specs
 */
import { expect, test } from '@playwright/test'
import * as path from 'path'

const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const API = '/index.php/apps/openregister/api'
const OCS_USERS = '/ocs/v2.php/cloud/users'
const AUDIT_PAGE = '/index.php/apps/openregister/audit-trails'
const JSON_HEADERS = {
	Accept: 'application/json',
	'Content-Type': 'application/json',
	'OCS-APIRequest': 'true',
}
const OCS_HEADERS = { Accept: 'application/json', 'OCS-APIRequest': 'true' }
const RUN = Date.now().toString(36)
const GROUP = `bsn-geautoriseerd-${RUN}`
const HANDLER = { id: `behandelaar-${RUN}`, password: `Behandelaar-${RUN}-2026!` }
const COLLEAGUE = { id: `collega-${RUN}`, password: `Collega-${RUN}-2026!` }

/**
 * Read one object as one user, with plain fetch: Playwright's request
 * contexts carry the suite's administrator Authorization header.
 *
 * @param baseURL The instance.
 * @param user The user.
 * @param user.id The login.
 * @param user.password The password.
 * @param url The object's URL.
 * @return The status and the body.
 */
async function readAs(
	baseURL: string,
	user: { id: string; password: string },
	url: string,
): Promise<{ status: number; body: Record<string, unknown> }> {
	const response = await fetch(`${baseURL}${url}`, {
		headers: {
			...JSON_HEADERS,
			Authorization: `Basic ${Buffer.from(`${user.id}:${user.password}`).toString('base64')}`,
		},
	})
	return {
		status: response.status,
		body: (await response.json()) as Record<string, unknown>,
	}
}

/**
 * Create a user, optionally in a group.
 *
 * @param request The admin request context.
 * @param user The user.
 * @param user.id The login.
 * @param user.password The password.
 * @param groups The groups.
 * @return Nothing.
 */
async function createUser(
	request: APIRequestContext,
	user: { id: string; password: string },
	groups: string[],
): Promise<void> {
	const response = await request.post(OCS_USERS, {
		headers: OCS_HEADERS,
		form: {
			userid: user.id,
			password: user.password,
			...Object.fromEntries(groups.map((group, i) => [`groups[${i}]`, group])),
		},
	})
	expect(response.status(), `user ${user.id} is created`).toBe(200)
}

test.describe('reveal-audit', () => {
	test.use({ storageState: STORAGE_STATE, viewport: { width: 1600, height: 900 } })
	test.setTimeout(120_000)

	test("a handler's look at an audited field is on the audit page under Reveal", async ({
		page,
		request,
		baseURL,
	}) => {
		const cleanup: Array<() => Promise<unknown>> = []
		try {
			expect(
				(
					await request.post('/ocs/v2.php/cloud/groups', {
						headers: OCS_HEADERS,
						form: { groupid: GROUP },
					})
				).status(),
			).toBe(200)
			cleanup.push(() =>
				request.delete(`/ocs/v2.php/cloud/groups/${GROUP}`, {
					headers: OCS_HEADERS,
				}),
			)
			await createUser(request, HANDLER, [GROUP])
			cleanup.push(() =>
				request.delete(`${OCS_USERS}/${HANDLER.id}`, {
					headers: OCS_HEADERS,
				}),
			)
			await createUser(request, COLLEAGUE, [])
			cleanup.push(() =>
				request.delete(`${OCS_USERS}/${COLLEAGUE.id}`, {
					headers: OCS_HEADERS,
				}),
			)

			const schema = await (
				await request.post(`${API}/schemas`, {
					headers: JSON_HEADERS,
					data: {
						title: `Reveal persoon ${RUN}`,
						slug: `reveal-persoon-${RUN}`,
						properties: {
							naam: { type: 'string', title: 'Naam' },
							bsn: {
								type: 'string',
								title: 'BSN',
								authorization: {
									read: [{ group: GROUP }],
									audit: true,
								},
							},
						},
					},
				})
			).json()
			expect(schema.id, 'the schema with an audited bsn is saved').toBeTruthy()
			cleanup.push(() =>
				request.delete(`${API}/schemas/${schema.id}`, {
					headers: JSON_HEADERS,
				}),
			)

			const register = await (
				await request.post(`${API}/registers`, {
					headers: JSON_HEADERS,
					data: {
						title: `Reveal register ${RUN}`,
						slug: `reveal-register-${RUN}`,
						schemas: [schema.id],
					},
				})
			).json()
			expect(register.id, 'the register is saved').toBeTruthy()
			cleanup.push(() =>
				request.delete(`${API}/registers/${register.id}`, {
					headers: JSON_HEADERS,
				}),
			)

			const objects = `${API}/objects/${register.slug}/${schema.slug}`
			const person = await (
				await request.post(objects, {
					headers: JSON_HEADERS,
					data: { naam: 'Sanne de Vries', bsn: '123456782' },
				})
			).json()
			expect(person.id, 'the person is saved').toBeTruthy()
			cleanup.unshift(() =>
				request.delete(`${objects}/${person.id}`, { headers: JSON_HEADERS }),
			)

			const reveals = async () =>
				(
					(
						await (
							await request.get(
								`${API}/audit-trails?action=property.revealed&_limit=200`,
								{ headers: JSON_HEADERS },
							)
						).json()
					).results as Array<{
						user: string
						objectUuid: string
						changed: { property?: string }
					}>
				).filter((row) => row.objectUuid === person.id)

			const colleagueRead = await readAs(
				baseURL as string,
				COLLEAGUE,
				`${objects}/${person.id}`,
			)
			expect(colleagueRead.status, 'the colleague reads the person').toBe(200)
			expect(
				colleagueRead.body.bsn,
				'outside the group the field is absent',
			).toBeUndefined()
			expect(
				await reveals(),
				'a read without the field leaves no reveal',
			).toHaveLength(0)

			const handlerRead = await readAs(
				baseURL as string,
				HANDLER,
				`${objects}/${person.id}`,
			)
			expect(handlerRead.status).toBe(200)
			expect(handlerRead.body.bsn, 'the handler sees the field').toBe(
				'123456782',
			)
			const recorded = await reveals()
			expect(recorded, 'one reveal for one read').toHaveLength(1)
			expect(recorded[0].user).toBe(HANDLER.id)
			expect(recorded[0].changed.property).toBe('bsn')

			await page.goto(AUDIT_PAGE, { waitUntil: 'domcontentloaded' })
			await expect(
				page.getByText('Record history', { exact: true }),
			).toBeVisible({ timeout: 60_000 })
			await page.locator('#actionSelect').click()
			await page.getByRole('option', { name: 'Reveal' }).click()
			await page.keyboard.press('Escape')

			const row = page.locator('tr', { hasText: HANDLER.id }).first()
			await expect(
				row,
				"the handler's reveal is listed under the Reveal filter",
			).toBeVisible({ timeout: 30_000 })
			await expect(
				page.locator('tbody tr', { hasText: COLLEAGUE.id }),
				'the colleague left no reveal',
			).toHaveCount(0)
		} finally {
			for (const step of cleanup.reverse()) {
				await step().catch(() => undefined)
			}
		}
	})
})

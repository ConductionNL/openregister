/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A declared handoff on the object page (semantic-object-handoff-engine 6.2,
 * the spec's @e2e flow).
 *
 * A request schema declares three handoffs: `request-to-case` (a provider
 * schema implements its kind), `to-missing` (hide mode, no provider) and
 * `to-later` (queue mode, no provider). The object page offers the first
 * with the provider's name, explains the queue-mode one and leaves the
 * hide-mode one out. Executing the first creates the case, links the two
 * objects both ways and sets the request's status. With the provider gone
 * the action disappears and direct execution answers the machine-readable
 * unavailable response, never a 5xx; queueing the third shows it waiting.
 *
 * SELF-CLEANING: the objects, registers and schemas are removed.
 *
 * @e2e semantic-object-handoff::successful-request-to-case-handoff
 * @e2e semantic-object-handoff::no-provider-installed-hide-mode
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const RUN = `e2e${Date.now().toString(36)}`
const CASE_KIND = 'https://openregister.app/ns#Case'
const PROVIDER_TITLE = `Handoff case ${RUN}`

test.use({ storageState: path.resolve(__dirname, '..', '.auth', 'admin.json') })

let admin: APIRequestContext
const ids = {
	providerSchema: 0,
	providerRegister: 0,
	sourceSchema: 0,
	sourceRegister: 0,
	source: '',
	target: '',
}

/**
 * The JSON body of a response that must succeed.
 *
 * @param response The response
 * @param what What was asked, for the failure message
 * @return The parsed body
 */
async function ok(
	response: Awaited<ReturnType<APIRequestContext['get']>>,
	what: string,
): Promise<any> {
	expect(
		response.ok(),
		`${what}: ${response.status()} ${await response.text()}`,
	).toBeTruthy()
	return response.json()
}

/**
 * Open the source object's page and its actions menu.
 *
 * @param page The page
 * @return Settles when the menu is open
 */
async function openActions(page: Page): Promise<void> {
	await page.goto(
		`/index.php/apps/openregister/objects/${ids.sourceRegister}/${ids.sourceSchema}/${ids.source}`,
		{ waitUntil: 'domcontentloaded' },
	)
	await expect(page.locator('.head h1')).toBeVisible({ timeout: 30_000 })
	await page.locator('.head').getByRole('button', { name: 'Actions' }).click()
}

test.describe('semantic object handoff: the action on the object page', () => {
	test.describe.configure({ mode: 'serial' })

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

		ids.providerSchema = (
			await ok(
				await admin.post(`${API}/schemas`, {
					data: {
						title: PROVIDER_TITLE,
						slug: `handoff-case-${RUN}`,
						properties: {
							onderwerp: { type: 'string' },
							omschrijving: { type: 'string' },
							kanaal: { type: 'string' },
							herkomst: { type: 'object' },
						},
						configuration: {
							implements: [CASE_KIND],
							handoffContract: {
								[CASE_KIND]: {
									title: 'onderwerp',
									summary: 'omschrijving',
									channel: 'kanaal',
									source: 'herkomst',
								},
							},
						},
					},
				}),
				'provider schema',
			)
		).id
		ids.providerRegister = (
			await ok(
				await admin.post(`${API}/registers`, {
					data: {
						title: `Handoff cases ${RUN}`,
						slug: `handoff-cases-${RUN}`,
					},
				}),
				'provider register',
			)
		).id
		await ok(
			await admin.patch(`${API}/registers/${ids.providerRegister}`, {
				data: { schemas: [ids.providerSchema] },
			}),
			'provider register schemas',
		)

		ids.sourceSchema = (
			await ok(
				await admin.post(`${API}/schemas`, {
					data: {
						title: `Handoff request ${RUN}`,
						slug: `handoff-request-${RUN}`,
						properties: {
							subject: { type: 'string' },
							details: { type: 'string' },
							channel: { type: 'string' },
							status: { type: 'string' },
						},
						configuration: {
							'x-openregister-handoff': [
								{
									id: 'request-to-case',
									targetSemanticType: CASE_KIND,
									trigger: 'manual',
									whenUnavailable: 'hide',
									mapping: {
										title: { from: 'subject' },
										summary: {
											template: '{{subject}}: {{details}}',
										},
										channel: { from: 'channel' },
										source: { provenance: true },
									},
									onSuccess: { set: { status: 'handed-off' } },
								},
								{
									id: 'to-missing',
									targetSemanticType: `https://example.org/ns/handoff-${RUN}#Missing`,
									trigger: 'manual',
									whenUnavailable: 'hide',
									mapping: { title: { from: 'subject' } },
								},
								{
									id: 'to-later',
									targetSemanticType: `https://example.org/ns/handoff-${RUN}#Later`,
									trigger: 'manual',
									whenUnavailable: 'queue',
									mapping: { title: { from: 'subject' } },
								},
							],
						},
					},
				}),
				'source schema',
			)
		).id
		ids.sourceRegister = (
			await ok(
				await admin.post(`${API}/registers`, {
					data: {
						title: `Handoff requests ${RUN}`,
						slug: `handoff-requests-${RUN}`,
					},
				}),
				'source register',
			)
		).id
		await ok(
			await admin.patch(`${API}/registers/${ids.sourceRegister}`, {
				data: { schemas: [ids.sourceSchema] },
			}),
			'source register schemas',
		)

		const source = await ok(
			await admin.post(
				`${API}/objects/${ids.sourceRegister}/${ids.sourceSchema}`,
				{
					data: {
						subject: `Losse stoeptegel ${RUN}`,
						details: 'Voor de bakker',
						channel: 'web',
						status: 'new',
					},
				},
			),
			'source object',
		)
		ids.source = source['@self']?.id ?? source.id ?? source.uuid
	})

	test.afterAll(async () => {
		if (ids.target === '' && ids.source !== '') {
			// A run cut off after the handoff: find the case through the request's relation.
			const source = await (
				await admin.get(
					`${API}/objects/${ids.sourceRegister}/${ids.sourceSchema}/${ids.source}`,
				)
			)
				.json()
				.catch(() => ({}))
			ids.target =
				source?.['@self']?.relations?.[
					'handoff:request-to-case:handed-off-to'
				] ?? ''
		}
		if (ids.target !== '') {
			await admin.delete(
				`${API}/objects/${ids.providerRegister}/${ids.providerSchema}/${ids.target}`,
			)
		}
		if (ids.source !== '') {
			await admin.delete(
				`${API}/objects/${ids.sourceRegister}/${ids.sourceSchema}/${ids.source}`,
			)
		}
		for (const register of [ids.sourceRegister, ids.providerRegister]) {
			if (register) {
				await admin.delete(`${API}/registers/${register}`)
			}
		}
		for (const schema of [ids.sourceSchema, ids.providerSchema]) {
			if (schema) {
				await admin.delete(`${API}/schemas/${schema}`)
			}
		}
		await admin.dispose()
	})

	test('offers the handoff with its provider and explains the queue-mode one', async ({
		page,
	}) => {
		await openActions(page)

		await expect(
			page.getByTestId('object-handoff-request-to-case'),
		).toContainText(`Hand over to ${PROVIDER_TITLE}`)
		await expect(page.getByTestId('object-handoff-to-later')).toContainText(
			'Queue for an app that can receive Later',
		)
		await expect(page.getByTestId('object-handoff-to-missing')).toHaveCount(0)
	})

	test('executes it and links both objects with the request status updated', async ({
		page,
	}) => {
		await openActions(page)
		await page.getByTestId('object-handoff-request-to-case').click()
		await expect(
			page.getByText(`Handed over to ${PROVIDER_TITLE}.`, { exact: true }),
		).toBeVisible()

		const source = await ok(
			await admin.get(
				`${API}/objects/${ids.sourceRegister}/${ids.sourceSchema}/${ids.source}`,
			),
			'source after handoff',
		)
		expect(source.status).toBe('handed-off')
		ids.target =
			source['@self'].relations['handoff:request-to-case:handed-off-to']
		expect(ids.target).toBeTruthy()

		const target = await ok(
			await admin.get(
				`${API}/objects/${ids.providerRegister}/${ids.providerSchema}/${ids.target}`,
			),
			'target',
		)
		expect(
			target['@self'].relations['handoff:request-to-case:originated-from'],
		).toBe(source['@self'].uuid ?? ids.source)
		expect(target.onderwerp).toBe(`Losse stoeptegel ${RUN}`)

		// An audit entry on both objects records the handoff.
		for (const [register, schema, id] of [
			[ids.sourceRegister, ids.sourceSchema, ids.source],
			[ids.providerRegister, ids.providerSchema, ids.target],
		]) {
			const trail = await ok(
				await admin.get(
					`${API}/objects/${register}/${schema}/${id}/audit-trails?_limit=100`,
				),
				`audit trail of ${id}`,
			)
			const actions = (
				(trail.results ?? trail) as Array<Record<string, any>>
			).map((row) => row.action)
			expect(actions, `no handoff audit row on ${id}`).toContain(
				'handoff.executed',
			)
		}
	})

	test('without a provider the action is gone and execution answers unavailable', async ({
		page,
	}) => {
		// The provider stops implementing the kind: what a disabled provider app does to the resolver.
		await ok(
			await admin.patch(`${API}/schemas/${ids.providerSchema}`, {
				data: { configuration: {} },
			}),
			'provider schema without the kind',
		)

		const direct = await admin.post(
			`${API}/objects/${ids.sourceRegister}/${ids.sourceSchema}/${ids.source}/handoffs/request-to-case`,
		)
		expect(direct.status()).toBe(409)
		expect((await direct.json()).error).toBe('handoff-provider-unavailable')

		await openActions(page)
		await expect(page.getByTestId('object-handoff-to-later')).toBeVisible()
		await expect(page.getByTestId('object-handoff-request-to-case')).toHaveCount(
			0,
		)
	})

	test('queues the queue-mode handoff and shows it waiting', async ({ page }) => {
		await openActions(page)
		await page.getByTestId('object-handoff-to-later').click()
		await expect(
			page.getByText(
				'Queued until an app that can receive Later is installed.',
				{ exact: true },
			),
		).toBeVisible()

		await page.locator('.head').getByRole('button', { name: 'Actions' }).click()
		const waiting = page.getByTestId('object-handoff-to-later')
		await expect(waiting).toContainText(
			'Waiting for an app that can receive Later',
		)
		await expect(waiting).toHaveClass(/action--disabled/)
		await expect(waiting.locator('button')).toBeDisabled()
	})
})

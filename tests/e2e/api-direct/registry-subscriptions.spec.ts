import type { APIRequestContext } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A REGISTRY OBJECT IS SUBSCRIBED, UPDATED BY ITS REGISTRY, AND KEEPS ITS
 * OWN PROPERTIES.
 *
 * Scenario anchors, in the portable `<spec>::<slug>` form so they still resolve
 * once the change's specs are archived into `openspec/specs/`:
 *
 * @e2e registry-subscriptions::requesting-a-subscription-dispatches-the-event
 * @e2e registry-subscriptions::a-brp-move-updates-the-address-and-nothing-else
 * @e2e registry-subscriptions::an-update-to-a-local-property-is-refused
 *
 * A `person` schema declares `x-openregister-registry` (registry `brp`,
 * identity `bsn`, owned `address` and `name`). A person is subscribed through
 * the object endpoint, the connector (here the admin account, standing in for
 * the connector's app-password account, design D-3) confirms and posts a move,
 * and the address changes with an audit row naming `registry:brp`. An update
 * touching the local `notes` property is 422 and writes nothing. The
 * `_registry[state]` lens is read back on the live database, which the unit
 * tests on the query parser cannot do.
 *
 * HERMETIC AND SELF-CLEANING: a run-unique registry id and BSN, so a re-run or
 * another person object on the instance never matches this run's update.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'

/** A short unique suffix so a re-run against the same instance never collides. */
const RUN = Math.random().toString(36).slice(2, 10)

const API = '/index.php/apps/openregister/api'
const REGISTRY = `brp${RUN}`
const BSN = `9${Date.now().toString().slice(-8)}`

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

test.describe('registry subscriptions on a person', () => {
	let admin: APIRequestContext
	let registerId = ''
	let schemaId = ''
	let personUuid = ''

	const objectPath = (): string =>
		`${API}/objects/${registerId}/${schemaId}/${personUuid}`
	const updates = (): string => `${API}/registry/${REGISTRY}/updates`

	async function created(
		path: string,
		data: Record<string, unknown>,
	): Promise<Record<string, any>> {
		const res = await admin.post(path, { data })
		expect(
			res.ok(),
			`create at ${path} failed: ${await res.text()}`,
		).toBeTruthy()

		return res.json()
	}

	async function person(): Promise<Record<string, any>> {
		const res = await admin.get(objectPath())
		expect(res.status(), await res.text()).toBe(200)

		return res.json()
	}

	test.beforeAll(async () => {
		admin = await contextFor(ADMIN, ADMIN_PASS)

		schemaId = String(
			(
				await created(`${API}/schemas`, {
					title: `e2e registry person ${RUN}`,
					description: 'e2e',
					properties: {
						bsn: { type: 'string', maxLength: 9 },
						name: { type: 'string', maxLength: 128 },
						address: { type: 'string', maxLength: 255 },
						notes: { type: 'string', maxLength: 255 },
					},
					configuration: {
						'x-openregister-registry': {
							registry: REGISTRY,
							identity: 'bsn',
							owned: ['address', 'name'],
						},
					},
				})
			).id,
		)

		registerId = String(
			(
				await created(`${API}/registers`, {
					title: `e2e registry persons ${RUN}`,
					description: 'e2e',
				})
			).id,
		)
		const attach = await admin.put(`${API}/registers/${registerId}`, {
			data: {
				title: `e2e registry persons ${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(
			attach.ok(),
			`register update failed: ${await attach.text()}`,
		).toBeTruthy()

		personUuid = String(
			(
				await created(`${API}/objects/${registerId}/${schemaId}`, {
					bsn: BSN,
					name: 'Fenna Wouters',
					address: 'Lindelaan 4, Zuiddrecht',
					notes: 'Belt liever na vijven',
				})
			)['@self'].id,
		)
	})

	test.afterAll(async () => {
		if (personUuid !== '') {
			await admin.delete(objectPath()).catch(() => {})
			await admin
				.delete(`${API}/deleted/${personUuid}?force=true`)
				.catch(() => {})
		}
		if (schemaId !== '') {
			await admin.delete(`${API}/schemas/${schemaId}`).catch(() => {})
		}
		if (registerId !== '') {
			await admin.delete(`${API}/registers/${registerId}`).catch(() => {})
		}
		await admin?.dispose()
	})

	test('a new person has no subscription, and requesting one makes it requested', async () => {
		expect((await person())['@self'].registry?.state ?? 'none').toBe('none')

		const requested = await admin.post(`${objectPath()}/registry-subscription`, {
			data: {},
		})
		expect(requested.status(), await requested.text()).toBe(200)
		expect(await requested.json()).toEqual(
			expect.objectContaining({ registry: REGISTRY, state: 'requested' }),
		)

		expect((await person())['@self'].registry).toEqual(
			expect.objectContaining({ registry: REGISTRY, state: 'requested' }),
		)
	})

	test('the connector confirms, and the subscription is active', async () => {
		const confirmed = await admin.post(updates(), {
			data: { identity: BSN, properties: {}, subscriptionState: 'active' },
		})
		expect(confirmed.status(), await confirmed.text()).toBe(200)
		expect((await confirmed.json()).matched).toBe(1)

		expect((await person())['@self'].registry.state).toBe('active')
	})

	test('a move from the registry changes the address and nothing else, audited as the registry', async () => {
		const moved = await admin.post(updates(), {
			data: {
				identity: BSN,
				properties: { address: 'Kerkstraat 12, Zuiddrecht' },
				eventReference: `brp-event-${RUN}`,
			},
		})
		expect(moved.status(), await moved.text()).toBe(200)
		expect((await moved.json()).applied).toEqual([personUuid])

		const after = await person()
		expect(after.address).toBe('Kerkstraat 12, Zuiddrecht')
		expect(after.name).toBe('Fenna Wouters')
		expect(after.notes).toBe('Belt liever na vijven')
		expect(after.bsn).toBe(BSN)
		expect(after['@self'].registry).toEqual(
			expect.objectContaining({
				state: 'active',
				lastUpdateSource: `brp-event-${RUN}`,
				lastUpdate: expect.any(String),
			}),
		)

		const trail = await admin.get(`${objectPath()}/audit-trails`)
		expect(trail.status(), await trail.text()).toBe(200)
		const rows = ((await trail.json()).results ?? []) as Array<
			Record<string, any>
		>
		const registryRow = rows.find((r) => r.action === 'registry.update')
		expect(
			registryRow,
			`an audit row for the registry update, got ${rows.map((r) => r.action).join(', ')}`,
		).toBeTruthy()
		expect(registryRow?.user).toBe(`registry:${REGISTRY}`)
	})

	test('an update touching a local property is refused with 422 and writes nothing', async () => {
		const refused = await admin.post(updates(), {
			data: {
				identity: BSN,
				properties: { notes: 'Overschreven door het register' },
				eventReference: `brp-event-${RUN}-2`,
			},
		})
		expect(refused.status(), await refused.text()).toBe(422)
		expect(await refused.text()).toContain('notes')

		const after = await person()
		expect(after.notes).toBe('Belt liever na vijven')
		expect(after['@self'].registry.lastUpdateSource).toBe(`brp-event-${RUN}`)
	})

	test('the registry state lens finds the active person on the live database', async () => {
		const active = await admin.get(
			`${API}/objects/${registerId}/${schemaId}?_registry[state]=active`,
		)
		expect(active.status(), await active.text()).toBe(200)
		expect(
			((await active.json()).results as Array<Record<string, any>>).map(
				(o) => o['@self'].id,
			),
		).toEqual([personUuid])

		const none = await admin.get(
			`${API}/objects/${registerId}/${schemaId}?_registry[state]=none`,
		)
		expect(none.status(), await none.text()).toBe(200)
		expect((await none.json()).results).toEqual([])
	})

	test('ending the subscription marks it ended, and the registry no longer reaches the person', async () => {
		const ended = await admin.delete(`${objectPath()}/registry-subscription`)
		expect(ended.status(), await ended.text()).toBe(200)
		expect((await ended.json()).state).toBe('ended')

		const ignored = await admin.post(updates(), {
			data: { identity: BSN, properties: { address: 'Elders 1' } },
		})
		expect(ignored.status(), await ignored.text()).toBe(404)
		expect((await person()).address).toBe('Kerkstraat 12, Zuiddrecht')
	})
})

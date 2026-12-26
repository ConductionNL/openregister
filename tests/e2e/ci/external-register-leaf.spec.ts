/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * external-register-view-leaf 3.1: a stubbed BAG source answers through an
 * integriq source, and the leaf endpoint reads one address from it.
 *
 * The spec starts its own stub on 127.0.0.1 (the Nextcloud under test must
 * reach it, as in CI and the lane stack), creates an integriq `source` object
 * pointing at it, and names that source in the seeded `bag-adres` schema. The
 * schema's config is restored afterwards. Needs integriq installed (the
 * router reads sources from its register); skipped otherwise.
 *
 * The widget half runs on the reference app petstore (coordinator decision
 * 6 Dec 2026: leaf surfaces are verified on petstore): its order page places
 * the `external-register` leaf keyed by the order's `deliveryAddressId`. An
 * order with that BAG key shows the stub's address in the card, with when and
 * from which source it was fetched; an order without one shows no card.
 * Skipped without petstore's placement. The card's other states are covered
 * by its jest specs.
 *
 * @spec openspec/changes/external-register-view-leaf/specs/object-source-providers/spec.md
 * @e2e openspec/specs/object-source-providers/spec.md#scenario-a-case-shows-its-bag-address
 */

import type { APIRequestContext } from '@playwright/test'
import type { Server } from 'node:http'
import type { AddressInfo } from 'node:net'

import { seedFirstVisitOverlaysSeen } from '@conduction/nextcloud-vue/testing/playwright'
import { expect, request as pwRequest, test } from '@playwright/test'
import { createServer } from 'node:http'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const KEY = '0363200000218908'

let api: APIRequestContext
let stub: Server
let stubHits = 0
let schemaId = ''
let originalConfiguration: Record<string, unknown> | null = null
let sourceId = ''
let integriqInstalled = false
let orderPagePlaced = false
const orders: string[] = []
const RUN = `${Date.now()}`.slice(-6)

test.describe('external register leaf', () => {
	test.beforeAll(async () => {
		api = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})

		const registers = await api.get(`${API}/registers?_limit=500`)
		const slugs = ((await registers.json()).results ?? []).map(
			(r: { slug?: string }) => r.slug,
		)
		integriqInstalled = slugs.includes('integriq')
		if (!integriqInstalled) {
			return
		}

		stub = createServer((req, res) => {
			const path = (req.url ?? '').split('?')[0]
			if (path === `/adressen/${KEY}`) {
				stubHits++
				res.writeHead(200, { 'Content-Type': 'application/json' })
				res.end(
					JSON.stringify({
						nummeraanduidingIdentificatie: KEY,
						openbareRuimteNaam: 'Stationsplein',
						huisnummer: 1,
						postcode: '1234AB',
						woonplaatsNaam: 'Zuiddrecht',
					}),
				)
				return
			}
			res.writeHead(404)
			res.end()
		})
		await new Promise<void>((resolve) =>
			stub.listen(0, '127.0.0.1', () => resolve()),
		)
		const port = (stub.address() as AddressInfo).port

		const source = await api.post(`${API}/objects/integriq/source`, {
			data: {
				name: `BAG stub ${port}`,
				location: `http://127.0.0.1:${port}`,
				isEnabled: true,
				type: 'api',
			},
		})
		expect(source.ok(), await source.text()).toBeTruthy()
		sourceId = (await source.json()).id

		const schemas = await api.get(`${API}/schemas?_limit=500`)
		const bag = ((await schemas.json()).results ?? []).find(
			(s: { slug?: string }) => s.slug === 'bag-adres',
		)
		expect(bag, 'the seeded bag-adres schema is missing').toBeTruthy()
		schemaId = String(bag.id)
		originalConfiguration = bag.configuration ?? null

		const objectSource = structuredClone(
			bag.configuration['x-openregister-object-source'],
		)
		objectSource.config.source = sourceId
		const patched = await api.patch(`${API}/schemas/${schemaId}`, {
			data: {
				configuration: {
					...bag.configuration,
					'x-openregister-object-source': objectSource,
				},
			},
		})
		expect(patched.ok(), await patched.text()).toBeTruthy()

		const manifest = await api.get(`${API}/manifest/petstore`)
		const pages = manifest.ok() ? ((await manifest.json()).pages ?? []) : []
		orderPagePlaced = pages.some(
			(page: {
				id?: string
				config?: { widgets?: Array<{ integrationId?: string }> }
			}) =>
				page.id === 'OrderDetail'
				&& (page.config?.widgets ?? []).some(
					(widget) => widget.integrationId === 'external-register',
				),
		)
	})

	test.afterAll(async () => {
		for (const id of orders) {
			await api
				.delete(`${API}/objects/petstore/order/${id}`)
				.catch(() => undefined)
		}
		if (schemaId !== '' && originalConfiguration !== null) {
			await api
				.patch(`${API}/schemas/${schemaId}`, {
					data: { configuration: originalConfiguration },
				})
				.catch(() => undefined)
		}
		if (sourceId !== '') {
			await api
				.delete(`${API}/objects/integriq/source/${sourceId}`)
				.catch(() => undefined)
		}
		if (stub) {
			await new Promise<void>((resolve) => stub.close(() => resolve()))
		}
		await api.dispose()
	})

	test('an address is read live from the configured source', async () => {
		test.skip(
			!integriqInstalled,
			'integriq is not installed in this instance; sources live in its register',
		)

		const response = await api.get(
			`${API}/external-register/external-registers/bag-adres/${KEY}?refresh=1`,
		)
		expect(response.status()).toBe(200)
		const body = await response.json()
		expect(body.state).toBe('ok')
		expect(body.source).toBe(sourceId)
		expect(body.record).toMatchObject({
			nummeraanduidingIdentificatie: KEY,
			postcode: '1234AB',
			woonplaatsNaam: 'Zuiddrecht',
		})
		expect(typeof body.fetchedAt).toBe('string')
		expect(stubHits, 'the stub BAG source was called').toBeGreaterThan(0)
	})

	test('the order page shows the delivery address from the source', async ({
		browser,
	}) => {
		test.skip(
			!integriqInstalled,
			'integriq is not installed in this instance; sources live in its register',
		)
		test.skip(
			!orderPagePlaced,
			'petstore does not place the external-register leaf on its order page',
		)
		test.setTimeout(120_000)

		const create = async (data: Record<string, unknown>): Promise<string> => {
			const response = await api.post(`${API}/objects/petstore/order`, {
				data: { administrationId: `ER ${RUN}`, ...data },
			})
			expect(response.ok(), await response.text()).toBeTruthy()
			const id = (await response.json()).id
			orders.push(id)
			return id
		}
		const withAddress = await create({
			orderNumber: `ER-${RUN}-1`,
			deliveryAddressId: KEY,
		})
		const withoutAddress = await create({ orderNumber: `ER-${RUN}-2` })

		const context = await browser.newContext({
			baseURL: BASE,
			storageState: { cookies: [], origins: [] },
			viewport: { width: 1440, height: 900 },
		})
		await seedFirstVisitOverlaysSeen(context, ['petstore', 'openregister'])
		const page = await context.newPage()
		await page.goto('/index.php/login')
		// A session may already be open (the overlay seed signs in on some
		// instances); log in only when the form is shown.
		if (
			await page
				.locator('#user')
				.isVisible({ timeout: 5_000 })
				.catch(() => false)
		) {
			await page.fill('#user', ADMIN)
			await page.fill('#password', ADMIN_PASS)
			await page.click('button[type=submit]')
			await page.waitForURL((url) => !url.pathname.includes('/login'))
		}

		const hits = stubHits
		await page.goto(`/index.php/apps/petstore/orders/${withAddress}`)
		const card = page.getByTestId('external-register-card')
		await expect(card).toBeVisible({ timeout: 30_000 })
		const fields = card.getByTestId('external-register-fields')
		await expect(fields).toContainText('Stationsplein')
		await expect(fields).toContainText('1234AB')
		await expect(fields).toContainText('Zuiddrecht')
		await expect(card.getByTestId('external-register-message')).toHaveCount(0)
		await expect(card.getByTestId('external-register-fetched')).toContainText(
			sourceId,
		)

		const refreshed = page.waitForResponse(
			(r) =>
				r
					.url()
					.includes(
						`/external-register/external-registers/bag-adres/${KEY}`,
					) && r.url().includes('refresh=1'),
		)
		await card.getByTestId('external-register-refresh').click()
		expect((await refreshed).status()).toBe(200)
		expect(stubHits, 'refresh reads the source again').toBeGreaterThan(hits)

		await page.goto(`/index.php/apps/petstore/orders/${withoutAddress}`)
		await expect(page.getByText(`ER-${RUN}-2`).first()).toBeVisible({
			timeout: 30_000,
		})
		await expect(
			page.getByTestId('external-register-card'),
			'an order without a BAG key shows no card',
		).toHaveCount(0)
		await context.close()
	})

	test('a source that stops answering is an outage, not an empty register', async () => {
		test.skip(
			!integriqInstalled,
			'integriq is not installed in this instance; sources live in its register',
		)

		await new Promise<void>((resolve) => stub.close(() => resolve()))
		const response = await api.get(
			`${API}/external-register/external-registers/bag-adres/${KEY}?refresh=1`,
		)
		expect(response.status()).toBe(200)
		const body = await response.json()
		expect(body.state).not.toBe('ok')
		expect(body.state).not.toBe('not-found')
		expect(body.record ?? null).toBeNull()
	})
})

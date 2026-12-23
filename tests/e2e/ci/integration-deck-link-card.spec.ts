/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * LINK AN EXISTING DECK CARD TO A RECORD (integration-deck).
 *
 * A Deck board with a stack "In Progress" holding one card is made over
 * Deck's own API. On a record's Integrations tab, the Deck tab's "Link
 * existing card" walks board, stack and card and links it: the card then
 * shows in the tab under its stack, the record's deck read lists the link,
 * and the card itself is unchanged in Deck.
 *
 * Needs the Deck app (tests/e2e/ci/seed.sh installs it).
 *
 * SELF-CLEANING: the board, object, register and schema are removed.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const DECK = '/index.php/apps/deck/api/v1.0'
const RUN = Math.random().toString(36).slice(2, 10)

let api: APIRequestContext
let registerId = ''
let registerSlug = ''
let schemaId = ''
let schemaSlug = ''
let uuid = ''
let boardId = 0
let stackId = 0
let cardId = 0
const BOARD = `Wijkzaken ${RUN}`
const STACK = 'In Progress'
const CARD = `Lantaarnpaal ${RUN}`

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

test.describe.configure({ mode: 'serial' })
test.setTimeout(90_000)

test.describe('link an existing Deck card to a record', () => {
	test.beforeAll(async () => {
		api = await pwRequest.newContext({
			baseURL: BASE,
			storageState: { cookies: [], origins: [] },
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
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
			'the Deck app must be enabled (tests/e2e/ci/seed.sh)',
		).toContain('deck')

		const board = await api.post(`${DECK}/boards`, {
			data: { title: BOARD, color: '0082c9' },
		})
		expect(board.ok(), `board create: ${board.status()}`).toBeTruthy()
		boardId = (await board.json()).id
		const stack = await api.post(`${DECK}/boards/${boardId}/stacks`, {
			data: { title: STACK, order: 1 },
		})
		expect(stack.ok(), `stack create: ${stack.status()}`).toBeTruthy()
		stackId = (await stack.json()).id
		const card = await api.post(
			`${DECK}/boards/${boardId}/stacks/${stackId}/cards`,
			{ data: { title: CARD, type: 'plain', order: 0 } },
		)
		expect(card.ok(), `card create: ${card.status()}`).toBeTruthy()
		cardId = (await card.json()).id

		const schema = await api.post(`${API}/schemas`, {
			data: {
				title: `Melding ${RUN}`,
				slug: `melding-deck-${RUN}`,
				properties: { titel: { type: 'string' } },
			},
		})
		expect(schema.ok(), `schema create: ${schema.status()}`).toBeTruthy()
		const schemaBody = await schema.json()
		schemaId = String(schemaBody.id)
		schemaSlug = schemaBody.slug

		const register = await api.post(`${API}/registers`, {
			data: {
				title: `Deck ${RUN}`,
				slug: `deck-${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.ok(), `register create: ${register.status()}`).toBeTruthy()
		const registerBody = await register.json()
		registerId = String(registerBody.id)
		registerSlug = registerBody.slug

		const object = await api.post(
			`${API}/objects/${registerSlug}/${schemaSlug}`,
			{ data: { titel: 'Lantaarnpaal kapot' } },
		)
		expect(object.ok(), `object create: ${object.status()}`).toBeTruthy()
		const body = await object.json()
		uuid = body.id ?? body['@self']?.id
	})

	test.afterAll(async () => {
		if (uuid) {
			await api
				.delete(`${API}/objects/${registerSlug}/${schemaSlug}/${uuid}`)
				.catch(() => {})
		}
		if (registerId) {
			await api.delete(`${API}/registers/${registerId}`).catch(() => {})
		}
		if (schemaId) {
			await api.delete(`${API}/schemas/${schemaId}`).catch(() => {})
		}
		if (boardId) {
			await api.delete(`${DECK}/boards/${boardId}`).catch(() => {})
		}
		await api?.dispose()
	})

	/**
	 * @e2e integration-deck::link-existing-card
	 */
	test('a card picked by board, stack and card is linked and shows under its stack', async ({
		page,
	}) => {
		await page.goto(
			`/index.php/apps/openregister/objects/${registerSlug}/${schemaSlug}/${uuid}`,
			{ waitUntil: 'domcontentloaded' },
		)
		const integrations = page.getByRole('tab', {
			name: 'Integrations',
			exact: true,
		})
		await expect(
			integrations,
			'no Integrations tab on the object detail page',
		).toBeVisible({ timeout: 30_000 })
		await expect(async () => {
			await clearDialogs(page)
			await integrations.click()
			await expect(integrations).toHaveAttribute('aria-selected', 'true', {
				timeout: 2_000,
			})
			await expect(
				page.getByTestId('cn-integration-widget-tab-deck'),
			).toBeVisible({ timeout: 5_000 })
		}).toPass({ timeout: 40_000 })
		await page.getByTestId('cn-integration-widget-tab-deck').click()

		const tab = page.locator('.cn-deck-tab')
		await expect(tab.getByText('No cards linked yet')).toBeVisible({
			timeout: 20_000,
		})

		await tab.getByRole('button', { name: 'Link existing card' }).click()
		const picker = page.getByRole('dialog', {
			name: 'Link an existing Deck card',
		})
		await expect(picker).toBeVisible()
		await picker.getByRole('button', { name: BOARD }).click()
		await picker.getByRole('button', { name: STACK }).click()
		await picker.getByRole('button', { name: CARD }).click()
		const linked = page.waitForResponse(
			(r) =>
				r.request().method() === 'POST'
				&& new URL(r.url()).pathname.endsWith(`/${uuid}/deck`),
		)
		await picker.getByRole('button', { name: 'Link card' }).click()
		expect((await linked).ok(), 'the link POST was refused').toBeTruthy()
		await expect(picker).toBeHidden()

		// The card is in the tab, in the column of the stack it sits on in Deck.
		const column = tab.locator('.cn-deck-tab__column', {
			has: page.locator('.cn-deck-tab__column-title', { hasText: STACK }),
		})
		await expect(
			column.locator('.cn-deck-tab__card-title', { hasText: CARD }),
		).toBeVisible()
		await expect(column.locator('.cn-deck-tab__column-count')).toHaveText('1')

		// The link is stored: the record's deck read lists the card after a fresh read.
		const read = await api.get(
			`${API}/objects/${registerSlug}/${schemaSlug}/${uuid}/deck`,
		)
		expect(read.ok()).toBeTruthy()
		expect(JSON.stringify(await read.json())).toContain(String(cardId))

		// And Deck still has the card as it was, on the same stack.
		const card = await api.get(
			`${DECK}/boards/${boardId}/stacks/${stackId}/cards/${cardId}`,
		)
		expect(card.ok()).toBeTruthy()
		const cardBody = await card.json()
		expect(cardBody.title).toBe(CARD)
		expect(cardBody.stackId).toBe(stackId)
	})
})

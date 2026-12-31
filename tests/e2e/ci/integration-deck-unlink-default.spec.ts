/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * UNLINK A DECK CARD, AND THE STICKY DEFAULT BOARD AND STACK (integration-deck).
 *
 * A Deck board "Wijkzaken <run>" with two stacks ("Nieuw", "In Progress") is
 * made over Deck's own API, next to a second board so the default is not
 * simply the first one in the list. Two records of one schema.
 *
 * - Unlink: a card linked to record A shows in its Deck tab; "Unlink card"
 *   in the card's menu removes it from the tab and from the record's deck
 *   read, and Deck still has the card, unchanged, on the same stack.
 * - Sticky default: a card created on record A on Wijkzaken / In Progress
 *   makes the create form on record B open with that board and stack
 *   already chosen; creating from there puts the card on that stack.
 *
 * Needs the Deck app (tests/e2e/ci/seed.sh installs it).
 *
 * SELF-CLEANING: the boards, objects, register and schema are removed.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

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
const uuids: string[] = []
const boardIds: number[] = []
let boardId = 0
let firstStackId = 0
let stackId = 0
let cardId = 0
const BOARD = `Wijkzaken ${RUN}`
const OTHER_BOARD = `Andere ${RUN}`
const FIRST_STACK = 'Nieuw'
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

/** Open a record's Integrations > Deck tab and return the tab. */
async function openDeckTab(page: Page, uuid: string): Promise<Locator> {
	await page.goto(
		`/index.php/apps/openregister/objects/${registerSlug}/${schemaSlug}/${uuid}`,
		{ waitUntil: 'domcontentloaded' },
	)
	const integrations = page.getByRole('tab', { name: 'Integrations', exact: true })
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
		await expect(page.getByTestId('cn-integration-widget-tab-deck')).toBeVisible(
			{ timeout: 5_000 },
		)
	}).toPass({ timeout: 40_000 })
	await page.getByTestId('cn-integration-widget-tab-deck').click()
	return page.locator('.cn-deck-tab')
}

async function deckRead(uuid: string): Promise<string> {
	const read = await api.get(
		`${API}/objects/${registerSlug}/${schemaSlug}/${uuid}/deck`,
	)
	expect(read.ok(), `deck read: ${read.status()}`).toBeTruthy()
	return JSON.stringify(await read.json())
}

test.describe.configure({ mode: 'serial' })
test.setTimeout(90_000)

test.describe('unlink a Deck card, and the sticky default board and stack', () => {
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

		for (const title of [OTHER_BOARD, BOARD]) {
			const board = await api.post(`${DECK}/boards`, {
				data: { title, color: '0082c9' },
			})
			expect(board.ok(), `board create: ${board.status()}`).toBeTruthy()
			boardIds.push((await board.json()).id)
		}
		boardId = boardIds[1]
		const first = await api.post(`${DECK}/boards/${boardId}/stacks`, {
			data: { title: FIRST_STACK, order: 0 },
		})
		expect(first.ok(), `stack create: ${first.status()}`).toBeTruthy()
		firstStackId = (await first.json()).id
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
				slug: `melding-deckdef-${RUN}`,
				properties: { titel: { type: 'string' } },
			},
		})
		expect(schema.ok(), `schema create: ${schema.status()}`).toBeTruthy()
		const schemaBody = await schema.json()
		schemaId = String(schemaBody.id)
		schemaSlug = schemaBody.slug

		const register = await api.post(`${API}/registers`, {
			data: {
				title: `Deck default ${RUN}`,
				slug: `deckdef-${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.ok(), `register create: ${register.status()}`).toBeTruthy()
		const registerBody = await register.json()
		registerId = String(registerBody.id)
		registerSlug = registerBody.slug

		for (const titel of ['Lantaarnpaal kapot', 'Stoeptegel los']) {
			const object = await api.post(
				`${API}/objects/${registerSlug}/${schemaSlug}`,
				{ data: { titel } },
			)
			expect(object.ok(), `object create: ${object.status()}`).toBeTruthy()
			const body = await object.json()
			uuids.push(body.id ?? body['@self']?.id)
		}
	})

	test.afterAll(async () => {
		for (const uuid of uuids) {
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
		for (const id of boardIds) {
			await api.delete(`${DECK}/boards/${id}`).catch(() => {})
		}
		await api?.dispose()
	})

	/**
	 * @e2e integration-deck::unlink-preserves-the-card-in-deck
	 */
	test('unlinking a card removes it from the record and leaves it in Deck', async ({
		page,
	}) => {
		const linked = await api.post(
			`${API}/objects/${registerSlug}/${schemaSlug}/${uuids[0]}/deck`,
			{ data: { cardId } },
		)
		expect(linked.ok(), `link: ${linked.status()}`).toBeTruthy()
		expect(await deckRead(uuids[0])).toContain(String(cardId))

		const tab = await openDeckTab(page, uuids[0])
		const card = tab.locator('.cn-deck-tab__card', {
			has: page.locator('.cn-deck-tab__card-title', { hasText: CARD }),
		})
		await expect(card).toBeVisible({ timeout: 20_000 })

		// The card's only action, so NcActions draws it inline as an icon button.
		const unlinked = page.waitForResponse(
			(r) =>
				r.request().method() === 'DELETE'
				&& new URL(r.url()).pathname.endsWith(`/${uuids[0]}/deck/${cardId}`),
		)
		await card.getByRole('button', { name: 'Unlink card' }).click()
		expect((await unlinked).ok(), 'the unlink DELETE was refused').toBeTruthy()

		// Gone from the tab, and from the record's link read.
		await expect(tab.getByText('No cards linked yet')).toBeVisible()
		await expect(
			tab.locator('.cn-deck-tab__card-title', { hasText: CARD }),
		).toHaveCount(0)
		expect(await deckRead(uuids[0])).not.toContain(`"cardId":${cardId}`)

		// Deck still has the card as it was, on the same stack.
		const deckCard = await api.get(
			`${DECK}/boards/${boardId}/stacks/${stackId}/cards/${cardId}`,
		)
		expect(
			deckCard.ok(),
			`Deck lost the card: ${deckCard.status()}`,
		).toBeTruthy()
		const body = await deckCard.json()
		expect(body.title).toBe(CARD)
		expect(body.stackId).toBe(stackId)
		expect(body.archived ?? false).toBe(false)
		expect(body.deletedAt ?? 0).toBe(0)
	})

	/**
	 * @e2e integration-deck::create-new-card-uses-sticky-default
	 */
	test('the create form on another record of the schema opens on the last board and stack', async ({
		page,
	}) => {
		// GIVEN a card was created on Wijkzaken / In Progress for this schema.
		const created = await api.post(
			`${API}/objects/${registerSlug}/${schemaSlug}/${uuids[0]}/deck/new`,
			{
				data: { boardId, stackId, title: `Eerste ${RUN}` },
			},
		)
		expect(created.ok(), `create on record A: ${created.status()}`).toBeTruthy()

		// WHEN the user opens the create form on record B.
		const tab = await openDeckTab(page, uuids[1])
		await expect(tab.getByText('No cards linked yet')).toBeVisible({
			timeout: 20_000,
		})
		await tab.getByRole('button', { name: 'Create new card' }).click()
		const dialog = page.getByTestId('cn-deck-card-create')
		await expect(dialog).toBeVisible()

		// THEN board and stack are already chosen.
		const selects = dialog.locator('.v-select')
		await expect(selects.nth(0).locator('.vs__selected')).toHaveText(BOARD, {
			timeout: 15_000,
		})
		await expect(selects.nth(1).locator('.vs__selected')).toHaveText(STACK)
		await expect(selects.nth(1).locator('.vs__selected')).not.toHaveText(
			FIRST_STACK,
		)

		// Creating from there puts the card on that stack without touching the selects.
		const title = `Tweede ${RUN}`
		await dialog.getByLabel('Title').fill(title)
		const made = page.waitForResponse(
			(r) =>
				r.request().method() === 'POST'
				&& new URL(r.url()).pathname.endsWith(`/${uuids[1]}/deck/new`),
		)
		await page.getByRole('button', { name: 'Create card' }).click()
		expect((await made).ok(), 'the create POST was refused').toBeTruthy()
		const column = tab.locator('.cn-deck-tab__column', {
			has: page.locator('.cn-deck-tab__column-title', { hasText: STACK }),
		})
		await expect(
			column.locator('.cn-deck-tab__card-title', { hasText: title }),
		).toBeVisible()

		const cards = await api.get(`${DECK}/boards/${boardId}/stacks/${stackId}`)
		expect(cards.ok()).toBeTruthy()
		expect(JSON.stringify(await cards.json())).toContain(title)
		const first = await api.get(
			`${DECK}/boards/${boardId}/stacks/${firstStackId}`,
		)
		expect(JSON.stringify(await first.json())).not.toContain(title)
	})
})

/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * THE CHAT TAB ON A RECORD (integration-talk, Tab).
 *
 * A record's Integrations widget has a Chat tab (CnTalkTab) that lists the NC
 * Talk conversations linked to the record. Both scenarios with a screen are
 * driven through the browser against a real Talk:
 *   - a record with no conversation shows the empty state, and its "Create new
 *     room" call to action starts a conversation in Talk and links it;
 *   - a record with earlier conversations lists the most recent one first:
 *     the conversation linked last is the first row, with the last chat
 *     message posted in Talk as its preview, and opens the conversation in
 *     Talk (the scenario's compose box is not built, so not tagged).
 *
 * Needs the Talk app (spreed; tests/e2e/ci/seed.sh installs it).
 *
 * SELF-CLEANING: the object, register, schema and the Talk rooms are removed.
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const API = '/index.php/apps/openregister/api'
const TALK = '/ocs/v2.php/apps/spreed/api'
const RUN = Math.random().toString(36).slice(2, 10)

const CREATED_ROOM = `Overleg kademuur ${RUN}`
const OLDER_ROOM = `Intake brug ${RUN}`
const RECENT_ROOM = `Schouw sluis ${RUN}`
const RECENT_MESSAGE = `De schouw is verplaatst naar donderdag ${RUN}`

let api: APIRequestContext
let registerId = ''
let registerSlug = ''
let schemaId = ''
let schemaSlug = ''
const roomTokens: string[] = []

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

/** Create one record of the test schema; return its uuid. */
async function createRecord(title: string): Promise<string> {
	const object = await api.post(`${API}/objects/${registerSlug}/${schemaSlug}`, {
		data: { titel: title },
	})
	expect(object.ok(), `object create: ${object.status()}`).toBeTruthy()
	const body = await object.json()
	return body.id ?? body['@self']?.id
}

/** Open the record, its Integrations tab and the Chat tab in it; return the Chat panel. */
async function openChat(page: Page, uuid: string): Promise<Locator> {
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
		await page
			.getByTestId('cn-integration-widget-tab-talk')
			.click({ timeout: 5_000 })
		await expect(
			page.locator('.cn-integration-widget__panel .cn-talk-tab'),
		).toBeVisible({ timeout: 5_000 })
	}).toPass({ timeout: 40_000 })
	const panel = page.locator('.cn-integration-widget__panel .cn-talk-tab')
	await expect(panel.locator('.icon-loading, .loading-icon')).toHaveCount(0, {
		timeout: 15_000,
	})
	return panel
}

/** The conversation rows of the Chat panel, top to bottom. */
function rows(panel: Locator): Locator {
	return panel.locator('.cn-talk-tab__list .cn-talk-tab__row')
}

/** A group conversation made in Talk the way the Talk app does it; returns its token. */
async function talkRoom(name: string): Promise<string> {
	const response = await api.post(`${TALK}/v4/room?format=json`, {
		data: { roomType: 2, roomName: name },
	})
	expect(response.ok(), `Talk room create: ${response.status()}`).toBeTruthy()
	const token = String((await response.json()).ocs.data.token)
	roomTokens.push(token)
	return token
}

/** The conversations the record has linked, read from OpenRegister. */
async function linkedRooms(
	uuid: string,
): Promise<Array<{ token: string; name: string }>> {
	const response = await api.get(
		`${API}/objects/${registerSlug}/${schemaSlug}/${uuid}/talk`,
	)
	expect(response.ok(), `talk links: ${response.status()}`).toBeTruthy()
	const body = await response.json()
	return (body.results ?? []).map(
		(row: { roomToken: unknown; roomName: unknown }) => ({
			token: String(row.roomToken),
			name: String(row.roomName),
		}),
	)
}

test.describe.configure({ mode: 'serial' })
test.setTimeout(90_000)

test.describe('the Chat tab on a record', () => {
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
		expect(enabled, 'the Talk app (spreed) must be enabled').toContain('spreed')

		const schema = await api.post(`${API}/schemas`, {
			data: {
				title: `Kunstwerk ${RUN}`,
				slug: `kunstwerk-talk-${RUN}`,
				properties: { titel: { type: 'string' } },
			},
		})
		expect(schema.ok(), `schema create: ${schema.status()}`).toBeTruthy()
		const schemaBody = await schema.json()
		schemaId = String(schemaBody.id)
		schemaSlug = schemaBody.slug

		const register = await api.post(`${API}/registers`, {
			data: {
				title: `Talk ${RUN}`,
				slug: `talk-${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.ok(), `register create: ${register.status()}`).toBeTruthy()
		const registerBody = await register.json()
		registerId = String(registerBody.id)
		registerSlug = registerBody.slug
	})

	test.afterAll(async () => {
		for (const token of roomTokens) {
			await api.delete(`${TALK}/v4/room/${token}`).catch(() => {})
		}
		if (registerId) {
			const objects = await api
				.get(`${API}/objects/${registerSlug}/${schemaSlug}?_limit=50`)
				.catch(() => null)
			const list = objects?.ok() ? ((await objects.json()).results ?? []) : []
			for (const object of list) {
				const id = object.id ?? object['@self']?.id
				await api
					.delete(`${API}/objects/${registerSlug}/${schemaSlug}/${id}`)
					.catch(() => {})
			}
			await api.delete(`${API}/registers/${registerId}`).catch(() => {})
		}
		if (schemaId) {
			await api.delete(`${API}/schemas/${schemaId}`).catch(() => {})
		}
		await api?.dispose()
	})

	/**
	 * @e2e integration-talk::object-without-conversation-shows-empty-state
	 */
	test('a record without a conversation shows the empty state, and its call to action starts one in Talk', async ({
		page,
	}) => {
		const uuid = await createRecord('Kademuur Oude Haven')
		let panel = await openChat(page, uuid)

		await expect(panel.locator('.cn-talk-tab__empty')).toBeVisible()
		await expect(panel.locator('.cn-talk-tab__empty')).toContainText(
			'No conversations linked yet',
		)
		await expect(
			panel
				.locator('.cn-talk-tab__empty')
				.getByRole('link', { name: 'Open Talk' }),
		).toHaveAttribute('href', '/index.php/apps/spreed')
		await expect(rows(panel)).toHaveCount(0)

		// The call to action: start a conversation for this record.
		await panel.getByRole('button', { name: 'Create new room' }).click()
		const dialog = page
			.getByRole('dialog')
			.filter({ has: page.getByLabel('Room name') })
		await expect(dialog).toBeVisible()
		await dialog.getByLabel('Room name').fill(CREATED_ROOM)
		await dialog.getByRole('button', { name: 'Create room' }).click()
		await expect(dialog).toBeHidden({ timeout: 15_000 })

		await expect(rows(panel)).toHaveCount(1, { timeout: 15_000 })
		await expect(rows(panel).first()).toContainText(CREATED_ROOM)
		await expect(panel.locator('.cn-talk-tab__empty')).toHaveCount(0)

		// The conversation really exists in Talk, and the record links it.
		const links = await linkedRooms(uuid)
		expect(links.map((row) => row.name)).toEqual([CREATED_ROOM])
		const token = links[0].token
		roomTokens.push(token)
		const inTalk = await api.get(`${TALK}/v4/room/${token}?format=json`)
		expect(inTalk.status(), 'the conversation exists in Talk').toBe(200)
		// Talk names it after the record (OpenRegister's marker, which the tab strips).
		expect((await inTalk.json()).ocs.data.displayName).toBe(
			`${CREATED_ROOM} [or:${uuid}]`,
		)
		await expect(rows(panel).first()).not.toContainText('[or:')

		// It survives a reload.
		panel = await openChat(page, uuid)
		await expect(rows(panel)).toHaveCount(1, { timeout: 15_000 })
		await expect(rows(panel).first()).toContainText(CREATED_ROOM)
	})

	/*
	 * Not tagged for integration-talk::object-with-prior-conversation-opens-to-chat
	 * on purpose: that scenario's AND (a compose box in the tab) is not built,
	 * CnTalkTab is a conversation list. This test holds the half that is: the
	 * most recent conversation comes first, with its last message.
	 */
	test('a record with earlier conversations opens on the most recent one, with its last message', async ({
		page,
	}) => {
		const uuid = await createRecord('Sluis Noord')
		const older = await talkRoom(OLDER_ROOM)
		const recent = await talkRoom(RECENT_ROOM)

		const message = await api.post(`${TALK}/v1/chat/${recent}?format=json`, {
			data: { message: RECENT_MESSAGE },
		})
		expect(message.ok(), `chat message: ${message.status()}`).toBeTruthy()

		// The older conversation is linked first, the recent one a moment later.
		const linkOlder = await api.post(
			`${API}/objects/${registerSlug}/${schemaSlug}/${uuid}/talk`,
			{ data: { roomToken: older } },
		)
		expect(linkOlder.ok(), `link older: ${linkOlder.status()}`).toBeTruthy()
		await new Promise((resolve) => setTimeout(resolve, 1_500))
		const linkRecent = await api.post(
			`${API}/objects/${registerSlug}/${schemaSlug}/${uuid}/talk`,
			{ data: { roomToken: recent } },
		)
		expect(linkRecent.ok(), `link recent: ${linkRecent.status()}`).toBeTruthy()

		const panel = await openChat(page, uuid)
		await expect(rows(panel)).toHaveCount(2, { timeout: 15_000 })
		await expect(panel.locator('.cn-talk-tab__empty')).toHaveCount(0)

		// The most recent conversation is the one the tab opens on: first, with
		// the last message posted in Talk as its preview.
		const first = rows(panel).first()
		await expect(first).toContainText(RECENT_ROOM)
		await expect(first.locator('.cn-talk-tab__preview')).toHaveText(
			RECENT_MESSAGE,
			{ timeout: 15_000 },
		)
		await expect(first.locator('a').first()).toHaveAttribute(
			'href',
			`/index.php/call/${recent}`,
		)
		await expect(rows(panel).nth(1)).toContainText(OLDER_ROOM)
		await expect(
			rows(panel).nth(1).locator('.cn-talk-tab__preview'),
		).not.toHaveText(RECENT_MESSAGE)
	})
})

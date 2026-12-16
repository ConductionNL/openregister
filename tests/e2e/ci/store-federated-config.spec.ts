/**
 * The Marketplace of an app that declares store types offers those types and
 * renders a configuration-set card with its type and publisher.
 *
 * OpenRegister's own Store page declares `openregister.configset` and
 * `openregister.flows` in its manifest. The engine's answer is real; one
 * configuration-set card is added to it, because a fresh instance has no
 * registry connected and so no remote cards to show.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/store-over-federated-config/tasks.md
 */

import { expect, test } from '@playwright/test'
import * as path from 'path'

const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const STORE = '/index.php/apps/openregister/store'

const CONFIG_SET_CARD = {
	slug: 'gemeente-basisset',
	title: 'Gemeente basisset',
	description: "Registers, schema's en flows voor een gemeente die begint.",
	type: 'openregister.configset',
	typeName: 'Configuratieset',
	kind: 'openregister.configset',
	publisher: 'Gemeente Zuiddrecht',
	version: '1.0.0',
}

test.describe('store over federated configuration', () => {
	test.use({ storageState: STORAGE_STATE })
	test.setTimeout(90_000)

	test('a store declaring types renders a configuration-set card', async ({
		page,
	}) => {
		let served: { outcome?: string; kinds?: string[] } = {}
		await page.route('**/apps/openregister/api/store/items**', async (route) => {
			const response = await route.fetch()
			expect(
				response.status(),
				'the engine store plane answers for OpenRegister itself',
			).toBe(200)
			served = await response.json()
			await route.fulfill({
				response,
				json: {
					...served,
					cards: [
						CONFIG_SET_CARD,
						...((served as { cards?: object[] }).cards ?? []),
					],
				},
			})
		})

		const itemsAnswered = page.waitForResponse(
			(response) =>
				response.url().includes('/apps/openregister/api/store/items'),
			{ timeout: 30_000 },
		)
		await page.goto(STORE, { waitUntil: 'domcontentloaded' })
		await itemsAnswered
		const store = page.getByTestId('store-page')
		await expect(store).toBeVisible({ timeout: 30_000 })

		expect(served.outcome).toBe('ok')
		expect(served.kinds, 'the declared types are offered').toEqual(
			expect.arrayContaining(['openregister.configset', 'openregister.flows']),
		)

		const results = store.getByTestId('store-results')
		const card = results
			.locator('li, article')
			.filter({ hasText: CONFIG_SET_CARD.title })
			.first()
		await expect(card).toBeVisible()
		await expect(card).toContainText(CONFIG_SET_CARD.typeName)
		await expect(card).toContainText(CONFIG_SET_CARD.publisher)

		// The type chip reads the type's name from the cards, not its raw id.
		await expect(
			store.getByText(CONFIG_SET_CARD.typeName, { exact: true }).first(),
		).toBeVisible()

		await page.unrouteAll({ behavior: 'ignoreErrors' })
	})
})

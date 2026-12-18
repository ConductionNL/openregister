import type { Locator, Page } from '@playwright/test'
import type { SeededRegister, SeededSchema } from '../_fixtures.ts'

/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Action menus mounted on demand (openspec/specs/admin-list-views/spec.md):
 * a register card's schema rows and header, and a table row of the Audit
 * trails list, draw a stand-in "Actions" trigger until they are pointed at,
 * focused or activated. Each test asserts the stand-in first (so the "after"
 * state is a change the test caused, not what the page drew anyway), then
 * drives the pointer, the keyboard focus or a direct activation, and asserts
 * the menu, its open state and where focus went.
 *
 * "Activated directly" means without the pointer or focus arriving first
 * (assistive technology, a scripted click), so those tests call the
 * element's own `click()` rather than Playwright's pointer-moving click,
 * which would hover the card first and test the pointer path again.
 *
 * Seeds one register with three schemas, and one object so the audit trail
 * has a row; everything is removed in afterAll.
 */
import { expect, test } from '@playwright/test'
import * as path from 'path'
import {
	createObject,
	createRegister,
	createSchema,
	deleteRegister,
	deleteSchema,
	linkSchemaToRegister,
	makeRunId,
} from '../_fixtures.ts'

const STORAGE_STATE = path.resolve(__dirname, '../.auth/admin.json')
const APP = '/index.php/apps/openregister'
const RUN_ID = makeRunId()

let register: SeededRegister
const schemas: SeededSchema[] = []

/**
 * Open a card list page and hand back the card with this exact title. The
 * lists page client-side and their order differs per list (registers newest
 * last, schemas by title), so step through the pages with Next until the
 * card is there. Navigation only; nothing is asserted conditionally.
 *
 * @param page The page.
 * @param route The list route.
 * @param title The card title.
 */
async function cardOn(page: Page, route: string, title: string): Promise<Locator> {
	await page.goto(`${APP}${route}`, { waitUntil: 'domcontentloaded' })
	await expect(page.locator('.registerSchemaCard').first()).toBeVisible({
		timeout: 30_000,
	})
	const card = page.locator('.registerSchemaCard', {
		has: page.locator('.cardTitleText', { hasText: new RegExp(`^${title}$`) }),
	})
	const next = page.getByRole('button', { name: /^Next$/ }).first()
	for (let step = 0; step < 20 && (await card.count()) === 0; step++) {
		if ((await next.count()) === 0 || !(await next.isEnabled())) {
			break
		}
		await next.click()
		await page.waitForTimeout(300)
	}
	await expect(card).toBeVisible({ timeout: 30_000 })
	// Park the pointer off every card so nothing was pointed at yet.
	await page.mouse.move(0, 0)
	return card
}

/**
 * The seeded register's card on the Registers page.
 *
 * @param page The page.
 */
async function registerCard(page: Page): Promise<Locator> {
	return cardOn(page, '/registers', register.title)
}

/**
 * The first seeded schema's card on the Schemas page.
 *
 * @param page The page.
 */
async function schemaCard(page: Page): Promise<Locator> {
	return cardOn(page, '/schemas', schemas[0].title)
}

/**
 * Open the Audit trails list and hand back its first row's action cell.
 *
 * @param page The page.
 */
async function firstAuditRow(page: Page): Promise<Locator> {
	await page.goto(`${APP}/audit-trails`, { waitUntil: 'domcontentloaded' })
	// Pinned by position, not by "has a stand-in": once the stand-in is
	// replaced a stand-in filter would re-resolve to the NEXT row.
	const row = page.locator('tbody tr').first()
	await expect(row.locator('.actionMenuStandIn')).toBeVisible({ timeout: 30_000 })
	await page.mouse.move(0, 0)
	return row
}

/** Whether keyboard focus sits inside this element. */
async function holdsFocus(locator: Locator): Promise<boolean> {
	return locator.evaluate((el) => el.contains(document.activeElement))
}

test.describe('admin list views — action menus mount on demand', () => {
	test.use({ storageState: STORAGE_STATE })

	test.beforeAll(async ({ request }) => {
		register = await createRegister(request, RUN_ID, 'menus', {
			title: `E2E menus ${RUN_ID}`,
		})
		for (const suffix of ['menus-a', 'menus-b', 'menus-c']) {
			schemas.push(
				await createSchema(request, RUN_ID, suffix, undefined, {
					title: `E2E ${suffix} ${RUN_ID}`,
				}),
			)
		}
		await linkSchemaToRegister(
			request,
			register,
			schemas.map((s) => s.id),
		)
		await createObject(request, register.id, schemas[0].id, {
			title: 'Audit me',
			count: 1,
		})
	})

	test.afterAll(async ({ request }) => {
		for (const schema of schemas) {
			await deleteSchema(request, schema.id)
		}
		if (register) {
			await deleteRegister(request, register.id)
		}
	})

	/**
	 * @e2e admin-list-views::the-registers-page-renders-its-cards
	 * @e2e admin-list-views::a-user-points-at-a-register-card-and-its-schema-rows-get-menus
	 * @e2e admin-list-views::a-user-points-at-a-card-and-its-header-gets-a-menu
	 */
	test('pointing at a register card mounts the header and every schema row menu, closed', async ({
		page,
	}) => {
		const card = await registerCard(page)

		// Before: three row stand-ins and a header stand-in, no menu.
		await expect(card.locator('.rowActionsTrigger')).toHaveCount(3)
		await expect(card.locator('.rowActionsTrigger').first()).toHaveAttribute(
			'aria-haspopup',
			'menu',
		)
		await expect(card.locator('.headerActionsStandIn')).toHaveCount(1)
		await expect(card.locator('.action-item')).toHaveCount(0)

		await card.locator('.cardTitleText').hover()

		// After: the stand-ins are gone, each of the three rows and the header
		// carry a real menu trigger, and none of them is open.
		await expect(card.locator('.rowActionsTrigger')).toHaveCount(0)
		await expect(card.locator('.headerActionsStandIn')).toHaveCount(0)
		await expect(card.locator('[data-schema-row] .action-item')).toHaveCount(3)
		await expect(card.locator('.cardHeaderTitleRow .action-item')).toHaveCount(1)
		await expect(page.getByRole('menu')).toHaveCount(0)
	})

	/**
	 * @e2e admin-list-views::a-row-trigger-is-activated-directly
	 */
	test('activating a schema row stand-in directly opens that row menu with focus in it', async ({
		page,
	}) => {
		const card = await registerCard(page)
		const second = card.locator('[data-schema-row]').nth(1)
		await expect(second.locator('.rowActionsTrigger')).toBeVisible()

		await second
			.locator('.rowActionsTrigger')
			.evaluate((el: HTMLElement) => el.click())

		const menu = page.getByRole('menu')
		await expect(menu).toHaveCount(1)
		await expect(menu).toBeVisible()
		// It is THIS row's menu that opened: its own trigger says so.
		await expect(
			second.locator('[aria-haspopup="menu"]').first(),
		).toHaveAttribute('aria-expanded', 'true')
		await expect(
			card
				.locator('[data-schema-row]')
				.nth(0)
				.locator('[aria-expanded="true"]'),
		).toHaveCount(0)
		// Focus went to the row's trigger or into its open menu.
		await expect
			.poll(async () => (await holdsFocus(second)) || (await holdsFocus(menu)))
			.toBe(true)
	})

	/**
	 * @e2e admin-list-views::a-keyboard-user-tabs-into-a-card
	 */
	test('focus on a schema card header stand-in moves to the real header trigger', async ({
		page,
	}) => {
		const card = await schemaCard(page)
		const standIn = card.locator('.headerActionsStandIn button')
		await expect(standIn).toHaveAttribute('aria-haspopup', 'menu')
		await expect(card.locator('.cardHeaderTitleRow .action-item')).toHaveCount(0)

		await standIn.focus()

		const header = card.locator('.cardHeaderTitleRow')
		await expect(card.locator('.headerActionsStandIn')).toHaveCount(0)
		await expect(header.locator('.action-item')).toHaveCount(1)
		await expect
			.poll(() => holdsFocus(header.locator('.action-item')))
			.toBe(true)
		// Focus alone mounts the menu, it does not open it.
		await expect(page.getByRole('menu')).toHaveCount(0)
	})

	/**
	 * @e2e admin-list-views::the-header-stand-in-is-activated-directly
	 */
	test('activating a card header stand-in directly opens the header menu with focus in it', async ({
		page,
	}) => {
		const card = await schemaCard(page)
		await expect(card.locator('.cardHeaderTitleRow .action-item')).toHaveCount(0)

		await card
			.locator('.headerActionsStandIn button')
			.evaluate((el: HTMLElement) => el.click())

		const menu = page.getByRole('menu')
		await expect(menu).toBeVisible()
		// The header menu, recognisable by its Edit entry.
		await expect(
			menu.getByRole('menuitem', { name: /Edit/i }).first(),
		).toBeVisible()
		const header = card.locator('.cardHeaderTitleRow')
		await expect
			.poll(async () => (await holdsFocus(header)) || (await holdsFocus(menu)))
			.toBe(true)
	})

	/**
	 * @e2e admin-list-views::a-user-points-at-a-rows-actions
	 */
	test('pointing at an audit row stand-in mounts its menu, closed', async ({
		page,
	}) => {
		const row = await firstAuditRow(page)
		const standIn = row.locator('.actionMenuStandIn')
		await expect(standIn).toHaveAttribute('aria-haspopup', 'menu')
		await expect(row.locator('.action-item')).toHaveCount(0)

		await standIn.hover()

		await expect(row.locator('.actionMenuStandIn')).toHaveCount(0)
		await expect(row.locator('.action-item')).toHaveCount(1)
		await expect(page.getByRole('menu')).toHaveCount(0)
	})

	/**
	 * @e2e admin-list-views::a-keyboard-user-tabs-onto-a-rows-actions
	 */
	test('focus on an audit row stand-in moves to the real menu trigger', async ({
		page,
	}) => {
		const row = await firstAuditRow(page)
		await expect(row.locator('.action-item')).toHaveCount(0)

		await row.locator('.actionMenuStandIn').focus()

		await expect(row.locator('.actionMenuStandIn')).toHaveCount(0)
		await expect.poll(() => holdsFocus(row.locator('.action-item'))).toBe(true)
		await expect(page.getByRole('menu')).toHaveCount(0)
	})

	/**
	 * @e2e admin-list-views::the-stand-in-is-activated-directly
	 */
	test('activating an audit row stand-in directly opens its menu with focus in it', async ({
		page,
	}) => {
		const row = await firstAuditRow(page)
		await expect(row.locator('.action-item')).toHaveCount(0)

		await row
			.locator('.actionMenuStandIn')
			.evaluate((el: HTMLElement) => el.click())

		const menu = page.getByRole('menu')
		await expect(menu).toBeVisible()
		await expect(row.locator('[aria-expanded="true"]')).toHaveCount(1)
		await expect
			.poll(async () => (await holdsFocus(row)) || (await holdsFocus(menu)))
			.toBe(true)
	})

	/**
	 * @e2e admin-list-views::the-registers-page-renders-its-cards
	 */
	test('a register card with three schemas renders one header stand-in, three row triggers and no action menu', async ({
		page,
	}) => {
		const card = await registerCard(page)

		// The card is rendered and not yet pointed at: no menu is mounted, the
		// header has its one stand-in and each of the three schema rows a trigger.
		await expect(card.locator('.action-item')).toHaveCount(0)
		await expect(page.getByRole('menu')).toHaveCount(0)
		const headerStandIn = card.locator('.headerActionsStandIn button')
		await expect(headerStandIn).toHaveCount(1)
		await expect(headerStandIn).toHaveText(/^\s*Actions\s*$/)
		await expect(headerStandIn).toHaveAttribute('aria-haspopup', 'menu')
		await expect(card.locator('[data-schema-row]')).toHaveCount(3)
		await expect(card.locator('.rowActionsTrigger')).toHaveCount(3)
	})

	/**
	 * @e2e admin-list-views::the-schemas-page-renders-its-cards
	 */
	test('a schema card renders with no action menu and one header stand-in labelled Actions', async ({
		page,
	}) => {
		const card = await schemaCard(page)

		await expect(card.locator('.action-item')).toHaveCount(0)
		await expect(page.getByRole('menu')).toHaveCount(0)
		const standIn = card.locator('.headerActionsStandIn button')
		await expect(standIn).toHaveCount(1)
		await expect(standIn).toHaveText(/^\s*Actions\s*$/)
		await expect(standIn).toHaveAttribute('aria-haspopup', 'menu')
	})

	/**
	 * @e2e admin-list-views::the-audit-trails-list-renders-its-rows
	 */
	test('every audit trail row renders one stand-in labelled Actions and no action menu', async ({
		page,
	}) => {
		await firstAuditRow(page)
		const rows = page.locator('tbody tr')
		const count = await rows.count()
		expect(count).toBeGreaterThan(0)

		await expect(page.locator('tbody .action-item')).toHaveCount(0)
		await expect(page.locator('tbody .actionMenuStandIn')).toHaveCount(count)
		for (let i = 0; i < count; i++) {
			const standIn = rows.nth(i).locator('.actionMenuStandIn')
			await expect(standIn).toHaveCount(1)
			await expect(standIn).toHaveAttribute('aria-label', 'Actions')
		}
	})
})

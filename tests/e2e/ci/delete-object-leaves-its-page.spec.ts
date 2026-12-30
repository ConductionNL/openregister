/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Deleting the object whose page is open leaves that page (openregister#774).
 *
 * A register, a schema and two objects are seeded through the API. The test
 * opens the first object's page, deletes it through the page's Actions menu
 * and the confirmation dialog, and reads the outcome off the address bar and
 * the screen: the page no longer names the deleted object and the address is
 * the objects list. The second test is the AND clause: on the first object's
 * page, deleting ANOTHER object from the list beside it leaves the route (and
 * the open object) where they are.
 *
 * @e2e entity-management-modals::deleting-the-object-whose-page-is-open-leaves-that-page
 */

import type { SeededObject, SeededTarget } from '../_fixtures.ts'

import { expect, test } from '@playwright/test'
import * as fs from 'fs'
import * as path from 'path'
import {
	createObject,
	getObject,
	makeRunId,
	seedRegisterWithSchema,
	teardownTarget,
} from '../_fixtures.ts'

const STORAGE_STATE = path.resolve(__dirname, '../.auth/admin.json')

test.use(fs.existsSync(STORAGE_STATE) ? { storageState: STORAGE_STATE } : {})

const APP = '/index.php/apps/openregister'
const RUN = makeRunId()

let target: SeededTarget
let doomed: SeededObject

test.beforeAll(async ({ request }) => {
	target = await seedRegisterWithSchema(request, RUN)
	doomed = await createObject(request, target.register.id, target.schema.id, {
		title: `Leave me ${RUN}`,
		count: 1,
	})
})

test.afterAll(async ({ request }) => {
	if (target) await teardownTarget(request, target)
})

test.describe('entity-management-modals: deleting the open object leaves its page', () => {
	// @e2e entity-management-modals::deleting-the-object-whose-page-is-open-leaves-that-page
	test('the delete dialog on an object page replaces the route with the objects list', async ({
		page,
		request,
	}) => {
		test.setTimeout(120_000)
		const detailPath = `/objects/${target.register.id}/${target.schema.id}/${doomed.id}`

		await page.goto(`${APP}${detailPath}`, { waitUntil: 'domcontentloaded' })
		const heading = page.locator('.detailContainer h1')
		await expect(
			heading,
			'the object page is open on the seeded object',
		).toHaveText(doomed.id, { timeout: 60_000 })
		expect(page.url(), 'GIVEN the address names the object').toContain(
			detailPath,
		)

		await page
			.locator('.detailContainer .head')
			.getByRole('button', { name: 'Actions' })
			.click()
		await page.getByRole('menuitem', { name: 'Delete' }).click()

		const dialog = page.getByRole('dialog')
		await expect(dialog, 'the confirmation names the object').toContainText(
			'Do you want to permanently delete',
		)
		await dialog.getByRole('button', { name: 'Delete' }).click()

		// THEN the route is replaced with /objects: the address no longer names the deleted object.
		await expect
			.poll(() => new URL(page.url()).pathname, { timeout: 30_000 })
			.toBe(`${APP}/objects`)
		expect(
			page.url(),
			'the address no longer names the deleted object',
		).not.toContain(doomed.id)
		// ...and the page no longer shows it (objectItem cleared, so no detail heading).
		await expect(page.locator('.detailContainer h1')).toHaveCount(0, {
			timeout: 15_000,
		})

		// The route was REPLACED, not pushed: Back does not return to the dead page.
		await page.goBack({ waitUntil: 'domcontentloaded' }).catch(() => undefined)
		expect(page.url(), 'Back does not reopen the deleted object').not.toContain(
			doomed.id,
		)

		// The delete really happened server-side.
		const after = await getObject(
			request,
			target.register.id,
			target.schema.id,
			doomed.id,
		)
		expect(after.status, 'the object is gone').not.toBe(200)
	})

	// @e2e entity-management-modals::deleting-the-object-whose-page-is-open-leaves-that-page
	test('deleting another object from the list beside an open object leaves the route as it is', async ({
		page,
		request,
	}) => {
		test.setTimeout(120_000)
		const anchor = await createObject(
			request,
			target.register.id,
			target.schema.id,
			{ title: `Stay here ${RUN}`, count: 2 },
		)
		const other = await createObject(
			request,
			target.register.id,
			target.schema.id,
			{ title: `Delete me ${RUN}`, count: 3 },
		)
		const anchorPath = `${APP}/objects/${target.register.id}/${target.schema.id}/${anchor.id}`

		await page.goto(anchorPath, { waitUntil: 'domcontentloaded' })
		await expect(
			page.locator('.detailContainer h1'),
			'the anchor object is open',
		).toHaveText(anchor.id, { timeout: 60_000 })

		// The list beside the page names each object by its id.
		const item = page.locator('li', { hasText: other.id }).first()
		await expect(item, 'the list shows the other object').toBeVisible({
			timeout: 60_000,
		})
		await item.getByRole('button', { name: 'Actions' }).click()
		await page.getByRole('menuitem', { name: 'Delete' }).click()
		const dialog = page.getByRole('dialog')
		await expect(dialog, 'the dialog asks about the other object').toBeVisible()
		await dialog.getByRole('button', { name: 'Delete' }).click()
		await expect(dialog, 'the dialog reports the delete').toContainText(
			'successfully deleted',
			{ timeout: 30_000 },
		)

		const after = await getObject(
			request,
			target.register.id,
			target.schema.id,
			other.id,
		)
		expect(after.status, 'the other object is gone').not.toBe(200)
		expect(
			new URL(page.url()).pathname,
			'AND the route still names the open object',
		).toBe(anchorPath)
	})
})

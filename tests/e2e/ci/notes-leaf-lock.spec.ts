import type { APIRequestContext } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A NOTE WRITTEN WITH A HEADING, LOCKED FROM THE NOTES TAB.
 *
 * notes-leaf-rich-text-lock-export task 4.2: the author writes a note with a
 * heading, locks it from the notes tab of the record, and then reads the
 * heading rendered as a heading, the lock line, and no edit, delete or lock
 * action on that note any more. The note is written over the API (the
 * composer is not what this proves); the lock is clicked in the browser, so
 * the action the notes tab offers is the one under test, and the lock is read
 * back from the API afterwards.
 *
 * The record is opened on the object detail page, whose object sidebar
 * (`cn-object-sidebar`) has the Notes tab (`CnNotesTab`).
 *
 * HERMETIC: it creates its own schema, register and record and removes them.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import * as path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')

const API = '/index.php/apps/openregister/api'
const RUN = Math.random().toString(36).slice(2, 10)

/** An API context signed in as one user, without the browser's session cookie. */
async function contextFor(
	user: string,
	password: string,
): Promise<APIRequestContext> {
	return pwRequest.newContext({
		baseURL: BASE,
		storageState: { cookies: [], origins: [] },
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${user}:${password}`).toString('base64')}`,
			'OCS-APIRequest': 'true',
			Accept: 'application/json',
		},
	})
}

test.describe('a note can be locked from the notes tab', () => {
	test.use({ storageState: STORAGE_STATE })

	let admin: APIRequestContext
	let registerId: string
	let schemaId: string
	let uuid: string
	let noteId: string

	const notesOf = (): string =>
		`${API}/objects/${registerId}/${schemaId}/${uuid}/notes`

	test.beforeAll(async () => {
		admin = await contextFor(ADMIN, ADMIN_PASS)

		const schema = await admin.post(`${API}/schemas`, {
			data: {
				title: `Note lock ${RUN}`,
				slug: `notelock${RUN}`,
				properties: { titel: { type: 'string' } },
			},
		})
		expect(schema.ok(), await schema.text()).toBe(true)
		schemaId = String((await schema.json()).id)

		const register = await admin.post(`${API}/registers`, {
			data: {
				title: `Note lock ${RUN}`,
				slug: `notelockregister${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.ok(), await register.text()).toBe(true)
		registerId = String((await register.json()).id)

		const record = await admin.post(`${API}/objects/${registerId}/${schemaId}`, {
			data: { titel: 'Bezwaar parkeervergunning' },
		})
		expect(record.status(), await record.text()).toBe(201)
		uuid = (await record.json())['@self'].id

		const note = await admin.post(notesOf(), {
			data: {
				message: `# Besluit ${RUN}\n\nHet bezwaar is **gegrond** verklaard.`,
			},
		})
		expect(note.ok(), await note.text()).toBe(true)
		noteId = String((await note.json()).id)
	})

	test.afterAll(async () => {
		if (uuid !== undefined) {
			await admin.delete(`${API}/objects/${registerId}/${schemaId}/${uuid}`)
			await admin.delete(`${API}/deleted/${uuid}?force=true`)
		}
		if (registerId !== undefined) {
			await admin.delete(`${API}/registers/${registerId}`)
		}
		if (schemaId !== undefined) {
			await admin.delete(`${API}/schemas/${schemaId}`)
		}
		await admin.dispose()
	})

	test('the author locks a note with a heading and its edit control is gone', async ({
		page,
	}) => {
		// History-mode route (createWebHistory in src/main.js): no `#`.
		await page.goto(
			`/index.php/apps/openregister/objects/${registerId}/${schemaId}/${uuid}`,
			{ waitUntil: 'domcontentloaded' },
		)

		// The leaf tabs live in the object sidebar of the detail page
		// (`cn-object-sidebar`), which starts closed.
		const openSidebar = page.getByRole('button', { name: /^(Open sidebar|Zijbalk openen)/ })
		await expect(openSidebar).toBeVisible({ timeout: 30_000 })
		await openSidebar.click()

		const notesTab = page
			.getByTestId('cn-object-sidebar')
			.getByRole('tab', { name: /^(Notes|Notities)/ })
			.first()
		await expect(notesTab).toBeVisible({ timeout: 30_000 })
		await notesTab.click()

		const heading = page.getByRole('heading', { name: `Besluit ${RUN}` })
		await expect(
			heading,
			'the Markdown heading renders as a heading',
		).toBeVisible({ timeout: 15_000 })

		const row = page.locator('li').filter({ has: heading }).first()
		await row
			.getByRole('button', { name: /actions|acties/i })
			.first()
			.click()
		await expect(
			page.getByTestId('cn-note-edit-action'),
			'an open note offers edit',
		).toBeVisible()
		await page.getByTestId('cn-note-lock-action').click()

		await expect(
			row.getByTestId('cn-note-locked'),
			'the lock line shows on the note',
		).toBeVisible()
		await expect(row.getByTestId('cn-note-locked')).toContainText(
			/Locked|Vergrendeld/,
		)

		const stored = await admin.get(notesOf())
		expect(stored.ok(), await stored.text()).toBe(true)
		const locked = (
			(await stored.json()).results as Array<Record<string, unknown>>
		).find((entry) => String(entry.id) === noteId)
		expect(locked?.locked, 'the API reads the note as locked').toBe(true)

		await page.keyboard.press('Escape')
		const menu = row.getByRole('button', { name: /actions|acties/i })
		if ((await menu.count()) > 0) {
			await menu.first().click()
		}
		await expect(
			page.getByTestId('cn-note-edit-action'),
			'a locked note offers no edit',
		).toHaveCount(0)
		await expect(
			page.getByTestId('cn-note-delete-action'),
			'a locked note offers no delete',
		).toHaveCount(0)
		await expect(
			page.getByTestId('cn-note-lock-action'),
			'a locked note offers no second lock',
		).toHaveCount(0)
	})
})

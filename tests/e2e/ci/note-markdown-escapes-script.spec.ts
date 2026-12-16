import type { APIRequestContext } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A NOTE'S MARKDOWN RENDERS AS MARKDOWN, AND A SCRIPT TAG IN IT DOES NOT RUN.
 *
 * A note whose body is a heading followed by a script tag is written over the
 * API (the composer is not what this proves), then read on the notes tab of
 * the record: the heading renders as a heading, and the script tag shows up
 * as escaped text, never as an element in the page and never executed.
 *
 * @e2e object-interactions::a-heading-renders-and-a-script-tag-does-not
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

test.describe('a note body is rendered as Markdown and never as markup', () => {
	test.use({ storageState: STORAGE_STATE })

	let admin: APIRequestContext
	let registerId: string
	let schemaId: string
	let uuid: string

	test.beforeAll(async () => {
		admin = await contextFor(ADMIN, ADMIN_PASS)

		const schema = await admin.post(`${API}/schemas`, {
			data: {
				title: `Note md ${RUN}`,
				slug: `notemd${RUN}`,
				properties: { titel: { type: 'string' } },
			},
		})
		expect(schema.ok(), await schema.text()).toBe(true)
		schemaId = String((await schema.json()).id)

		const register = await admin.post(`${API}/registers`, {
			data: {
				title: `Note md ${RUN}`,
				slug: `notemdregister${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.ok(), await register.text()).toBe(true)
		registerId = String((await register.json()).id)

		const record = await admin.post(`${API}/objects/${registerId}/${schemaId}`, {
			data: { titel: 'Contactmoment' },
		})
		expect(record.status(), await record.text()).toBe(201)
		uuid = (await record.json())['@self'].id

		const note = await admin.post(
			`${API}/objects/${registerId}/${schemaId}/${uuid}/notes`,
			{
				data: {
					message: `# Contact ${RUN}\n<script>window.__noteScriptRan = true</script>`,
				},
			},
		)
		expect(note.ok(), await note.text()).toBe(true)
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

	test('the heading renders as a heading and the script tag is shown as text', async ({
		page,
	}) => {
		await page.goto(
			`/index.php/apps/openregister/integrations/${registerId}/${schemaId}/${uuid}`,
		)

		const notesTab = page.getByRole('tab', { name: /^(Notes|Notities)/ }).first()
		await expect(notesTab).toBeVisible({ timeout: 30_000 })
		await notesTab.click()

		const heading = page.getByRole('heading', { name: `Contact ${RUN}` })
		await expect(
			heading,
			'the Markdown heading renders as a heading',
		).toBeVisible({ timeout: 15_000 })

		const row = page.locator('li').filter({ has: heading }).first()
		await expect(row, 'the script tag is shown as escaped text').toContainText(
			'<script>',
		)
		await expect(
			row.locator('script'),
			'no script element is part of the note',
		).toHaveCount(0)
		expect(
			await page.evaluate(
				() => (window as unknown as Record<string, unknown>).__noteScriptRan,
			),
			'the script never ran',
		).toBeUndefined()
	})
})

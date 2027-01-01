/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Two entity-management modals driven from the Tables page
 * (openspec/specs/entity-management-modals/spec.md):
 *
 * 1. Copy on an object row saves a new object under the name the user typed,
 *    without the original's server-managed metadata, and the copy really
 *    exists afterwards beside the untouched original.
 * 2. The upload modal is built only while it is open: opening "Add file"
 *    from an object loads the UploadFiles chunk and mounts its dialog;
 *    closing it takes the dialog out of the DOM.
 *
 * Hermetic: it seeds its own schema, register and object over the API and
 * removes them (and the copy) afterwards.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import * as path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const STORAGE_STATE = path.resolve(__dirname, '../.auth/admin.json')
const BASE = resolveBaseUrl()
const ADMIN = process.env.NC_ADMIN_USER ?? 'admin'
const ADMIN_PASS = process.env.NC_ADMIN_PASS ?? 'admin'
const API = '/index.php/apps/openregister/api'
const RUN = Math.random().toString(36).slice(2, 10)
const ORIGINAL = `Original ${RUN}`
const COPY = `Copied ${RUN}`

let api: APIRequestContext
let registerId = ''
let schemaId = ''
let originalUuid = ''

/** Close the first-time wizard and the support dialog when either opens over the page. */
async function clearDialogs(page: Page): Promise<void> {
	const wizard = page.locator('[data-testid-modal="cn-wizard-dialog"]')
	if (
		await wizard
			.waitFor({ state: 'visible', timeout: 5_000 })
			.then(() => true)
			.catch(() => false)
	) {
		await wizard
			.getByRole('button', { name: 'Cancel' })
			.click()
			.catch(() => {})
		await wizard.waitFor({ state: 'hidden', timeout: 5_000 }).catch(() => {})
	}
	const support = page.locator('[data-testid-modal="cn-support-dialog"]')
	if (await support.isVisible().catch(() => false)) {
		await support
			.getByRole('button', { name: 'Close' })
			.click()
			.catch(() => {})
		await support.waitFor({ state: 'hidden', timeout: 5_000 }).catch(() => {})
	}
}

/**
 * Open the Tables page on the seeded register and schema and hand back the
 * original object's row.
 *
 * @param page The page.
 */
async function originalRow(page: Page) {
	await page.goto(
		`/index.php/apps/openregister/tables?register=${registerId}&schema=${schemaId}`,
		{ waitUntil: 'domcontentloaded' },
	)
	await clearDialogs(page)
	const row = page.locator('table tbody tr', { hasText: ORIGINAL })
	await expect(row).toBeVisible({ timeout: 30_000 })
	return row
}

/** The titles of every object in the seeded register and schema. */
async function titles(): Promise<string[]> {
	const res = await api.get(`${API}/objects/${registerId}/${schemaId}?_limit=50`)
	expect(res.status(), await res.text()).toBe(200)
	const body = await res.json()
	return (body.results ?? []).map((o: Record<string, unknown>) => String(o.title))
}

test.describe.configure({ mode: 'serial', timeout: 180_000 })

test.describe('entity modals: copy and upload', () => {
	test.use({
		storageState: STORAGE_STATE,
		viewport: { width: 1600, height: 1000 },
	})

	test.beforeAll(async () => {
		api = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		const schema = await api.post(`${API}/schemas`, {
			data: {
				title: `Copy ${RUN}`,
				slug: `copy-${RUN}`,
				properties: {
					title: { type: 'string', order: 1 },
					kleur: { type: 'string', order: 2 },
				},
			},
		})
		expect(schema.status(), await schema.text()).toBe(201)
		schemaId = String((await schema.json()).id)
		const register = await api.post(`${API}/registers`, {
			data: {
				title: `Copy register ${RUN}`,
				slug: `copy-${RUN}`,
				schemas: [Number(schemaId)],
			},
		})
		expect(register.status(), await register.text()).toBe(201)
		registerId = String((await register.json()).id)
		const created = await api.post(`${API}/objects/${registerId}/${schemaId}`, {
			data: { title: ORIGINAL, kleur: 'groen' },
		})
		expect(created.status(), await created.text()).toBe(201)
		const body = await created.json()
		originalUuid = String(body['@self']?.id ?? body.id)
	})

	test.afterAll(async () => {
		const res = await api.get(
			`${API}/objects/${registerId}/${schemaId}?_limit=50`,
		)
		for (const o of (await res.json().catch(() => ({}))).results ?? []) {
			await api.delete(
				`${API}/objects/${registerId}/${schemaId}/${o['@self']?.id ?? o.id}`,
			)
		}
		if (registerId) await api.delete(`${API}/registers/${registerId}`)
		if (schemaId) await api.delete(`${API}/schemas/${schemaId}`)
		await api.dispose()
	})

	/**
	 * Copy sends one create (a POST, never a PUT on the original) whose body
	 * carries the typed name and none of the original's identity: no root id,
	 * no `@self` id, uuid, uri, created, updated or version. Afterwards the
	 * register holds both the untouched original and the copy, which kept
	 * the original's other fields.
	 *
	 * @e2e entity-management-modals::copy-single-object-names-the-duplicate
	 */
	test('copying an object saves a new object under the typed name without the original metadata', async ({
		page,
	}) => {
		const writes: Array<{
			method: string
			url: string
			body: Record<string, any>
		}> = []
		page.on('request', (req) => {
			if (
				['POST', 'PUT', 'PATCH'].includes(req.method())
				&& new RegExp(`/objects/${registerId}/${schemaId}`).test(req.url())
			) {
				writes.push({
					method: req.method(),
					url: req.url(),
					body: req.postDataJSON(),
				})
			}
		})
		const row = await originalRow(page)
		await row.getByRole('button', { name: 'Actions' }).click()
		await page.getByRole('menuitem', { name: 'Copy' }).click()

		const dialog = page.getByRole('dialog', { name: `Copy ${ORIGINAL}` })
		await expect(dialog).toBeVisible()
		const name = dialog.getByLabel('Name for the copy:')
		await expect(name).toHaveValue(`Copy of ${ORIGINAL}`)
		await name.fill(COPY)
		await dialog.getByRole('button', { name: 'Copy', exact: true }).click()
		// The store's item becomes the copy once it is saved, so the dialog's
		// own title changes: find the note on the page.
		await expect(
			page.getByText(`Object successfully copied as "${COPY}"`),
		).toBeVisible({ timeout: 30_000 })
		// Then the copy opens, not the original.
		await expect(
			page.getByRole('dialog', { name: new RegExp(`^${COPY}\\b`) }),
		).toBeVisible({ timeout: 15_000 })

		expect(writes, 'one create, no write to the original').toHaveLength(1)
		const { method, url, body } = writes[0]
		expect(method).toBe('POST')
		expect(url).not.toContain(originalUuid)
		expect(body.id).toBeUndefined()
		expect(body['@self']?.name).toBe(COPY)
		for (const field of ['id', 'uuid', 'uri', 'created', 'updated', 'version']) {
			expect(
				body['@self']?.[field],
				`@self.${field} is stripped`,
			).toBeUndefined()
		}
		expect(body.title).toBe(COPY)
		expect(body.kleur).toBe('groen')

		await expect
			.poll(async () => (await titles()).sort())
			.toEqual([COPY, ORIGINAL].sort())
		const original = await api.get(
			`${API}/objects/${registerId}/${schemaId}/${originalUuid}`,
		)
		expect((await original.json()).title, 'the original keeps its name').toBe(
			ORIGINAL,
		)
	})

	/**
	 * The upload modal is not in the page before it opens; "Add file" on an
	 * object loads its code and mounts it, and closing it unmounts it.
	 *
	 * @e2e entity-management-modals::a-modal-mounts-when-opened-and-unmounts-when-closed
	 */
	test('the upload modal mounts when opened and unmounts when closed', async ({
		page,
	}) => {
		const uploadChunks: string[] = []
		page.on('response', (response) => {
			if (/src_modals_file_UploadFiles_vue/.test(response.url())) {
				uploadChunks.push(response.url())
			}
		})
		const row = await originalRow(page)
		await row.getByRole('button', { name: 'Actions' }).click()
		await page.getByRole('menuitem', { name: 'Edit' }).click()
		const addFile = page.getByRole('button', { name: 'Add file' })
		await expect(addFile).toBeVisible({ timeout: 30_000 })
		expect(
			uploadChunks,
			'the upload modal is not loaded before it opens',
		).toHaveLength(0)
		await expect(
			page.getByRole('dialog', { name: 'Add attachment' }),
		).toHaveCount(0)

		await addFile.click()
		const upload = page.getByRole('dialog', { name: 'Add attachment' })
		await expect(upload).toBeVisible({ timeout: 30_000 })
		expect(
			uploadChunks.length,
			'opening loads the upload modal code',
		).toBeGreaterThan(0)

		await upload
			.getByRole('button', { name: /^\s*(Close|Cancel)\s*$/ })
			.last()
			.click()
		await expect(
			page.getByRole('dialog', { name: 'Add attachment' }),
		).toHaveCount(0)
	})
})

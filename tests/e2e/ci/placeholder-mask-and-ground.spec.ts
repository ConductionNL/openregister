/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A MASK FORM AND A GROUND IN THE ANONYMISED COPY — end to end.
 *
 * openspec/changes/archive/2026-12-07-anonymisation-placeholder-id-scope task 9.5 (rows 4.18,
 * 4.28). An administrator sets IBANs to "keep the last characters" (four) on
 * the file configuration page. A detection then gets a ground through
 * `PATCH /api/entity-relations/{id}`, the document is anonymised, and the
 * copy shows the IBAN masked to its last four with the ground behind it.
 *
 * The fixture is a text file: the PDF, DOCX and ODT output modes print the
 * same mask and ground through the same placeholder build, which
 * `PlaceholderGroundTest::testEveryOutputModePrintsTheGround` proves per mode.
 *
 * The two tests run in series and together drive one scenario: the choice is
 * made on the page, and the next anonymised document masks IBANs that way.
 *
 * @e2e entity-relation-grondslagen::a-mask-form-is-set-from-the-file-configuration-page
 *
 * HERMETIC BY CONSTRUCTION. Detection uses the built-in regex method. The
 * spec uploads its own file, and afterAll deletes it and its copy and puts
 * the file settings back as they were read.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const API = '/index.php/apps/openregister/api'
const DAV = `/remote.php/dav/files/${encodeURIComponent(ADMIN)}`

const RUN = Math.random().toString(36).slice(2, 10)
const FILE_NAME = `mask-and-ground-${RUN}.txt`
const COPY_NAME = FILE_NAME.replace(/\.txt$/, '_anonymized.txt')
const IBAN = 'NL91ABNA0417164300'
const TEXT = `Geachte heer,\nGraag storten op rekening ${IBAN} voor het verzoek ${RUN}.\n`

type Relation = {
	id: number
	entityType?: string
	type?: string
	value?: string
	entity?: { type?: string; value?: string }
}

let admin: APIRequestContext
let settingsBefore: Record<string, unknown> = {}
let fileId = 0

/**
 * Read the stored file settings.
 *
 * @return The settings
 */
async function fileSettings(): Promise<Record<string, unknown>> {
	const response = await admin.get(`${API}/settings/files`)
	expect(
		response.status(),
		`reading the file settings failed: ${await response.text()}`,
	).toBe(200)
	return await response.json()
}

test.describe
	.serial('the anonymised copy shows the chosen mask and the ground (anonymisation-placeholder-id-scope 9.5)', () => {
	test.beforeAll(async () => {
		admin = await pwRequest.newContext({
			baseURL: BASE,
			httpCredentials: { username: ADMIN, password: ADMIN_PASS },
			extraHTTPHeaders: { 'OCS-APIRequest': 'true' },
		})

		// A save replaces the file settings: send the whole set back with only recognition changed.
		settingsBefore = await fileSettings()
		delete settingsBefore.documentStore
		delete settingsBefore.openAnonymiserPasswordSet
		const anonymisationBefore = (settingsBefore.anonymisation ?? {}) as Record<
			string,
			unknown
		>
		const prepared = await admin.patch(`${API}/settings/files`, {
			data: {
				...settingsBefore,
				entityRecognitionEnabled: true,
				entityRecognitionMethod: 'regex',
				extractionScope: 'all',
				extractionMode: 'immediate',
				anonymisation: {
					...anonymisationBefore,
					requireReview: false,
					maskForms: {},
				},
			},
		})
		expect(
			prepared.status(),
			`preparing the file settings failed: ${await prepared.text()}`,
		).toBe(200)
	})

	test.afterAll(async () => {
		await admin.delete(`${DAV}/${FILE_NAME}`)
		await admin.delete(`${DAV}/${COPY_NAME}`)
		await admin.patch(`${API}/settings/files`, { data: settingsBefore })
		await admin.dispose()
	})

	test.describe('the administrator chooses the mask form', () => {
		test.use({
			storageState: STORAGE_STATE,
			viewport: { width: 1600, height: 1000 },
		})

		test('IBANs keep their last four characters', async ({ page }) => {
			await page.goto('/index.php/settings/admin/openregister#search', {
				waitUntil: 'domcontentloaded',
			})

			const header = page
				.locator('h4.collapsible-header')
				.filter({ hasText: 'Entity recognition' })
			await expect(
				header,
				'the file configuration page has no Entity Recognition card',
			).toBeVisible({ timeout: 30_000 })
			await header.click()

			const row = page.getByTestId('mask-form-IBAN')
			await expect(row).toBeVisible()
			await row.locator('.vs__dropdown-toggle').click()

			const saved = page.waitForResponse(
				(response) =>
					['PUT', 'PATCH', 'POST'].includes(response.request().method())
					&& /\/apps\/openregister\/api\/(v1\/)?settings\/files$/.test(
						new URL(response.url()).pathname,
					),
				{ timeout: 15_000 },
			)
			await page
				.getByRole('option', {
					name: /Keep the last characters|De laatste tekens tonen/,
				})
				.click()
			expect(
				(await saved).status(),
				'saving the mask form failed',
			).toBeLessThan(300)
			await expect(
				row.getByLabel(/Characters to keep|Aantal tekens om te tonen/),
			).toHaveValue('4')

			const anonymisation = (await fileSettings()).anonymisation as Record<
				string,
				unknown
			>
			expect(
				(anonymisation.maskForms as Record<string, unknown>).IBAN,
			).toEqual({ form: 'last', n: 4 })
		})
	})

	test('the copy shows the masked IBAN with its ground', async () => {
		const davPath = `${DAV}/${FILE_NAME}`
		const uploaded = await admin.put(davPath, {
			data: TEXT,
			headers: { 'Content-Type': 'text/plain' },
		})
		expect(uploaded.status(), 'uploading the fixture failed').toBe(201)

		const found = await admin.fetch(davPath, {
			method: 'PROPFIND',
			headers: { Depth: '0', 'Content-Type': 'application/xml' },
			data: '<?xml version="1.0"?><d:propfind xmlns:d="DAV:" xmlns:oc="http://owncloud.org/ns"><d:prop><oc:fileid/></d:prop></d:propfind>',
		})
		fileId = Number(
			(/<oc:fileid>(\d+)<\/oc:fileid>/.exec(await found.text()) ?? [])[1] ?? 0,
		)
		expect(fileId, 'the fixture has no file id').toBeGreaterThan(0)

		const extracted = await admin.post(`${API}/files/${fileId}/extract`)
		expect(
			extracted.status(),
			`extraction failed: ${await extracted.text()}`,
		).toBe(200)

		const listed = await admin.get(`${API}/entity-relations?fileId=${fileId}`)
		expect(listed.status()).toBe(200)
		const relations = ((await listed.json()).results ?? []) as Relation[]
		expect(
			relations.length,
			'the regex method found nothing in the fixture',
		).toBeGreaterThanOrEqual(1)

		for (const relation of relations) {
			const grounded = await admin.patch(
				`${API}/entity-relations/${relation.id}`,
				{
					data: { skipAnonymization: false, bases: ['5.1.2e'] },
				},
			)
			expect(
				grounded.status(),
				`setting the ground on ${relation.id} failed: ${await grounded.text()}`,
			).toBe(200)
		}

		const written = await admin.post(`${API}/files/${fileId}/anonymize`)
		expect(written.status(), `anonymising failed: ${await written.text()}`).toBe(
			200,
		)

		const copy = await admin.get(`${DAV}/${COPY_NAME}`)
		expect(copy.status(), 'the copy was not written').toBe(200)
		const copyText = await copy.text()
		expect(copyText).not.toContain(IBAN)
		expect(copyText).toContain(
			`${'*'.repeat(IBAN.length - 4)}${IBAN.slice(-4)} [5.1.2e]`,
		)
		expect(copyText).toContain(`voor het verzoek ${RUN}`)
	})
})

import type { APIRequestContext } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * THE REDACTION POLICY, FROM ITS PAGES TO THE ANONYMISED COPY.
 *
 * redaction-policy-as-data task 4.2: an always term and a never term are
 * added, a profile is bound to a document type, a fixture of that type is
 * anonymised, and the copy shows the always term redacted, the never term
 * kept and the IBAN masked as the profile says. The policy objects are
 * written through the objects API the pages use, and the three policy pages
 * (Administration: Redaction terms, Detection patterns, Redaction profiles)
 * are opened and must list them.
 *
 * Scenario anchors:
 *
 * @e2e redaction-policy::a-protected-witness-is-always-redacted-even-where-the-model-missed-the-name
 * @e2e redaction-policy::the-municipalitys-own-name-is-never-redacted
 * @e2e redaction-policy::the-next-besluit-is-handled-like-the-last
 *
 * HERMETIC: it creates its own policy objects and fixture, and puts the file
 * settings back as they were read.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const API = '/index.php/apps/openregister/api'
const POLICY = `${API}/objects/redaction-policy`
const DAV = `/remote.php/dav/files/${encodeURIComponent(ADMIN)}`

const RUN = Math.random().toString(36).slice(2, 10)
const DOCUMENT_TYPE = `besluit-${RUN}`
const ALWAYS = `Klaas Klokkenluider${RUN}`
const NEVER = `info-${RUN}@zuiddrecht.example`
const IBAN = 'NL91ABNA0417164300'
const FILE_NAME = `redaction-policy-${RUN}.txt`
const COPY_NAME = FILE_NAME.replace(/\.txt$/, '_anonymized.txt')
const TEXT = `Besluit op het verzoek van ${ALWAYS}.\nVragen? Mail ${NEVER}.\nBetaling op rekening ${IBAN}.\n`

let admin: APIRequestContext
let settingsBefore: Record<string, unknown> = {}
const created: Array<{ schema: string; id: string }> = []

/** Create one policy object and remember it for the clean-up. */
async function createPolicyObject(
	schema: string,
	data: Record<string, unknown>,
): Promise<void> {
	const response = await admin.post(`${POLICY}/${schema}`, { data })
	expect(
		response.status(),
		`creating a ${schema} failed: ${await response.text()}`,
	).toBe(201)
	const body = await response.json()
	created.push({ schema, id: String(body['@self']?.id ?? body.id) })
}

test.describe
	.serial('the redaction policy shapes the anonymised copy (redaction-policy-as-data 4.2)', () => {
	test.beforeAll(async () => {
		admin = await pwRequest.newContext({
			baseURL: BASE,
			httpCredentials: { username: ADMIN, password: ADMIN_PASS },
			extraHTTPHeaders: { 'OCS-APIRequest': 'true' },
		})

		// A save replaces the file settings: send the whole set back with only recognition changed.
		const stored = await admin.get(`${API}/settings/files`)
		expect(
			stored.status(),
			`reading the file settings failed: ${await stored.text()}`,
		).toBe(200)
		settingsBefore = await stored.json()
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

		await createPolicyObject('termRule', {
			list: 'always',
			entityType: 'PERSON',
			matchRules: [{ type: 'exact', value: ALWAYS }],
			reason: 'Melder beschermd',
			active: true,
			scope: 'organisation',
			layer: 'local',
		})
		await createPolicyObject('termRule', {
			list: 'never',
			entityType: 'EMAIL',
			matchRules: [{ type: 'exact', value: NEVER }],
			reason: 'Algemeen adres',
			active: true,
			scope: 'organisation',
			layer: 'local',
		})
		await createPolicyObject('redactionProfile', {
			name: `Besluiten ${RUN}`,
			redact: ['PERSON', 'IBAN', 'EMAIL'],
			method: 'mask',
			maskForms: { IBAN: 'last4' },
			documentTypes: [DOCUMENT_TYPE],
			active: true,
			layer: 'local',
		})
	})

	test.afterAll(async () => {
		for (const object of created) {
			await admin.delete(`${POLICY}/${object.schema}/${object.id}`)
		}
		await admin.delete(`${DAV}/${FILE_NAME}`)
		await admin.delete(`${DAV}/${COPY_NAME}`)
		await admin.patch(`${API}/settings/files`, { data: settingsBefore })
		await admin.dispose()
	})

	test.describe('the policy pages list what the officer added', () => {
		test.use({
			storageState: STORAGE_STATE,
			viewport: { width: 1400, height: 900 },
		})

		test('the terms and the profile are on their pages', async ({ page }) => {
			await page.goto('/index.php/apps/openregister/redaction-policy/terms', {
				waitUntil: 'domcontentloaded',
			})
			await expect(
				page.getByText('Melder beschermd').first(),
				'the always term is listed',
			).toBeVisible({ timeout: 30_000 })
			await expect(
				page.getByText('Algemeen adres').first(),
				'the never term is listed',
			).toBeVisible()

			await page.goto(
				'/index.php/apps/openregister/redaction-policy/profiles',
				{ waitUntil: 'domcontentloaded' },
			)
			await expect(
				page.getByText(`Besluiten ${RUN}`).first(),
				'the bound profile is listed',
			).toBeVisible({ timeout: 30_000 })

			await page.goto(
				'/index.php/apps/openregister/redaction-policy/patterns',
				{ waitUntil: 'domcontentloaded' },
			)
			await expect(
				page
					.getByRole('button', {
						name: /Add Detection pattern|Herkenningspatroon toevoegen/i,
					})
					.first(),
				'the patterns page offers an add',
			).toBeVisible({ timeout: 30_000 })
		})
	})

	test('the copy redacts the always term, keeps the never term and masks the IBAN', async () => {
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
		const fileId = Number(
			(/<oc:fileid>(\d+)<\/oc:fileid>/.exec(await found.text()) ?? [])[1] ?? 0,
		)
		expect(fileId, 'the fixture has no file id').toBeGreaterThan(0)

		const extracted = await admin.post(`${API}/files/${fileId}/extract`, {
			data: { forceReExtract: true },
		})
		expect(
			extracted.status(),
			`extraction failed: ${await extracted.text()}`,
		).toBe(200)

		const written = await admin.post(`${API}/files/${fileId}/anonymize`, {
			data: { policyContext: { documentType: DOCUMENT_TYPE } },
		})
		expect(written.status(), `anonymising failed: ${await written.text()}`).toBe(
			200,
		)
		const answer = await written.json()
		expect(
			answer.profile?.name,
			'the profile bound to the document type was used',
		).toBe(`Besluiten ${RUN}`)
		expect(answer.profile?.chosenBy).toBe('documentType')

		const copy = await admin.get(`${DAV}/${COPY_NAME}`)
		expect(copy.status(), 'the copy was not written').toBe(200)
		const copyText = await copy.text()
		expect(copyText, 'the always term is redacted').not.toContain(ALWAYS)
		expect(copyText, 'the never term is kept').toContain(NEVER)
		expect(copyText, 'the IBAN is masked to its last four').toContain(
			`${'*'.repeat(IBAN.length - 4)}${IBAN.slice(-4)}`,
		)
		expect(copyText).not.toContain(IBAN)
	})
})

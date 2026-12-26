/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * THE DETECTOR AND ITS PIPELINE DISCLOSE THEMSELVES ON THE FILE CONFIGURATION PAGE.
 *
 * @e2e anonymisation-disclosure::an-operator-sees-a-sanitiser-that-is-off
 * @e2e anonymisation-disclosure::an-administrator-reads-the-measured-figures
 * @e2e anonymisation-disclosure::an-external-endpoint-is-unknown-until-someone-states-it
 * @e2e anonymisation-disclosure::an-officer-sees-where-the-text-went
 *
 * Three parts, from the two changes of this chain.
 *
 * 1. anonymisation-discloses-itself-pipeline 2.3 (REQ-ADI-006): the page lists
 *    every step that changes a document's content with its state, and a step
 *    switched off names the setting that switched it off. The anonymiser is the
 *    one step a setting turns off (the sanitisers have no switch and report
 *    "Always on"), so this switches Entity Recognition through the API, opens
 *    the page and reads the list both ways. Each direction is asserted, because
 *    a list that always said "Off" would pass the off half alone.
 *
 * 2. anonymisation-discloses-itself 3.2, the page scenarios of REQ-ADI-002 and
 *    REQ-ADI-003:
 *    - the regex backend shows its measured precision and recall per entity
 *      type with the corpus name, its version, the detector version and the date;
 *    - a configured Presidio endpoint without a statement shows training use and
 *      retention as unknown, and the administrator sets both; backend-state then
 *      returns them as stated by an administrator.
 *    The product's own regex statement is shown read-only. The measured figures
 *    come from `occ openregister:anonymisation:evaluate --method regex`, which
 *    `seed.sh` runs. Without it the first test of this part fails and names that
 *    command.
 *
 * 3. anonymisation-discloses-itself-pipeline 2.4 (REQ-ADI-005, "an officer sees
 *    where the text went"): a file whose text went to Presidio lists that
 *    disclosure (service, host, size) in the Files sidebar's Extraction tab,
 *    and a file extracted with the regex detector says its text was not sent
 *    outside this server. The disclosure is recorded BEFORE the text is sent,
 *    so an endpoint nobody listens on (port 9) still produces one, which is the
 *    point: a failed send is still text that left for somewhere.
 *
 * The other scenarios of these requirements are excluded in the spec delta and
 * covered by PHPUnit.
 *
 * HERMETIC BY CONSTRUCTION. Part 1 restores the Entity Recognition setting it
 * found. Part 2 sets entity recognition, the regex method, a Presidio endpoint
 * nobody listens on and an unknown Presidio statement, and its afterAll puts
 * every one of them back.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const API = '/index.php/apps/openregister/api'
const PAGE = '/index.php/settings/admin/openregister#search'
// Port 9 (discard) refuses at once, so the probe answers fast and the endpoint still counts as configured.
const PRESIDIO_ENDPOINT = 'http://127.0.0.1:9/presidio'
const UNKNOWN = { trainingUse: 'unknown', retention: 'unknown' }

type Statement = { trainingUse: string; retention: string; declaredBy?: string }
type Backend = {
	name: string
	configured?: boolean
	detector?: Record<string, unknown>
	statement?: Statement
	evaluation?: Record<string, unknown>
}

let admin: APIRequestContext
const before: Record<string, unknown> = {}
let presidioStatementBefore: Statement | null = null

/**
 * The stored file settings.
 *
 * @return The settings object the API answers with
 */
async function fileSettings(): Promise<Record<string, unknown>> {
	const response = await admin.get(`${API}/settings/files`)
	expect(
		response.status(),
		`reading the file settings failed: ${await response.text()}`,
	).toBe(200)
	return await response.json()
}

/**
 * The backends as backend-state reports them.
 *
 * @return The backends by name
 */
async function backends(): Promise<Record<string, Backend>> {
	const response = await admin.get(`${API}/admin/anonymisation/backend-state`)
	expect(
		response.status(),
		`reading backend-state failed: ${await response.text()}`,
	).toBe(200)
	return (await response.json()).backends as Record<string, Backend>
}

/**
 * Open the file configuration page with the Entity Recognition card unfolded.
 *
 * @param page The browser page
 */
async function openEntityRecognition(page: Page): Promise<void> {
	await page.goto(PAGE, { waitUntil: 'domcontentloaded' })
	const header = page
		.locator('h4.collapsible-header')
		.filter({ hasText: 'Entity recognition' })
	await expect(
		header,
		'the file configuration page has no Entity Recognition card',
	).toBeVisible({ timeout: 30_000 })
	await header.click()
}

test.describe
	.serial('the anonymisation pipeline names each step and its state', () => {
	test.use({
		storageState: STORAGE_STATE,
		viewport: { width: 1600, height: 1000 },
	})
	test.setTimeout(90_000)

	let original: boolean | undefined

	test.beforeAll(async ({ request }) => {
		const settings = await (await request.get(`${API}/settings/files`)).json()
		original = settings.entityRecognitionEnabled === true
	})

	test.afterAll(async ({ request }) => {
		if (original !== undefined) {
			await request.patch(`${API}/settings/files`, {
				data: { entityRecognitionEnabled: original },
			})
		}
	})

	/** Open the page and unfold the pipeline card; return the anonymiser's state cell. */
	async function anonymiserState(page: Page) {
		await page.goto(PAGE, { waitUntil: 'domcontentloaded' })
		const card = page.getByText(/^\S+ Anonymisation pipeline$/)
		await expect(card).toBeVisible({ timeout: 30_000 })
		await card.click()
		return page.locator(
			'.pipeline-step[data-step="anonymiser"] .pipeline-step-state',
		)
	}

	test('a step switched off is reported off, naming its setting', async ({
		page,
		request,
	}) => {
		const off = await request.patch(`${API}/settings/files`, {
			data: { entityRecognitionEnabled: false },
		})
		expect(off.ok()).toBeTruthy()

		const state = await anonymiserState(page)
		await expect(state).toHaveText('Off (setting: Entity recognition)', {
			timeout: 30_000,
		})
		await expect(
			page.locator(
				'.pipeline-step[data-step="pdf-metadata-sanitiser"] .pipeline-step-state',
			),
		).toHaveText('Always on')
	})

	test('the same step switched on is reported on', async ({ page, request }) => {
		const on = await request.patch(`${API}/settings/files`, {
			data: { entityRecognitionEnabled: true },
		})
		expect(on.ok()).toBeTruthy()

		const state = await anonymiserState(page)
		await expect(state).toHaveText('On', { timeout: 30_000 })
	})
})

test.describe
	.serial('anonymisation-discloses-itself: the detector on the file configuration page', () => {
	test.use({
		storageState: STORAGE_STATE,
		viewport: { width: 1600, height: 1000 },
	})
	test.setTimeout(90_000)

	test.beforeAll(async () => {
		admin = await pwRequest.newContext({
			baseURL: BASE,
			httpCredentials: { username: ADMIN, password: ADMIN_PASS },
			extraHTTPHeaders: {
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})

		const stored = await fileSettings()
		for (const key of [
			'entityRecognitionEnabled',
			'entityRecognitionMethod',
			'presidioApiEndpoint',
		]) {
			before[key] = stored[key]
		}
		const statements = ((
			stored.anonymisation as Record<string, unknown> | undefined
		)?.statements ?? {}) as Record<string, Statement>
		presidioStatementBefore = statements.presidio ?? null

		const prepared = await admin.patch(`${API}/settings/files`, {
			data: {
				entityRecognitionEnabled: true,
				entityRecognitionMethod: 'regex',
				presidioApiEndpoint: PRESIDIO_ENDPOINT,
				anonymisation: { statements: { presidio: UNKNOWN } },
			},
		})
		expect(
			prepared.status(),
			`preparing the file settings failed: ${await prepared.text()}`,
		).toBe(200)

		// The backend state is cached for 60 s; probe Presidio afresh, as the page's connection test does.
		const probed = await admin.post(
			`${API}/admin/anonymisation/test-connection`,
			{ data: { method: 'presidio' } },
		)
		expect(
			probed.status(),
			`probing Presidio failed: ${await probed.text()}`,
		).toBe(200)
	})

	test.afterAll(async () => {
		await admin.patch(`${API}/settings/files`, {
			data: {
				...before,
				anonymisation: {
					statements: { presidio: presidioStatementBefore ?? UNKNOWN },
				},
			},
		})
		await admin.dispose()
	})

	// @e2e anonymisation-disclosure::an-administrator-reads-the-measured-figures
	test('the regex backend shows its figures with the corpus, its version, the detector version and the date', async ({
		page,
	}) => {
		const regex = (await backends()).regex
		const evaluation = regex?.evaluation
		expect(
			evaluation?.current,
			'no evaluation of the current regex detector; run `occ openregister:anonymisation:evaluate --method regex` (seed.sh does)',
		).toBe(true)

		await openEntityRecognition(page)
		const block = page.getByTestId('backend-disclosure-regex')
		await expect(block).toBeVisible({ timeout: 30_000 })
		await expect(
			page.getByTestId('not-measured-regex'),
			'a measured detector is not described as not measured',
		).toHaveCount(0)

		await expect(block).toContainText(String(evaluation?.corpus))
		await expect(block).toContainText(
			`version ${String(evaluation?.corpusVersion)}`,
		)
		await expect(block).toContainText(String(regex.detector?.patternSetVersion))
		await expect(block).toContainText(
			String(evaluation?.measuredAt).slice(0, 10),
		)

		const types = Object.keys(
			(evaluation?.types ?? {}) as Record<string, unknown>,
		)
		expect(
			types.length,
			'the evaluation has figures per entity type',
		).toBeGreaterThan(0)
		const rows = block.locator('table.backend-accuracy tbody tr')
		await expect(rows).toHaveCount(types.length)
		for (const type of types) {
			const row = rows.filter({
				has: page.locator('td', { hasText: new RegExp(`^${type}$`) }),
			})
			await expect(row, `no figures for ${type}`).toHaveCount(1)
			await expect(row.locator('td').nth(1)).toHaveText(/^(\d+%|—)$/)
			await expect(row.locator('td').nth(2)).toHaveText(/^(\d+%|—)$/)
		}

		// The product states the regex backend's training use and retention; nobody edits them.
		await expect(page.locator('#training-use-regex')).toHaveValue('excluded')
		await expect(page.locator('#training-use-regex')).toBeDisabled()
		await expect(page.locator('#retention-regex')).toHaveValue('none')
		await expect(page.locator('#retention-regex')).toBeDisabled()
	})

	// @e2e anonymisation-disclosure::an-external-endpoint-is-unknown-until-someone-states-it
	test('a Presidio endpoint without a statement shows unknown, and the administrator sets both', async ({
		page,
	}) => {
		const presidio = (await backends()).presidio
		expect(
			presidio?.configured,
			'the Presidio endpoint does not count as configured',
		).toBe(true)
		expect(presidio?.statement).toMatchObject({
			...UNKNOWN,
			declaredBy: 'administrator',
		})

		await openEntityRecognition(page)
		const block = page.getByTestId('backend-disclosure-presidio')
		await expect(block).toBeVisible({ timeout: 30_000 })

		const trainingUse = page.locator('#training-use-presidio')
		const retention = page.locator('#retention-presidio')
		await expect(trainingUse).toHaveValue('unknown')
		await expect(retention).toHaveValue('unknown')
		await expect(trainingUse).toBeEnabled()
		await expect(retention).toBeEnabled()

		await trainingUse.selectOption('excluded')
		await retention.fill('P30D')
		const saved = page.waitForResponse(
			(response) =>
				['PUT', 'PATCH', 'POST'].includes(response.request().method())
				&& /\/apps\/openregister\/api\/(v1\/)?settings\/files$/.test(
					new URL(response.url()).pathname,
				),
			{ timeout: 15_000 },
		)
		await block.getByRole('button', { name: 'Save statement' }).click()
		expect((await saved).status(), 'saving the statement failed').toBeLessThan(
			300,
		)
		await expect(block.getByRole('alert')).toHaveCount(0)

		await expect
			.poll(async () => (await backends()).presidio?.statement, {
				timeout: 15_000,
			})
			.toMatchObject({
				trainingUse: 'excluded',
				retention: 'P30D',
				declaredBy: 'administrator',
			})

		await page.reload({ waitUntil: 'domcontentloaded' })
		await openEntityRecognition(page)
		await expect(page.locator('#training-use-presidio')).toHaveValue(
			'excluded',
			{ timeout: 30_000 },
		)
		await expect(page.locator('#retention-presidio')).toHaveValue('P30D')
	})
})

test.describe
	.serial('anonymisation-discloses-itself-pipeline: an officer sees where the text went', () => {
	const RUN = Math.random().toString(36).slice(2, 10)
	const KEYS = [
		'entityRecognitionEnabled',
		'entityRecognitionMethod',
		'presidioApiEndpoint',
	]
	const found: Record<string, unknown> = {}
	let api: APIRequestContext
	const paths: string[] = []

	/**
	 * Upload a text file to the administrator's Files and extract it.
	 *
	 * @param name The file name
	 * @return The file id
	 */
	async function extractedFile(name: string): Promise<number> {
		const dav = `/remote.php/dav/files/${ADMIN}/${name}`
		const put = await api.put(dav, {
			data: 'Melding van Jan Jansen, jan.jansen@example.org, 06-12345678. Lantaarnpaal kapot.\n',
		})
		expect(put.status(), `uploading ${name} failed`).toBeLessThan(300)
		paths.push(dav)
		const found = await api.fetch(dav, {
			method: 'PROPFIND',
			headers: { Depth: '0', 'Content-Type': 'application/xml' },
			data: '<?xml version="1.0"?><d:propfind xmlns:d="DAV:" xmlns:oc="http://owncloud.org/ns"><d:prop><oc:fileid/></d:prop></d:propfind>',
		})
		const id = Number(/<oc:fileid>(\d+)</.exec(await found.text())?.[1])
		expect(id, `no file id for ${name}`).toBeGreaterThan(0)
		const extracted = await api.post(`${API}/files/${id}/extract`)
		expect(
			extracted.status(),
			`extracting ${name} failed: ${await extracted.text()}`,
		).toBe(200)
		return id
	}

	/**
	 * Open a file's Files sidebar on the Extraction tab.
	 *
	 * @param page The browser page
	 * @param id The file id
	 * @return The tab's disclosure block
	 */
	async function disclosuresOf(page: Page, id: number) {
		await page.goto(`/index.php/apps/files/files/${id}?dir=/&opendetails=true`, {
			waitUntil: 'domcontentloaded',
		})
		const tab = page.getByRole('tab', { name: 'Extraction' })
		await expect(tab, 'the Files sidebar has no Extraction tab').toBeVisible({
			timeout: 30_000,
		})
		await tab.click()
		const block = page.locator('.text-disclosures')
		await expect(block).toBeVisible({ timeout: 20_000 })
		return block
	}

	test.beforeAll(async () => {
		api = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
		const settings = await (await api.get(`${API}/settings/files`)).json()
		for (const key of KEYS) {
			found[key] = settings[key]
		}
	})

	test.afterAll(async () => {
		await api.patch(`${API}/settings/files`, { data: found })
		for (const path of paths) {
			await api.delete(path).catch(() => {})
		}
		await api.dispose()
	})

	test.use({ storageState: STORAGE_STATE })

	test('a file whose text went to Presidio lists that disclosure in its Extraction tab', async ({
		page,
	}) => {
		const set = await api.patch(`${API}/settings/files`, {
			data: {
				entityRecognitionEnabled: true,
				entityRecognitionMethod: 'presidio',
				presidioApiEndpoint: PRESIDIO_ENDPOINT,
			},
		})
		expect(set.status()).toBe(200)
		const id = await extractedFile(`disclosed-${RUN}.txt`)

		const listed = await (
			await api.get(`${API}/files/${id}/anonymisation/disclosures`)
		).json()
		expect(
			listed.disclosures,
			'the extraction recorded no disclosure',
		).toHaveLength(1)

		const block = await disclosuresOf(page, id)
		await expect(block).toContainText('Text sent outside this server')
		const item = block.locator('.text-disclosures__item')
		await expect(item).toHaveCount(1)
		await expect(item.locator('.text-disclosures__service')).toHaveText(
			'Presidio',
		)
		await expect(item.locator('.text-disclosures__host')).toHaveText(
			'127.0.0.1:9',
		)
		await expect(item).toContainText(`${listed.disclosures[0].bytes}`)
	})

	test('a file extracted with the regex detector says its text stayed on this server', async ({
		page,
	}) => {
		const set = await api.patch(`${API}/settings/files`, {
			data: {
				entityRecognitionEnabled: true,
				entityRecognitionMethod: 'regex',
			},
		})
		expect(set.status()).toBe(200)
		const id = await extractedFile(`kept-${RUN}.txt`)

		const block = await disclosuresOf(page, id)
		await expect(block).toContainText(
			'The text of this file was not sent outside this server.',
		)
		await expect(block.locator('.text-disclosures__item')).toHaveCount(0)
	})
})

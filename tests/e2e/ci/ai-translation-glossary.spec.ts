import type { APIRequestContext, Page } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * AN ADMINISTRATOR TRANSLATES A RECORD FROM ITS PAGE, AND THE GLOSSARY TERM IS USED.
 *
 * Change `ai-translation-with-a-glossary`, task 4.2: with Nextcloud's `testing`
 * app enabled (its fake `core:text2text:translate` and `core:text2text`
 * providers), an administrator turns on Task Processing translation, opens a
 * record in a register with `nl` and `en`, picks Translate from the record's
 * actions, translates `nl` to `en`, and the record's translatable fields get
 * their `en` text. The fake text2text provider answers with its prompt, so the
 * glossary term and its required translation can be read back in the stored
 * text. The draft-on-miss rule cannot be produced by the fake provider; the
 * unit tests of tasks 2.1 and 2.2 prove it.
 *
 * HERMETIC BY CONSTRUCTION. It creates its own register, schema, object and
 * glossary term, puts the translation setting back as it found it, and removes
 * what it made. It skips with a reason when the `testing` app's providers are
 * not on the instance.
 */
import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'

const RUN = Math.random().toString(36).slice(2, 10)
const API = '/index.php/apps/openregister/api'
const TERM = `omgevingsvergunning${RUN}`
const TERM_EN = `environmental permit ${RUN}`
const TITLE_NL = `Aanvraag ${TERM} Lindelaan`
const SUMMARY_NL = `Korte samenvatting ${RUN}`

/** Build an API context authenticated as the admin. */
async function adminContext(): Promise<APIRequestContext> {
	return pwRequest.newContext({
		baseURL: BASE,
		extraHTTPHeaders: {
			Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
			'OCS-APIRequest': 'true',
			Accept: 'application/json',
		},
	})
}

/**
 * Pick an option in an NcSelect found by its label.
 *
 * @param page   The page.
 * @param label  The select's label.
 * @param option The option's text.
 */
async function choose(page: Page, label: string, option: string): Promise<void> {
	await page.getByRole('combobox', { name: label }).click()
	await page.getByRole('option', { name: option, exact: false }).first().click()
}

test.describe('ai-translation-with-a-glossary: translate a record from its page', () => {
	let admin: APIRequestContext
	let previous: { provider: string; allowExternal: boolean } | null = null
	let registerId = ''
	let schemaId = ''
	let objectId = ''
	let glossary: { register: string; schema: string; term: string } | null = null

	test.beforeAll(async () => {
		admin = await adminContext()

		const settings = await admin.get(`${API}/settings/translation`)
		expect(settings.status(), await settings.text()).toBe(200)
		const current = await settings.json()
		const taskTypes = (current.providers ?? []).map(
			(p: { taskType: string }) => p.taskType,
		)
		test.skip(
			!taskTypes.includes('core:text2text:translate')
				|| !taskTypes.includes('core:text2text'),
			'Needs Task Processing providers for core:text2text:translate and core:text2text (the testing app).',
		)
		previous = {
			provider: current.provider,
			allowExternal: current.allowExternal,
		}

		const on = await admin.put(`${API}/settings/translation`, {
			data: { provider: 'taskprocessing', allowExternal: true },
		})
		expect(on.status(), await on.text()).toBe(200)

		const reg = await admin.post(`${API}/registers`, {
			data: {
				title: `e2e AI translation ${RUN}`,
				slug: `e2e-ait-${RUN}`,
				languages: ['nl', 'en'],
			},
		})
		expect(reg.ok(), `register create failed: ${await reg.text()}`).toBeTruthy()
		registerId = String((await reg.json()).id)

		const sch = await admin.post(`${API}/schemas`, {
			data: {
				title: `e2e AI translation schema ${RUN}`,
				slug: `e2e-ait-doc-${RUN}`,
				properties: {
					title: { type: 'string', translatable: true },
					summary: { type: 'string', translatable: true },
				},
			},
		})
		expect(sch.ok(), `schema create failed: ${await sch.text()}`).toBeTruthy()
		schemaId = String((await sch.json()).id)
		const own = await admin.patch(`${API}/registers/${registerId}`, {
			data: { schemas: [Number(schemaId)] },
		})
		expect(
			own.ok(),
			`attaching the schema failed: ${await own.text()}`,
		).toBeTruthy()

		// The glossary term, in the shipped translation-glossary register.
		const registers = await (
			await admin.get(`${API}/registers`, { params: { _limit: '500' } })
		).json()
		const glossaryRegister = (registers.results ?? []).find(
			(r: { slug: string }) => r.slug === 'translation-glossary',
		)
		expect(
			glossaryRegister,
			'the translation-glossary register is not installed',
		).toBeTruthy()
		const schemas = await (
			await admin.get(`${API}/schemas`, { params: { _limit: '500' } })
		).json()
		const termSchema = (schemas.results ?? []).find(
			(s: { slug: string }) => s.slug === 'translation-term',
		)
		expect(
			termSchema,
			'the translation-term schema is not installed',
		).toBeTruthy()
		const term = await admin.post(
			`${API}/objects/${glossaryRegister.id}/${termSchema.id}`,
			{
				data: {
					term: TERM,
					sourceLanguage: 'nl',
					targetLanguage: 'en',
					translation: TERM_EN,
					caseSensitive: false,
				},
			},
		)
		expect(
			term.ok(),
			`glossary term create failed: ${await term.text()}`,
		).toBeTruthy()
		glossary = {
			register: String(glossaryRegister.id),
			schema: String(termSchema.id),
			term: String((await term.json()).id),
		}

		const obj = await admin.post(`${API}/objects/${registerId}/${schemaId}`, {
			data: { title: TITLE_NL, summary: SUMMARY_NL },
		})
		expect(obj.ok(), `object create failed: ${await obj.text()}`).toBeTruthy()
		objectId = String((await obj.json()).id)
	})

	test.afterAll(async () => {
		if (objectId) {
			await admin.delete(
				`${API}/objects/${registerId}/${schemaId}/${objectId}`,
			)
		}
		if (glossary) {
			await admin.delete(
				`${API}/objects/${glossary.register}/${glossary.schema}/${glossary.term}`,
			)
		}
		if (registerId) {
			await admin.delete(`${API}/registers/${registerId}`)
		}
		if (schemaId) {
			await admin.delete(`${API}/schemas/${schemaId}`)
		}
		if (previous) {
			await admin.put(`${API}/settings/translation`, { data: previous })
		}
	})

	test('the Translate action fills the en text and the glossary term is applied', async ({
		page,
	}) => {
		test.setTimeout(120000)
		await page.goto(
			`/index.php/apps/openregister/objects/${registerId}/${schemaId}/${objectId}`,
		)
		await expect(page.getByRole('heading', { name: objectId })).toBeVisible({
			timeout: 30000,
		})
		for (const name of ['Close', 'Cancel']) {
			const button = page
				.getByRole('dialog')
				.getByRole('button', { name, exact: true })
			if (await button.count()) {
				await button.first().click()
			}
		}

		await page
			.locator('.detail-header, main')
			.getByRole('button', { name: 'Actions' })
			.last()
			.click()
		await page.getByRole('menuitem', { name: 'Translate' }).click()
		const dialog = page.getByRole('dialog', { name: 'Translation' })
		await expect(dialog).toBeVisible()

		await choose(page, 'From language', 'nl')
		await choose(page, 'To language', 'en')

		const translated = page.waitForResponse((res) =>
			res.url().includes(`/translations/object/${objectId}/bulk-translate`),
		)
		await dialog.getByRole('button', { name: 'Translate' }).click()
		const answer = await translated
		expect(answer.status(), await answer.text()).toBe(200)
		const result = await answer.json()
		expect(Object.keys(result.translated).sort()).toEqual(['summary', 'title'])

		// The record is saved with its en text; the fake provider echoes the prompt, which carries the term.
		await expect
			.poll(
				async () => {
					const stored = await (
						await admin.get(
							`${API}/objects/${registerId}/${schemaId}/${objectId}`,
							{ params: { _translations: 'all' } },
						)
					).json()
					return typeof stored.title === 'object'
						? String(stored.title.en ?? '')
						: ''
				},
				{ timeout: 15000 },
			)
			.toContain(`"${TERM}" -> "${TERM_EN}"`)

		const stored = await (
			await admin.get(`${API}/objects/${registerId}/${schemaId}/${objectId}`, {
				params: { _translations: 'all' },
			})
		).json()
		expect(stored.title.nl).toBe(TITLE_NL)
		expect(stored.summary.nl).toBe(SUMMARY_NL)
		expect(String(stored.summary.en)).toContain(SUMMARY_NL)
		// Only the field that holds the term carries it.
		expect(String(stored.summary.en)).not.toContain(TERM_EN)
	})
})

/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * THE REVIEW GATE BEFORE ANONYMISED OUTPUT — end to end.
 *
 * @e2e redaction-output-guarantee::the-screen-path-is-gated
 *
 * openspec/changes/archive/2026-12-05-redaction-release-safeguards task 2.4. An administrator
 * turns "Require a review before anonymised output is written" on, on the
 * file configuration page. From then on an anonymised copy of a document is
 * only written once every detection has a decision and a person has marked
 * the document as checked. This file walks that path on a live instance:
 *
 *   1. the switch on the admin page, with its note about unattended
 *      pipelines, stores `anonymisation.requireReview`;
 *   2. output on an unreviewed document is refused (409, nothing written);
 *   3. with every detection decided but no mark it is still refused;
 *   4. after the mark the copy is written, verified clean, and the
 *      detected values are gone from it.
 *
 * The other scenarios of the requirement are excluded in the spec delta and
 * covered by PHPUnit (ReviewGateTest, ReviewMarkControllerTest).
 *
 * HERMETIC BY CONSTRUCTION. Detection uses the built-in regex method (no
 * Presidio, no LLM). The spec uploads its own text file, and afterAll deletes
 * the file and its copy and puts back every file setting it changed.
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

/** A short unique suffix so parallel runs never collide. */
const RUN = Math.random().toString(36).slice(2, 10)
const FILE_NAME = `review-gate-${RUN}.txt`
const EMAIL = `j.devries.${RUN}@example.org`
const PHONE = '06-12345678'
const TEXT = `Dear sir,\nPlease mail ${EMAIL} or call ${PHONE} about the request.\n`

/** The file settings this spec changes, so afterAll can put them back. */
const TOUCHED = [
	'entityRecognitionEnabled',
	'entityRecognitionMethod',
	'extractionScope',
	'extractionMode',
] as const

type Relation = { id: number; redactionDecision: string }

let admin: APIRequestContext
const before: Record<string, unknown> = {}
let requireReviewBefore = false
let fileId = 0
const davPaths: string[] = []

/**
 * Read the stored file settings.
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
 * Whether the stored settings have the review gate on.
 *
 * @return True when `anonymisation.requireReview` is true
 */
async function requireReviewStored(): Promise<boolean> {
	const anonymisation = (await fileSettings()).anonymisation as
		Record<string, unknown> | undefined
	return anonymisation?.requireReview === true
}

/**
 * Ask for the anonymised output of the fixture.
 *
 * @return Status and body of the answer
 */
async function askForOutput(): Promise<{
	status: number
	body: Record<string, unknown>
}> {
	const response = await admin.post(`${API}/files/${fileId}/anonymize`)
	return { status: response.status(), body: await response.json() }
}

/**
 * Whether a `_anonymized` copy of the fixture exists in the admin's files.
 *
 * @return True when WebDAV finds the copy
 */
async function copyExists(): Promise<boolean> {
	const copy = `${DAV}/${FILE_NAME.replace(/\.txt$/, '_anonymized.txt')}`
	const response = await admin.fetch(copy, {
		method: 'PROPFIND',
		headers: { Depth: '0' },
	})
	return response.status() === 207
}

test.describe
	.serial("anonymised output waits for a person's check (redaction-release-safeguards 2.4)", () => {
	test.beforeAll(async () => {
		admin = await pwRequest.newContext({
			baseURL: BASE,
			httpCredentials: { username: ADMIN, password: ADMIN_PASS },
			extraHTTPHeaders: { 'OCS-APIRequest': 'true' },
		})

		const stored = await fileSettings()
		for (const key of TOUCHED) {
			before[key] = stored[key]
		}
		requireReviewBefore =
			(stored.anonymisation as Record<string, unknown> | undefined)
				?.requireReview === true

		// Detection on, with the regex method, extracted at once; the gate starts off so the screen turns it on.
		const prepared = await admin.patch(`${API}/settings/files`, {
			data: {
				entityRecognitionEnabled: true,
				entityRecognitionMethod: 'regex',
				extractionScope: 'all',
				extractionMode: 'immediate',
				anonymisation: { requireReview: false },
			},
		})
		expect(
			prepared.status(),
			`preparing the file settings failed: ${await prepared.text()}`,
		).toBe(200)
	})

	test.afterAll(async () => {
		for (const davPath of davPaths) {
			await admin.delete(davPath)
		}
		await admin.delete(
			`${DAV}/${FILE_NAME.replace(/\.txt$/, '_anonymized.txt')}`,
		)
		await admin.patch(`${API}/settings/files`, {
			data: {
				...before,
				anonymisation: { requireReview: requireReviewBefore },
			},
		})
		await admin.dispose()
	})

	test.describe('the administrator turns the gate on', () => {
		test.use({
			storageState: STORAGE_STATE,
			viewport: { width: 1600, height: 1000 },
		})

		test('on the file configuration page, which names the unattended pipelines', async ({
			page,
		}) => {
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

			const note = page.getByTestId('require-review-note')
			await expect(note).toBeVisible()
			await expect(
				note,
				'the note does not say unattended pipelines then wait',
			).toContainText('OpenCatalogi')

			const label = 'Require a review before anonymised output is written'
			const toggle = page.getByRole('switch', { name: label })
			await expect(toggle).not.toBeChecked()

			const saved = page.waitForResponse(
				(response) =>
					['PUT', 'PATCH'].includes(response.request().method())
					&& /\/apps\/openregister\/api\/(v1\/)?settings\/files$/.test(
						new URL(response.url()).pathname,
					),
				{ timeout: 15_000 },
			)
			await page.getByText(label, { exact: true }).click()
			expect((await saved).status(), 'saving the switch failed').toBeLessThan(
				300,
			)
			await expect(toggle).toBeChecked()

			expect(
				await requireReviewStored(),
				'the switch did not store anonymisation.requireReview',
			).toBe(true)
		})
	})

	test('output on an unreviewed document is refused, then written once it is decided and checked', async () => {
		expect(
			await requireReviewStored(),
			'the gate is not on; the previous step did not run',
		).toBe(true)

		// The fixture: one e-mail address and one phone number, both found by the regex method.
		const davPath = `${DAV}/${FILE_NAME}`
		const uploaded = await admin.put(davPath, {
			data: TEXT,
			headers: { 'Content-Type': 'text/plain' },
		})
		expect(uploaded.status(), 'uploading the fixture failed').toBe(201)
		davPaths.push(davPath)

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
		).toBeGreaterThanOrEqual(2)
		expect(
			relations.every(
				(relation) => relation.redactionDecision === 'undecided',
			),
		).toBe(true)

		// Unreviewed: refused, nothing written, and the message says it must be checked first.
		const unreviewed = await askForOutput()
		expect(unreviewed.status, JSON.stringify(unreviewed.body)).toBe(409)
		expect(unreviewed.body.error).toBe('review-required')
		expect(unreviewed.body.reason).toBe('undecided-entities')
		expect(unreviewed.body.undecided).toBe(relations.length)
		expect(String(unreviewed.body.message)).toContain('must be checked')
		expect(await copyExists(), 'a refused request still wrote a copy').toBe(
			false,
		)

		// Every detection decided, but nobody has marked the document as checked: still refused.
		for (const relation of relations) {
			const decided = await admin.patch(
				`${API}/entity-relations/${relation.id}`,
				{ data: { decision: 'redact' } },
			)
			expect(
				decided.status(),
				`deciding detection ${relation.id} failed: ${await decided.text()}`,
			).toBe(200)
			expect((await decided.json()).redactionDecision).toBe('redact')
		}
		const unmarked = await askForOutput()
		expect(unmarked.status, JSON.stringify(unmarked.body)).toBe(409)
		expect(unmarked.body.reason).toBe('no-mark')
		expect(await copyExists(), 'a refused request still wrote a copy').toBe(
			false,
		)

		// A person marks it as checked.
		const marked = await admin.post(
			`${API}/files/${fileId}/anonymisation/review-mark`,
		)
		expect(
			marked.status(),
			`the review mark was refused: ${await marked.text()}`,
		).toBe(201)
		const mark = await marked.json()
		expect(mark.checkedBy).toBe(ADMIN)
		expect(mark.fileId).toBe(fileId)

		// Now the copy is written, verified, and the detected values are gone from it.
		const written = await askForOutput()
		expect(written.status, JSON.stringify(written.body)).toBe(200)
		expect(written.body.success).toBe(true)
		expect((written.body.verification as Record<string, unknown>).verdict).toBe(
			'clean',
		)
		expect(await copyExists(), 'the copy was not written').toBe(true)

		const copy = await admin.get(
			`${DAV}/${FILE_NAME.replace(/\.txt$/, '_anonymized.txt')}`,
		)
		expect(copy.status()).toBe(200)
		const copyText = await copy.text()
		expect(copyText).not.toContain(EMAIL)
		expect(copyText).not.toContain(PHONE)
		expect(copyText).toContain('about the request')
	})
})

import { expect, test } from '@playwright/test'
/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The object's Files tab edits a file's labels inline: the Labels action on a
 * file row opens a tag editor that suggests the labels other files already
 * carry and lets the user create a new one; the Labels column shows the saved
 * labels afterwards.
 *
 * Seeds one object with two files; file A is labelled concept + definitief
 * through the labels route, file B has none. In the browser the test opens
 * file B's Labels editor, types a prefix of an existing label and expects it
 * as a suggestion, picks it, types a label nobody has and creates it, saves,
 * and reads the Labels column and the file listing.
 *
 * Not covered: the scenario's "selecting immediately calls the labels API";
 * the editor has a Save button and saves on click (spec ahead of the UI).
 *
 * @e2e openspec/specs/file-actions/spec.md#label-autocomplete-from-existing-labels
 * @e2e openspec/specs/file-actions/spec.md#labels-displayed-in-ui-file-table
 */
import * as path from 'path'

const STORAGE_STATE = path.resolve(__dirname, '..', '.auth', 'admin.json')
const API = '/index.php/apps/openregister/api'
const JSON_HEADERS = {
	Accept: 'application/json',
	'Content-Type': 'application/json',
	'OCS-APIRequest': 'true',
}
const RUN = Date.now().toString(36)
const KNOWN_A = `concept-${RUN}`
const KNOWN_B = `definitief-${RUN}`
const CREATED = `nieuw-${RUN}`

test.describe('file labels on the Files tab', () => {
	test.use({
		storageState: STORAGE_STATE,
		viewport: { width: 1600, height: 1000 },
	})
	test.setTimeout(120_000)

	test('the label editor suggests existing labels, creates a new one and the column shows them', async ({
		page,
		request,
	}) => {
		const cleanup: Array<() => Promise<unknown>> = []
		try {
			const schema = await (
				await request.post(`${API}/schemas`, {
					headers: JSON_HEADERS,
					data: {
						title: `Label schema ${RUN}`,
						slug: `label-schema-${RUN}`,
						properties: { titel: { type: 'string', title: 'Titel' } },
					},
				})
			).json()
			expect(schema.id, 'the schema is saved').toBeTruthy()
			cleanup.push(() =>
				request.delete(`${API}/schemas/${schema.id}`, {
					headers: JSON_HEADERS,
				}),
			)

			const register = await (
				await request.post(`${API}/registers`, {
					headers: JSON_HEADERS,
					data: {
						title: `Label register ${RUN}`,
						slug: `label-register-${RUN}`,
						schemas: [schema.id],
					},
				})
			).json()
			expect(register.id, 'the register is saved').toBeTruthy()
			cleanup.push(() =>
				request.delete(`${API}/registers/${register.id}`, {
					headers: JSON_HEADERS,
				}),
			)

			const objects = `${API}/objects/${register.id}/${schema.id}`
			const created = await (
				await request.post(objects, {
					headers: JSON_HEADERS,
					data: { titel: 'Dossier met bijlagen' },
				})
			).json()
			const objectId = created.id ?? created['@self']?.id
			expect(objectId, 'the object is saved').toBeTruthy()
			cleanup.unshift(() =>
				request.delete(`${objects}/${objectId}`, { headers: JSON_HEADERS }),
			)

			const files = `${objects}/${objectId}/files`
			const attach = async (name: string): Promise<number> => {
				const response = await request.post(files, {
					headers: JSON_HEADERS,
					data: { name, content: `inhoud ${name}\n` },
				})
				expect(response.status(), `${name} is attached`).toBe(200)
				return (await response.json()).id as number
			}
			const labelledId = await attach(`a-bijlage-${RUN}.txt`)
			const plainId = await attach(`b-bijlage-${RUN}.txt`)

			const label = await request.put(
				`/index.php/apps/openregister/api/v1/objects/${register.id}/${schema.id}/${objectId}/files/${labelledId}/labels`,
				{
					headers: JSON_HEADERS,
					data: { labels: [KNOWN_A, KNOWN_B] },
				},
			)
			expect(
				label.status(),
				'file A is labelled through the labels route',
			).toBe(200)

			await page.goto(
				`/index.php/apps/openregister/objects/${register.id}/${schema.id}/${objectId}`,
				{ waitUntil: 'domcontentloaded' },
			)
			await page
				.locator('button', { hasText: /^\s*Actions\s*$/ })
				.click({ timeout: 60_000 })
			await page.getByRole('menuitem', { name: 'Edit' }).click()
			const dialog = page.getByRole('dialog')
			await dialog
				.getByRole('tab', { name: /^Files/ })
				.click({ timeout: 60_000 })

			const rowA = dialog.locator('tr.viewTableRow', {
				hasText: `a-bijlage-${RUN}`,
			})
			const rowB = dialog.locator('tr.viewTableRow', {
				hasText: `b-bijlage-${RUN}`,
			})
			await expect(
				rowA.getByText(KNOWN_A, { exact: true }),
				'the Labels column shows file A labels',
			).toBeVisible({ timeout: 30_000 })
			await expect(rowA.getByText(KNOWN_B, { exact: true })).toBeVisible()

			// Open the inline editor on file B.
			await rowB.getByRole('button', { name: /actions/i }).click()
			await page.getByRole('menuitem', { name: 'Labels' }).click()

			const editor = rowB.locator('.fileLabelsEditContainer')
			await expect(
				editor,
				'an inline tag editor appears on the row',
			).toBeVisible()
			const input = editor.getByRole('combobox')
			await input.fill(`conce`)
			const suggestion = page.locator('.vs__dropdown-option', {
				hasText: KNOWN_A,
			})
			await expect(
				suggestion,
				'an existing label is suggested while typing',
			).toBeVisible({ timeout: 30_000 })
			await suggestion.click()

			await input.fill(CREATED)
			await input.press('Enter')

			await editor.getByRole('button', { name: 'Save labels' }).click()
			await expect(editor, 'the editor closes after saving').toBeHidden({
				timeout: 30_000,
			})
			await expect(
				rowB.getByText(KNOWN_A, { exact: true }),
				'the picked existing label shows in the column',
			).toBeVisible()
			await expect(
				rowB.getByText(CREATED, { exact: true }),
				'the created label shows in the column',
			).toBeVisible()

			const listing = (
				await (await request.get(files, { headers: JSON_HEADERS })).json()
			).results as Array<{ id: number; labels?: string[] }>
			const saved = listing.find((row) => row.id === plainId)
			expect(
				[...(saved?.labels ?? [])].sort(),
				'the labels are stored on file B',
			).toEqual([KNOWN_A, CREATED].sort())
			const untouched = listing.find((row) => row.id === labelledId)
			expect(
				[...(untouched?.labels ?? [])].sort(),
				'CONTROL: file A keeps its labels',
			).toEqual([KNOWN_A, KNOWN_B].sort())
		} finally {
			for (const step of cleanup.reverse()) {
				await step().catch(() => undefined)
			}
		}
	})
})

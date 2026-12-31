/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import axios from '@nextcloud/axios'
import {
	affectedCount,
	fetchSchemaRuns,
	previewSchemaMigration,
	renamePlan,
	rollbackSchemaRun,
	runSchemaMigration,
} from './schemaMigrations.js'

jest.mock('@nextcloud/axios', () => ({ get: jest.fn(), post: jest.fn() }))
jest.mock('@nextcloud/router', () => ({
	generateUrl: (path, vars) => path.replace(/{(\w+)}/g, (m, k) => vars[k]),
}))

describe('schemaMigrations', () => {
	beforeEach(() => jest.clearAllMocks())

	it('lists a schema runs newest first', async () => {
		axios.get.mockResolvedValue({
			data: { results: [{ id: 2 }, { id: 9 }, {}, { id: 5 }] },
		})
		expect((await fetchSchemaRuns(3)).map((r) => r.id)).toEqual([
			9,
			5,
			2,
			undefined,
		])
		expect(axios.get).toHaveBeenCalledWith(
			'/apps/openregister/api/v1/schemas/3/runs',
		)
	})

	it('lists no runs when the answer holds none', async () => {
		axios.get.mockResolvedValue({ data: {} })
		expect(await fetchSchemaRuns(3)).toEqual([])
	})

	it('previews a plan and returns its pairs and warnings, empty when absent', async () => {
		axios.post.mockResolvedValueOnce({
			data: { results: [{ changed: true }], warnings: ['w'] },
		})
		expect(await previewSchemaMigration(3, [{ op: 'rename' }])).toEqual({
			results: [{ changed: true }],
			warnings: ['w'],
		})
		expect(axios.post).toHaveBeenCalledWith(
			'/apps/openregister/api/v1/schemas/3/migrations/preview',
			{ plan: [{ op: 'rename' }] },
		)
		axios.post.mockResolvedValueOnce({ data: null })
		expect(await previewSchemaMigration(3, [])).toEqual({
			results: [],
			warnings: [],
		})
	})

	it('runs a plan and rolls a run back on their own routes', async () => {
		axios.post
			.mockResolvedValueOnce({ data: { run: 12 } })
			.mockResolvedValueOnce({ data: { rolledBack: true } })
		expect(await runSchemaMigration(3, ['p'])).toEqual({ run: 12 })
		expect(await rollbackSchemaRun(3, 12)).toEqual({ rolledBack: true })
		expect(axios.post.mock.calls).toEqual([
			['/apps/openregister/api/v1/schemas/3/migrations', { plan: ['p'] }],
			['/apps/openregister/api/v1/schemas/3/runs/12/rollback'],
		])
	})

	it('plans a property rename or a schema rename with trimmed names', () => {
		expect(renamePlan('property', ' naam ', 'titel ')).toEqual([
			{ op: 'rename', from: 'naam', to: 'titel' },
		])
		expect(renamePlan('schema', 'zaak', 'case')).toEqual([
			{ op: 'renameSchema', from: 'zaak', to: 'case' },
		])
	})

	it('counts a schema rename by the objects it names', () => {
		expect(affectedCount([{ op: 'renameSchema', objects: '14' }])).toBe(14)
		expect(affectedCount([{ op: 'renameSchema' }])).toBe(0)
	})

	it('counts the pairs that change, by their flag or else by comparing before and after', () => {
		const results = [
			{ changed: true, before: 1, after: 1 },
			{ changed: false, before: 1, after: 2 },
			{ before: { a: 1 }, after: { a: 2 } },
			{ before: { a: 1 }, after: { a: 1 } },
		]
		expect(affectedCount(results)).toBe(2)
		expect(affectedCount([results[0]])).toBe(1)
		expect(affectedCount([results[1]])).toBe(0)
	})
})

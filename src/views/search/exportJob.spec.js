import axios from '@nextcloud/axios'
/**
 * The Tables page's export as a bulk job (tables-bulk-jobs-and-file-search
 * task 2.2): the selection or the filtered set, one CSV per job, and that the
 * page turns the mass export on through it.
 *
 * @spec openspec/changes/archive/2026-12-05-tables-bulk-jobs-and-file-search/specs/bulk-action-jobs/spec.md#requirement-the-tables-page-runs-bulk-actions-as-jobs
 */
import fs from 'fs'
import path from 'path'
import {
	EXPORT_ACTION,
	exportErrorMessage,
	exportFileName,
	exportSelection,
	startExportJob,
} from './exportJob.js'

jest.mock('@nextcloud/axios', () => ({ post: jest.fn() }))
jest.mock('@nextcloud/router', () => ({
	generateUrl: (url, params = {}) =>
		url.replace(/{(\w+)}/g, (_, key) => String(params[key])),
}))

describe('exportFileName', () => {
	it('names the file after the schema and the moment, in characters the action accepts', () => {
		const name = exportFileName(
			{ slug: 'meldingen' },
			new Date('2026-12-05T18:20:31Z'),
		)
		expect(name).toBe('meldingen-20261205-182031')
		expect(name).toMatch(/^[A-Za-z0-9][A-Za-z0-9_-]{0,99}$/)
	})

	it('cleans a title with spaces and accents', () => {
		expect(
			exportFileName(
				{ title: 'Aanvragen café & co' },
				new Date('2026-12-05T00:00:00Z'),
			),
		).toBe('Aanvragen-cafe-co-20261205-000000')
	})

	it('falls back to export without a schema', () => {
		expect(exportFileName(null, new Date('2026-12-05T00:00:00Z'))).toBe(
			'export-20261205-000000',
		)
	})
})

describe('exportSelection', () => {
	const query = { register: 3, schema: 7, _search: 'kapot', _limit: 25, _page: 2 }

	it('exports the ticked rows as an id list', () => {
		expect(exportSelection({ ids: [11, '12'], query })).toEqual({
			ids: ['11', '12'],
		})
	})

	it('exports the filtered set as the query without paging once all matching are selected', () => {
		expect(exportSelection({ ids: ['11'], query, allMatching: true })).toEqual({
			query: { register: 3, schema: 7, _search: 'kapot' },
		})
	})

	it('exports the filtered set when nothing is ticked', () => {
		expect(exportSelection({ ids: [], query })).toEqual({
			query: { register: 3, schema: 7, _search: 'kapot' },
		})
	})

	it('has nothing to export without a register and a schema', () => {
		expect(exportSelection({ ids: [], query: null })).toBeNull()
	})
})

describe('startExportJob', () => {
	beforeEach(() => axios.post.mockReset())

	it('creates one export job and commits it', async () => {
		axios.post
			.mockResolvedValueOnce({ data: { id: 41, state: 'previewed' } })
			.mockResolvedValueOnce({ data: { id: 41, state: 'running' } })
		const result = await startExportJob({
			selection: { ids: ['1'] },
			register: '3',
			schema: 7,
			fileName: 'meldingen-1',
		})
		expect(axios.post).toHaveBeenNthCalledWith(
			1,
			'/apps/openregister/api/bulk-jobs',
			{
				action: EXPORT_ACTION,
				parameters: { fileName: 'meldingen-1' },
				selection: { ids: ['1'] },
				register: 3,
				schema: 7,
			},
		)
		expect(axios.post).toHaveBeenNthCalledWith(
			2,
			'/apps/openregister/api/bulk-jobs/41/commit',
		)
		expect(result).toEqual({
			job: { id: 41, state: 'running' },
			path: 'Exports/meldingen-1.csv',
		})
	})

	it('does not commit a refused job', async () => {
		axios.post.mockRejectedValueOnce({
			response: { data: { error: 'Too many rows', reason: 'ceiling' } },
		})
		await expect(
			startExportJob({
				selection: { ids: ['1'] },
				register: 3,
				schema: 7,
				fileName: 'x',
			}),
		).rejects.toBeTruthy()
		expect(axios.post).toHaveBeenCalledTimes(1)
	})
})

describe('exportErrorMessage', () => {
	it('reads the server sentence', () => {
		expect(
			exportErrorMessage({ response: { data: { error: 'Too many rows' } } }),
		).toBe('Too many rows')
		expect(exportErrorMessage(new Error('Network Error'))).toBe('Network Error')
	})
})

describe('SearchIndex mass export', () => {
	const source = fs.readFileSync(path.join(__dirname, 'SearchIndex.vue'), 'utf8')

	it('turns the mass export on for one listed schema and runs it as a job', () => {
		expect(source).toContain(
			':showMassExport="hasSelectedRegisters && hasSelectedSchemas"',
		)
		expect(source).toContain('@massExport="handleMassExport"')
		expect(source).toMatch(/startExportJob\(/)
	})
})

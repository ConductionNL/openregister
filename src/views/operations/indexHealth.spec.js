/*!
 * The index section's helpers: the index probes, the reindex body and the
 * run's progress.
 *
 * @spec openspec/changes/archive/2026-12-05-search-quality-operators-and-facets/tasks.md#8.4
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import { indexFindings, planLine, reindexBody, runProgress } from './indexHealth.js'

describe('indexFindings', () => {
	it('keeps only the index probes of a consistency answer', () => {
		const answer = {
			findings: [
				{ slug: 'orphaned-audit-trails', count: 3 },
				{ slug: 'index-file-missing', count: 1 },
				{ slug: 'index-chunk-orphaned', count: 0 },
			],
		}
		expect(indexFindings(answer).map((f) => f.slug)).toEqual([
			'index-file-missing',
			'index-chunk-orphaned',
		])
		expect(indexFindings(null)).toEqual([])
	})
})

describe('reindexBody', () => {
	it('sends a list of ids when the form names any', () => {
		expect(reindexBody({ register: '1', schema: '2', ids: 'a, b\nc' })).toEqual({
			ids: ['a', 'b', 'c'],
		})
	})

	it('sends the register and schema otherwise', () => {
		expect(reindexBody({ register: ' 1 ', schema: '2', ids: '  ' })).toEqual({
			register: '1',
			schema: '2',
		})
	})
})

describe('runProgress', () => {
	it('reads the run row, and the started total before the job ran', () => {
		expect(
			runProgress({ processed: 3, total: 3, failed: 0 }, { total: 3 }),
		).toEqual({ processed: 3, total: 3, failed: 0 })
		expect(runProgress(null, { total: 3 })).toEqual({
			processed: 0,
			total: 3,
			failed: 0,
		})
	})
})

describe('planLine', () => {
	it('names the action and the rows it touches', () => {
		expect(planLine({ action: 'Delete the chunks.', count: 2 })).toBe(
			'Delete the chunks. (2)',
		)
		expect(planLine(null)).toBe('')
	})
})

import {
	ITEM_PAGE_SIZE,
	itemPage,
	placeSamples,
	runItemSample,
} from './flowRunItems.js'

/**
 * The run page's items: the count and sample the run read serves, a page of
 * the sample, and each place's sample.
 *
 * @spec exclude Unit tests of the client-side run page.
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

describe('runItemSample', () => {
	it('reads the exact count and the truncation flag the run read serves', () => {
		expect(
			runItemSample({
				items: [{ a: 1 }],
				itemCount: 10000,
				itemsTruncated: true,
			}),
		).toEqual({ items: [{ a: 1 }], count: 10000, truncated: true })
	})

	it('counts the items themselves for a run served whole, as an older read does', () => {
		expect(runItemSample({ items: [1, 2, 3] })).toEqual({
			items: [1, 2, 3],
			count: 3,
			truncated: false,
		})
	})

	it('treats a run without items, or no run, as none', () => {
		expect(runItemSample({ items: 'x', itemCount: 'many' })).toEqual({
			items: [],
			count: 0,
			truncated: false,
		})
		expect(runItemSample(null)).toEqual({
			items: [],
			count: 0,
			truncated: false,
		})
	})
})

describe('itemPage', () => {
	const items = Array.from({ length: ITEM_PAGE_SIZE * 2 + 3 }, (_, i) => i)

	it('serves one page of the list and the number of pages', () => {
		expect(itemPage(items, 2)).toEqual({
			items: items.slice(ITEM_PAGE_SIZE, ITEM_PAGE_SIZE * 2),
			page: 2,
			pages: 3,
		})
		expect(itemPage(items, 3).items).toEqual([20, 21, 22])
	})

	it('clamps a page that does not exist to the nearest one', () => {
		expect(itemPage(items, 0).page).toBe(1)
		expect(itemPage(items, 99).page).toBe(3)
		expect(itemPage(items, Number.NaN).page).toBe(1)
	})

	it('has one empty page for no items', () => {
		expect(itemPage([], 4)).toEqual({ items: [], page: 1, pages: 1 })
	})
})

describe('placeSamples', () => {
	it('lists each place that holds items, in run order, with its sample', () => {
		expect(
			placeSamples({
				placeItems: {
					'p-in': [{ id: 1 }],
					'p-empty': [],
					'p-keyed': { a: { id: 2 } },
					'p-scalar': 'stray',
				},
			}),
		).toEqual([
			{ place: 'p-in', items: [{ id: 1 }] },
			{ place: 'p-keyed', items: [{ id: 2 }] },
		])
	})

	it('has no places for a run without place items', () => {
		expect(placeSamples({ placeItems: null })).toEqual([])
		expect(placeSamples(undefined)).toEqual([])
	})
})

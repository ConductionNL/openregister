/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { headerListData, headerListMethods } from './headerListControls.js'

function makeList(limit) {
	const store = { pagination: { limit }, setPagination: jest.fn() }
	const list = { ...headerListData(), ...headerListMethods(() => store) }
	return { list, store }
}

describe('headerListControls', () => {
	it('starts unsorted, unfiltered and not refreshing', () => {
		expect(headerListData()).toMatchObject({
			isRefreshing: false,
			sortKey: null,
			sortOrder: 'asc',
			activeFilters: {},
		})
	})

	it('sorts by the clicked header and returns to the first page', () => {
		const { list, store } = makeList(50)
		list.onSort({ key: 'title', order: 'desc' })
		expect(list.sortKey).toBe('title')
		expect(list.sortOrder).toBe('desc')
		expect(store.setPagination).toHaveBeenCalledWith(1, 50)
	})

	it.each([
		[{ key: 'title', order: 'asc' }, 'title', 'asc'],
		[{ key: 'title', order: null }, 'title', 'asc'],
		[{ key: null, order: 'desc' }, null, 'desc'],
		[null, null, 'asc'],
		[undefined, null, 'asc'],
	])('reads sort payload %j as key %j, order %j', (payload, key, order) => {
		const { list } = makeList(10)
		list.onSort(payload)
		expect(list.sortKey).toBe(key)
		expect(list.sortOrder).toBe(order)
	})

	it('keeps the list order when a sort is cleared', () => {
		const { list } = makeList(10)
		list.onSort({ key: 'title', order: 'desc' })
		list.onSort({ key: null, order: null })
		expect(list.sortKey).toBeNull()
		expect(list.sortOrder).toBe('asc')
	})

	it('falls back to 20 per page when the store has no limit', () => {
		const { list, store } = makeList(0)
		list.onSort({ key: 'a', order: 'asc' })
		expect(store.setPagination).toHaveBeenCalledWith(1, 20)
	})

	it('adds a header filter as strings, drops it when emptied, and goes to page one', () => {
		const { list, store } = makeList(25)
		list.onFilterChange({ key: 'title[like]', values: ['abc', 5] })
		expect(list.activeFilters).toEqual({ 'title[like]': ['abc', '5'] })
		expect(store.setPagination).toHaveBeenLastCalledWith(1, 25)
		list.onFilterChange({ key: 'title[like]', values: [] })
		expect(list.activeFilters).toEqual({})
		expect(store.setPagination).toHaveBeenCalledTimes(2)
	})

	it('reads the store lazily, at the moment of the change', () => {
		const stores = [{ pagination: { limit: 5 }, setPagination: jest.fn() }]
		const list = { ...headerListData(), ...headerListMethods(() => stores[0]) }
		stores[0] = { pagination: { limit: 9 }, setPagination: jest.fn() }
		list.onSort({ key: 'x', order: 'asc' })
		expect(stores[0].setPagination).toHaveBeenCalledWith(1, 9)
	})
})

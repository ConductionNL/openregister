/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { listStateActions, listStateFields } from './listState.js'

describe('listState', () => {
	it('starts on page 1 of 20 with no filters', () => {
		expect(listStateFields()).toEqual({
			filters: [],
			pagination: { page: 1, limit: 20 },
		})
	})

	it('gives every store its own fields', () => {
		const a = listStateFields()
		a.pagination.page = 3
		expect(listStateFields().pagination.page).toBe(1)
	})

	it('sets the page, with the store default limit unless one is given', () => {
		const store = { ...listStateFields(), ...listStateActions(50) }
		store.setPagination(2)
		expect(store.pagination).toEqual({ page: 2, limit: 50 })
		store.setPagination(4, 10)
		expect(store.pagination).toEqual({ page: 4, limit: 10 })
	})

	it('merges new filters into the current ones', () => {
		const store = {
			filters: { status: 'open', kind: 'a' },
			...listStateActions(20),
		}
		store.setFilters({ kind: 'b', owner: 'me' })
		expect(store.filters).toEqual({ status: 'open', kind: 'b', owner: 'me' })
	})
})

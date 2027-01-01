/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { trailSidebar } from './trailSidebar.js'

jest.mock('../components/shared/CountListItem.vue', () => ({
	name: 'CountListItem',
}))
jest.mock('../components/shared/SidebarStatCard.vue', () => ({
	name: 'SidebarStatCard',
}))
jest.mock('../components/shared/StatisticsSidebarTab.vue', () => ({
	name: 'StatisticsSidebarTab',
}))
jest.mock('../sidebars/logs/TrailUserDateFields.vue', () => ({
	name: 'TrailUserDateFields',
}))
jest.mock('../sidebars/ScopeFiltersTab.vue', () => ({ name: 'ScopeFiltersTab' }))
jest.mock('../sidebars/SidebarFilterSelect.vue', () => ({
	name: 'SidebarFilterSelect',
}))

describe('trailSidebar', () => {
	it('registers the six trail sidebar components', () => {
		expect(Object.keys(trailSidebar(() => []).components).sort()).toEqual([
			'CountListItem',
			'ScopeFiltersTab',
			'SidebarFilterSelect',
			'SidebarStatCard',
			'StatisticsSidebarTab',
			'TrailUserDateFields',
		])
	})

	it('gives each sidebar its own copy of the components', () => {
		expect(trailSidebar(() => []).components).not.toBe(
			trailSidebar(() => []).components,
		)
	})

	it('starts with no user filter and an open date range', () => {
		expect(trailSidebar(() => []).data()).toEqual({
			selectedUsers: [],
			dateFrom: null,
			dateTo: null,
		})
	})

	it('offers each user of the current trails once, read through the given list', () => {
		let trails = [{ userName: 'ann' }, { user: 'bob' }, { userName: 'ann' }, {}]
		const { userOptions } = trailSidebar(() => trails).computed
		expect(userOptions()).toEqual([
			{ label: 'ann', value: 'ann' },
			{ label: 'bob', value: 'bob' },
		])
		trails = []
		expect(userOptions()).toEqual([])
	})
})

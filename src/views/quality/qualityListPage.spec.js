/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { qualityListPage, QualityPageFrame, RangePager } from './qualityListPage.js'
import { qualitySelection } from './qualitySelection.js'

jest.mock('./QualityPageFrame.vue', () => ({ name: 'QualityPageFrame' }))
jest.mock('./RangePager.vue', () => ({ name: 'RangePager' }))

describe('qualityListPage', () => {
	it('re-exports the page frame and the pager', () => {
		expect(QualityPageFrame.name).toBe('QualityPageFrame')
		expect(RangePager.name).toBe('RangePager')
	})

	it('is selection only for a page without a fetch action', () => {
		expect(qualityListPage()).toEqual({ mixins: [qualitySelection] })
	})

	it('adds paging over the fetch action for a page that has one', () => {
		const { mixins } = qualityListPage(jest.fn(), 'issues')
		expect(mixins).toHaveLength(2)
		expect(mixins[0]).toBe(qualitySelection)
		expect(typeof mixins[1].methods.previousPage).toBe('function')
	})
})

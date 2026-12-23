import { mount } from '@vue/test-utils'
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */
import { h } from 'vue'
import TableHeadRow from './TableHeadRow.vue'

describe('TableHeadRow', () => {
	it('draws one column header per label, in order', () => {
		const wrapper = mount({
			render: () =>
				h('table', [
					h(TableHeadRow, { labels: ['Name', 'Purpose', 'Retention'] }),
				]),
		})
		const headers = wrapper.findAll('thead th')
		expect(headers.map((th) => th.text())).toEqual([
			'Name',
			'Purpose',
			'Retention',
		])
		expect(headers.every((th) => th.attributes('scope') === 'col')).toBe(true)
	})
})

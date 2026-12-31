/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { mount } from '@vue/test-utils'
import SidebarStatCard from './SidebarStatCard.vue'

describe('SidebarStatCard', () => {
	it('shows the number over its label', () => {
		const wrapper = mount(SidebarStatCard, {
			props: { value: 12, label: 'Searches' },
		})
		expect(wrapper.find('.statNumber').text()).toBe('12')
		expect(wrapper.find('.statLabel').text()).toBe('Searches')
	})

	it('shows zero and text values as given, and nothing without a value', () => {
		expect(
			mount(SidebarStatCard, { props: { value: 0, label: 'x' } })
				.find('.statNumber')
				.text(),
		).toBe('0')
		expect(
			mount(SidebarStatCard, { props: { value: '3.5 s', label: 'x' } })
				.find('.statNumber')
				.text(),
		).toBe('3.5 s')
		expect(
			mount(SidebarStatCard, { props: { label: 'x' } })
				.find('.statNumber')
				.text(),
		).toBe('')
	})
})

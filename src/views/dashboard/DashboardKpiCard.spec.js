/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { mount } from '@vue/test-utils'
import DashboardKpiCard from './DashboardKpiCard.vue'

jest.mock('@nextcloud/vue', () => ({
	NcLoadingIcon: {
		name: 'NcLoadingIcon',
		render: () => require('vue').h('i', { class: 'loading' }),
	},
}))

describe('DashboardKpiCard', () => {
	it('shows the label, the value with thousands separators, the sub line and both slots', () => {
		const wrapper = mount(DashboardKpiCard, {
			props: { label: 'Objects', value: 12345, sub: '+12 today' },
			slots: {
				icon: '<i class="the-icon" />',
				chip: '<span class="the-chip" />',
			},
		})
		expect(wrapper.find('.kpi-label').text()).toBe('Objects')
		expect(wrapper.find('.kpi-value').text()).toBe((12345).toLocaleString())
		expect(wrapper.find('.kpi-sub').text()).toBe('+12 today')
		expect(wrapper.find('.kpi-icon .the-icon').exists()).toBe(true)
		expect(wrapper.find('.the-chip').exists()).toBe(true)
		expect(wrapper.find('.loading').exists()).toBe(false)
	})

	it('shows a loading icon instead of a value and no sub line while loading', () => {
		const wrapper = mount(DashboardKpiCard, {
			props: { label: 'Objects', value: 0, sub: '+0', loading: true },
		})
		expect(wrapper.find('.loading').exists()).toBe(true)
		expect(wrapper.find('span.kpi-value').exists()).toBe(false)
		expect(wrapper.find('.kpi-sub').exists()).toBe(false)
	})

	it('leaves the sub line out when there is none', () => {
		expect(
			mount(DashboardKpiCard, { props: { label: 'Objects', value: 3 } })
				.find('.kpi-sub')
				.exists(),
		).toBe(false)
	})
})

/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { mount } from '@vue/test-utils'
import FiltersSidebarTab from './FiltersSidebarTab.vue'

jest.mock('@nextcloud/vue', () => {
	const { h: render } = require('vue')
	return {
		NcAppSidebarTab: {
			name: 'NcAppSidebarTab',
			props: ['id', 'name', 'order'],
			render() {
				return render(
					'section',
					{
						id: this.id,
						'data-name': this.name,
						'data-order': String(this.order),
					},
					[
						render('span', { class: 'icon' }, this.$slots.icon?.()),
						render('div', { class: 'body' }, this.$slots.default?.()),
					],
				)
			},
		},
	}
})
jest.mock('vue-material-design-icons/FilterOutline.vue', () => ({
	name: 'FilterOutline',
	render: () => require('vue').h('i', { class: 'filter-icon' }),
}))
jest.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))

describe('FiltersSidebarTab', () => {
	it('is the first tab, named Filters, with the filter icon', () => {
		const wrapper = mount(FiltersSidebarTab)
		const tab = wrapper.find('section')
		expect(tab.attributes('id')).toBe('filters-tab')
		expect(tab.attributes('data-name')).toBe('Filters')
		expect(tab.attributes('data-order')).toBe('1')
		expect(wrapper.find('.icon .filter-icon').exists()).toBe(true)
	})

	it('puts the sidebar fields in its body', () => {
		const wrapper = mount(FiltersSidebarTab, {
			slots: { default: '<input class="field">' },
		})
		expect(wrapper.find('.body .field').exists()).toBe(true)
	})
})

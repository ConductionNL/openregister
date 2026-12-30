/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Statistics tab of the trail and deleted-objects sidebars builds its
 * content from the first time it is the sidebar's shown tab, and keeps it.
 *
 * @spec exclude Unit test of a presentational tab wrapper's build timing.
 */

import { mount } from '@vue/test-utils'
import { nextTick, ref } from 'vue'
import StatisticsSidebarTab from './StatisticsSidebarTab.vue'

jest.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))
jest.mock('@nextcloud/vue', () => ({
	NcAppSidebarTab: {
		name: 'NcAppSidebarTab',
		props: ['id', 'name', 'order'],
		template: '<section :id="`tab-${id}`"><slot /></section>',
	},
}))
jest.mock('vue-material-design-icons/ChartLine.vue', () => ({
	name: 'ChartLine',
	render: () => null,
}))

/**
 * Mount the tab inside a sidebar whose shown tab is `active`.
 *
 * @param {object|null} active A ref holding the shown tab's id, or null for no sidebar
 * @return {object} The wrapper
 */
function mountIn(active) {
	return mount(StatisticsSidebarTab, {
		slots: { default: '<p class="stats">figures</p>' },
		global: active ? { provide: { getActiveTab: () => active.value } } : {},
	})
}

describe('StatisticsSidebarTab', () => {
	it('builds no content while another tab is shown', () => {
		const wrapper = mountIn(ref('filters-tab'))
		expect(wrapper.find('section#tab-stats-tab').exists()).toBe(true)
		expect(wrapper.find('.stats').exists()).toBe(false)
	})

	it('builds the content when it is shown and keeps it after', async () => {
		const active = ref('filters-tab')
		const wrapper = mountIn(active)
		active.value = 'stats-tab'
		await nextTick()
		expect(wrapper.find('.stats').exists()).toBe(true)
		active.value = 'filters-tab'
		await nextTick()
		expect(wrapper.find('.stats').exists()).toBe(true)
	})

	it('builds the content at once when it is the shown tab', () => {
		expect(mountIn(ref('stats-tab')).find('.stats').exists()).toBe(true)
	})

	it('builds the content outside a sidebar', () => {
		expect(mountIn(null).find('.stats').exists()).toBe(true)
	})
})

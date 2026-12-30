/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { mount } from '@vue/test-utils'
import FilterToggleHeader from './FilterToggleHeader.vue'

jest.mock('@nextcloud/vue', () => {
	const { h: render } = require('vue')
	return {
		NcButton: {
			name: 'NcButton',
			emits: ['click'],
			props: ['variant', 'ariaLabel'],
			render() {
				return render(
					'button',
					{
						'data-variant': this.variant,
						'aria-label': this.ariaLabel,
						onClick: (e) => this.$emit('click', e),
					},
					this.$slots.default?.(),
				)
			},
		},
	}
})
jest.mock('vue-material-design-icons/FilterVariant.vue', () => ({
	name: 'FilterVariant',
	render: () => null,
}))
jest.mock('@nextcloud/l10n', () => ({ t: (app, text) => text }))

describe('FilterToggleHeader', () => {
	const props = { title: 'Registers', description: 'All registers you can read' }

	it('shows the title and the description', () => {
		const wrapper = mount(FilterToggleHeader, { props })
		expect(wrapper.find('h1').text()).toBe('Registers')
		expect(wrapper.find('p').text()).toBe('All registers you can read')
		expect(wrapper.find('button').attributes('aria-label')).toBe(
			'Toggle search sidebar',
		)
	})

	it('offers Show filters while the sidebar is closed and Hide filters while it is open', async () => {
		const wrapper = mount(FilterToggleHeader, { props })
		expect(wrapper.find('button').text()).toBe('Show filters')
		await wrapper.setProps({ sidebarOpen: true })
		expect(wrapper.find('button').text()).toBe('Hide filters')
	})

	it('emits toggle when the button is clicked', async () => {
		const wrapper = mount(FilterToggleHeader, { props })
		await wrapper.find('button').trigger('click')
		expect(wrapper.emitted('toggle')).toHaveLength(1)
	})
})

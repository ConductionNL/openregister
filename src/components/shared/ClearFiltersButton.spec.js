/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { mount } from '@vue/test-utils'
import ClearFiltersButton from './ClearFiltersButton.vue'

jest.mock('@nextcloud/vue', () => {
	const { h: render } = require('vue')
	return {
		NcButton: {
			name: 'NcButton',
			emits: ['click'],
			props: ['variant', 'disabled', 'ariaLabel'],
			render() {
				return render(
					'button',
					{
						class: 'nc-button',
						'data-variant': this.variant,
						disabled: this.disabled,
						'aria-label': this.$attrs['aria-label'],
						onClick: (event) => this.$emit('click', event),
					},
					[
						render('span', { class: 'icon' }, this.$slots.icon?.()),
						render('span', { class: 'label' }, this.$slots.default?.()),
					],
				)
			},
		},
		NcLoadingIcon: {
			name: 'NcLoadingIcon',
			render() {
				return render('i', { class: 'loading' })
			},
		},
	}
})
jest.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))

describe('ClearFiltersButton', () => {
	it('shows Clear filters in an action group', () => {
		const wrapper = mount(ClearFiltersButton)
		expect(wrapper.classes()).toContain('actionGroup')
		expect(wrapper.find('.label').text()).toBe('Clear filters')
	})

	it('emits clear when clicked', async () => {
		const wrapper = mount(ClearFiltersButton)
		await wrapper.find('button').trigger('click')
		expect(wrapper.emitted('clear')).toHaveLength(1)
	})
})

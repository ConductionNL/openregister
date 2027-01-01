/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { mount } from '@vue/test-utils'
import ActiveStatus from './ActiveStatus.vue'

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

describe('ActiveStatus', () => {
	it('says Active with the active class when active', () => {
		const wrapper = mount(ActiveStatus, { props: { active: true } })
		expect(wrapper.text()).toBe('Active')
		expect(wrapper.classes()).toEqual(['status-active'])
	})

	it('says Inactive with the inactive class by default', () => {
		const wrapper = mount(ActiveStatus)
		expect(wrapper.text()).toBe('Inactive')
		expect(wrapper.classes()).toEqual(['status-inactive'])
	})
})

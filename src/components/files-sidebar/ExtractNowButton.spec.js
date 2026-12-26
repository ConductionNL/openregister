/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { mount } from '@vue/test-utils'
import ExtractNowButton from './ExtractNowButton.vue'

jest.mock('@nextcloud/vue', () => {
	const { h: render } = require('vue')
	return {
		NcButton: {
			name: 'NcButton',
			emits: ['click'],
			props: ['variant', 'disabled'],
			render() {
				return render(
					'button',
					{
						'data-variant': this.variant,
						disabled: this.disabled,
						onClick: (e) => this.$emit('click', e),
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
			render: () => render('i', { class: 'loading' }),
		},
	}
})
jest.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))

describe('ExtractNowButton', () => {
	it('is an enabled primary Extract now button without a spinner when idle', () => {
		const wrapper = mount(ExtractNowButton)
		const button = wrapper.find('button')
		expect(button.attributes('data-variant')).toBe('primary')
		expect(button.attributes('disabled')).toBeUndefined()
		expect(wrapper.find('.label').text()).toBe('Extract now')
		expect(wrapper.find('.loading').exists()).toBe(false)
	})

	it('spins and is disabled while extracting', () => {
		const wrapper = mount(ExtractNowButton, { props: { extracting: true } })
		expect(wrapper.find('button').attributes('disabled')).toBeDefined()
		expect(wrapper.find('.icon .loading').exists()).toBe(true)
	})

	it('emits extract when clicked', async () => {
		const wrapper = mount(ExtractNowButton)
		await wrapper.find('button').trigger('click')
		expect(wrapper.emitted('extract')).toHaveLength(1)
	})
})

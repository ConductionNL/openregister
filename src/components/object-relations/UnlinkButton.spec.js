/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { mount } from '@vue/test-utils'
import UnlinkButton from './UnlinkButton.vue'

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

describe('UnlinkButton', () => {
	it('is a tertiary icon button named by its label', () => {
		const wrapper = mount(UnlinkButton, { props: { label: 'Remove contact' } })
		const button = wrapper.find('button')
		expect(button.attributes('data-variant')).toBe('tertiary')
		expect(button.attributes('aria-label')).toBe('Remove contact')
		expect(wrapper.find('.label').text()).toBe('')
		expect(wrapper.find('.icon').element.children.length).toBeGreaterThan(0)
	})

	it('emits unlink when clicked', async () => {
		const wrapper = mount(UnlinkButton, { props: { label: 'Remove' } })
		await wrapper.find('button').trigger('click')
		expect(wrapper.emitted('unlink')).toHaveLength(1)
	})
})

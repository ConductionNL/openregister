/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { mount } from '@vue/test-utils'
import SettingsDialogActions from './SettingsDialogActions.vue'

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
		NcEmptyContent: {
			name: 'NcEmptyContent',
			props: ['name', 'description'],
			render() {
				return render('div', [
					render('h2', this.name),
					render('p', this.description),
				])
			},
		},
	}
})
jest.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))

describe('SettingsDialogActions', () => {
	it('offers Cancel and an error-variant confirm button with the given label and icon', () => {
		const wrapper = mount(SettingsDialogActions, {
			props: { label: 'Clear all' },
			slots: { icon: '<svg class="own-icon" />' },
		})
		const [cancel, confirm] = wrapper.findAll('button')
		expect(cancel.find('.label').text()).toBe('Cancel')
		expect(confirm.find('.label').text()).toBe('Clear all')
		expect(confirm.attributes('data-variant')).toBe('error')
		expect(confirm.find('.own-icon').exists()).toBe(true)
		expect(confirm.attributes('disabled')).toBeUndefined()
	})

	it('swaps the icon for a spinner and disables confirm while busy', () => {
		const wrapper = mount(SettingsDialogActions, {
			props: { label: 'Clear all', busy: true },
			slots: { icon: '<svg class="own-icon" />' },
		})
		const confirm = wrapper.findAll('button')[1]
		expect(confirm.find('.loading').exists()).toBe(true)
		expect(confirm.find('.own-icon').exists()).toBe(false)
		expect(confirm.attributes('disabled')).toBeDefined()
	})

	it('disables Cancel only when asked to', () => {
		const open = mount(SettingsDialogActions, { props: { label: 'x' } }).findAll(
			'button',
		)[0]
		const locked = mount(SettingsDialogActions, {
			props: { label: 'x', cancelDisabled: true },
		}).findAll('button')[0]
		expect(open.attributes('disabled')).toBeUndefined()
		expect(locked.attributes('disabled')).toBeDefined()
	})

	it('emits cancel and confirm from the matching buttons', async () => {
		const wrapper = mount(SettingsDialogActions, { props: { label: 'x' } })
		const [cancel, confirm] = wrapper.findAll('button')
		await cancel.trigger('click')
		await confirm.trigger('click')
		expect(wrapper.emitted('cancel')).toHaveLength(1)
		expect(wrapper.emitted('confirm')).toHaveLength(1)
	})
})

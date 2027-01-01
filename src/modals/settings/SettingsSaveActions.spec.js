/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { mount } from '@vue/test-utils'
import SettingsSaveActions from './SettingsSaveActions.vue'

// The component calls the global t() the app installs on every Vue instance.
const global = { mocks: { t: (app, text) => text } }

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

describe('SettingsSaveActions', () => {
	it('offers Cancel and a primary Save configuration button', () => {
		const buttons = mount(SettingsSaveActions, {
			props: { saving: false },
			global,
		}).findAll('button')
		expect(buttons.map((button) => button.find('.label').text())).toEqual([
			'Cancel',
			'Save configuration',
		])
		expect(buttons[1].attributes('data-variant')).toBe('primary')
		expect(buttons[1].attributes('disabled')).toBeUndefined()
	})

	it('shows Saving… with a spinner and disables Save while saving', () => {
		const wrapper = mount(SettingsSaveActions, {
			props: { saving: true },
			global,
		})
		const save = wrapper.findAll('button')[1]
		expect(save.find('.label').text()).toBe('Saving…')
		expect(save.find('.loading').exists()).toBe(true)
		expect(save.attributes('disabled')).toBeDefined()
	})

	it('emits cancel and save from the matching buttons', async () => {
		const wrapper = mount(SettingsSaveActions, {
			props: { saving: false },
			global,
		})
		const [cancel, save] = wrapper.findAll('button')
		await cancel.trigger('click')
		await save.trigger('click')
		expect(wrapper.emitted('cancel')).toHaveLength(1)
		expect(wrapper.emitted('save')).toHaveLength(1)
	})
})

/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { mount } from '@vue/test-utils'
import TabEmptyContent from './TabEmptyContent.vue'

jest.mock('@nextcloud/vue', () => {
	const { h: render } = require('vue')
	return {
		NcButton: {
			name: 'NcButton',
			emits: ['click'],
			props: ['disabled'],
			render() {
				return render(
					'button',
					{
						disabled: this.disabled,
						onClick: (event) => this.$emit('click', event),
					},
					this.$slots.default?.(),
				)
			},
		},
		NcEmptyContent: {
			name: 'NcEmptyContent',
			props: ['name', 'description'],
			render() {
				return render('div', { class: 'empty' }, [
					render('h2', this.name),
					render('p', this.description),
					render('i', { class: 'icon' }, this.$slots.icon?.()),
				])
			},
		},
		NcCheckboxRadioSwitch: {
			name: 'NcCheckboxRadioSwitch',
			props: ['modelValue', 'type'],
			emits: ['update:modelValue'],
			render() {
				return render('label', [
					render('input', {
						type: 'checkbox',
						checked: this.modelValue,
						'data-type': this.type,
						onChange: (event) =>
							this.$emit('update:modelValue', event.target.checked),
					}),
					this.$slots.default?.(),
				])
			},
		},
	}
})
jest.mock('@nextcloud/l10n', () => ({
	translate: (app, text, vars) =>
		vars
			? Object.entries(vars).reduce(
					(out, [key, value]) => out.replace('{' + key + '}', value),
					text,
				)
			: text,
	t: (app, text, vars) =>
		vars
			? Object.entries(vars).reduce(
					(out, [key, value]) => out.replace('{' + key + '}', value),
					text,
				)
			: text,
}))

describe('TabEmptyContent', () => {
	it('shows the name and description with the slot as its icon', () => {
		const wrapper = mount(TabEmptyContent, {
			props: { name: 'No files', description: 'Upload one' },
			slots: { default: '<svg class="tab-icon" />' },
		})
		expect(wrapper.classes()).toContain('emptyTabContent')
		expect(wrapper.find('h2').text()).toBe('No files')
		expect(wrapper.find('p').text()).toBe('Upload one')
		expect(wrapper.find('.icon .tab-icon').exists()).toBe(true)
	})
})

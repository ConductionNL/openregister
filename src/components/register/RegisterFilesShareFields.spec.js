/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { mount } from '@vue/test-utils'
import RegisterFilesShareFields from './RegisterFilesShareFields.vue'

jest.mock('@nextcloud/vue', () => {
	const { h: render } = require('vue')
	return {
		NcTextField: {
			name: 'NcTextField',
			props: ['label', 'modelValue', 'helperText'],
			emits: ['update:modelValue'],
			render() {
				return render('input', { class: 'group', value: this.modelValue })
			},
		},
		NcCheckboxRadioSwitch: {
			name: 'NcCheckboxRadioSwitch',
			props: ['modelValue', 'disabled', 'type'],
			emits: ['update:modelValue'],
			render() {
				return render(
					'label',
					{
						class: 'edit',
						'data-checked': String(this.modelValue),
						'data-disabled': String(this.disabled),
					},
					this.$slots.default?.(),
				)
			},
		},
	}
})
jest.mock('@nextcloud/l10n', () => ({
	translate: (app, text, vars) =>
		text.replace(/{(\w+)}/g, (m, k) =>
			vars && k in vars ? String(vars[k]) : m,
		),
}))

describe('RegisterFilesShareFields', () => {
	it('shows an empty group and a disabled edit switch while sharing is off', () => {
		const wrapper = mount(RegisterFilesShareFields)
		expect(
			wrapper.findComponent({ name: 'NcTextField' }).props('modelValue'),
		).toBe('')
		expect(wrapper.find('.edit').attributes('data-disabled')).toBe('true')
		expect(wrapper.find('.edit').attributes('data-checked')).toBe('false')
	})

	it('shows the shared group and its edit permission', () => {
		const wrapper = mount(RegisterFilesShareFields, {
			props: { value: { group: ' editors ', permission: 'edit' } },
		})
		expect(
			wrapper.findComponent({ name: 'NcTextField' }).props('modelValue'),
		).toBe('editors')
		expect(wrapper.find('.edit').attributes('data-disabled')).toBe('false')
		expect(wrapper.find('.edit').attributes('data-checked')).toBe('true')
	})

	it('emits the new setting when the group or the permission changes', () => {
		const wrapper = mount(RegisterFilesShareFields, {
			props: { value: { group: 'editors', permission: 'read' } },
		})
		wrapper
			.findComponent({ name: 'NcCheckboxRadioSwitch' })
			.vm.$emit('update:modelValue', true)
		wrapper
			.findComponent({ name: 'NcTextField' })
			.vm.$emit('update:modelValue', 'readers')
		expect(wrapper.emitted('input')).toEqual([
			[{ group: 'editors', permission: 'edit' }],
			[{ group: 'readers', permission: 'read' }],
		])
	})

	it('emits null when the group is cleared, which stops the share', () => {
		const wrapper = mount(RegisterFilesShareFields, {
			props: { value: { group: 'editors', permission: 'edit' } },
		})
		wrapper
			.findComponent({ name: 'NcTextField' })
			.vm.$emit('update:modelValue', '  ')
		expect(wrapper.emitted('input')).toEqual([[null]])
	})
})

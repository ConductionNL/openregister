/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { mount } from '@vue/test-utils'
import VectorizationSwitchField from './VectorizationSwitchField.vue'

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

describe('VectorizationSwitchField', () => {
	const props = { modelValue: true, label: 'Enable', hint: 'Turns it on' }

	it('shows a switch carrying the label, the hint and the value', () => {
		const wrapper = mount(VectorizationSwitchField, { props })
		const input = wrapper.find('input')
		expect(input.attributes('data-type')).toBe('switch')
		expect(input.element.checked).toBe(true)
		expect(wrapper.find('label').text()).toBe('Enable')
		expect(wrapper.find('small').text()).toBe('Turns it on')
	})

	it('emits the new value instead of changing its own prop', async () => {
		const wrapper = mount(VectorizationSwitchField, { props })
		await wrapper.find('input').setValue(false)
		expect(wrapper.emitted('update:modelValue')).toEqual([[false]])
	})
})

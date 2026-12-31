/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { mount } from '@vue/test-utils'
import ScopeFilterFields from './ScopeFilterFields.vue'
import { registerStore } from '../store/store.js'

jest.mock('@nextcloud/vue', () => {
	const { h: render } = require('vue')
	return {
		NcSelect: {
			name: 'NcSelect',
			props: ['modelValue', 'placeholder', 'disabled', 'options'],
			emits: ['update:modelValue'],
			render() {
				return render('div', {
					class: 'select',
					'data-placeholder': this.placeholder,
					'data-disabled': String(this.disabled),
				})
			},
		},
	}
})
jest.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))
jest.mock('../store/store.js', () => ({
	registerStore: { registerList: [{ id: 1, title: 'Zaken' }], registerItem: null },
	schemaStore: { schemaList: [], schemaItem: null },
}))

describe('ScopeFilterFields', () => {
	afterEach(() => {
		registerStore.registerItem = null
	})

	it('labels a register and a schema select, the schema disabled until a register is chosen', () => {
		const wrapper = mount(ScopeFilterFields)
		expect(
			wrapper.findAll('label').map((l) => [l.attributes('for'), l.text()]),
		).toEqual([
			['registerSelect', 'Register'],
			['schemaSelect', 'Schema'],
		])
		const [register, schema] = wrapper.findAll('.select')
		expect(register.attributes('data-placeholder')).toBe('All registers')
		expect(schema.attributes('data-placeholder')).toBe('All schemas')
		expect(schema.attributes('data-disabled')).toBe('true')
	})

	it('enables the schema select once a register is chosen', () => {
		registerStore.registerItem = { id: 1, title: 'Zaken', schemas: [] }
		expect(
			mount(ScopeFilterFields)
				.findAll('.select')[1]
				.attributes('data-disabled'),
		).toBe('false')
	})

	it('emits registerChange and schemaChange with the chosen option', () => {
		const wrapper = mount(ScopeFilterFields)
		const [register, schema] = wrapper.findAllComponents({ name: 'NcSelect' })
		register.vm.$emit('update:modelValue', { value: 1 })
		schema.vm.$emit('update:modelValue', null)
		expect(wrapper.emitted('registerChange')).toEqual([[{ value: 1 }]])
		expect(wrapper.emitted('schemaChange')).toEqual([[null]])
	})
})

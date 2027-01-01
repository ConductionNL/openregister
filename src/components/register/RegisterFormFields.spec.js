/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { mount } from '@vue/test-utils'
import RegisterFormFields from './RegisterFormFields.vue'

jest.mock('@nextcloud/vue', () => {
	const { h: render } = require('vue')
	const field = (name, labelProp) => ({
		name,
		props: [
			labelProp,
			'modelValue',
			'error',
			'helperText',
			'options',
			'multiple',
			'loading',
		],
		emits: ['update:modelValue'],
		render() {
			return render('div', {
				class: name,
				'data-label': this[labelProp],
				'data-error': String(this.error),
				'data-helper': this.helperText,
				'data-loading': String(this.loading),
			})
		},
	})
	return {
		NcTextField: field('NcTextField', 'label'),
		NcTextArea: field('NcTextArea', 'label'),
		NcSelect: field('NcSelect', 'inputLabel'),
	}
})
jest.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))

function mountWith(props = {}) {
	return mount(RegisterFormFields, {
		props: {
			formData: { title: 'Zaken', slug: '', schemas: [] },
			errors: {},
			updateField: jest.fn(),
			schemaOptions: [
				{ id: 1, label: 'Zaak' },
				{ id: 2, label: 'Besluit' },
			],
			...props,
		},
	})
}

describe('RegisterFormFields', () => {
	it('labels title and slug as required and shows a field error under its field', () => {
		const wrapper = mountWith({ errors: { slug: 'Slug is taken' } })
		const [title, slug] = wrapper.findAllComponents({ name: 'NcTextField' })
		expect(title.attributes('data-label')).toBe('Title *')
		expect(title.attributes('data-error')).toBe('false')
		expect(slug.attributes('data-label')).toBe('Slug *')
		expect(slug.attributes('data-error')).toBe('true')
		expect(slug.attributes('data-helper')).toBe('Slug is taken')
	})

	it('hands each edit to updateField with its field name', () => {
		const updateField = jest.fn()
		const wrapper = mountWith({ updateField })
		wrapper
			.findAllComponents({ name: 'NcTextField' })[1]
			.vm.$emit('update:modelValue', 'zaken')
		wrapper
			.findComponent({ name: 'NcTextArea' })
			.vm.$emit('update:modelValue', 'All cases')
		wrapper
			.findComponent({ name: 'NcSelect' })
			.vm.$emit('update:modelValue', [{ id: 2 }])
		expect(updateField.mock.calls).toEqual([
			['slug', 'zaken'],
			['description', 'All cases'],
			['schemas', [{ id: 2 }]],
		])
	})

	it('selects the known option of each schema id or object, and a bare option for an unknown one', () => {
		const wrapper = mountWith({ formData: { schemas: ['2', { id: 1 }, 9] } })
		expect(
			wrapper.findComponent({ name: 'NcSelect' }).props('modelValue'),
		).toEqual([
			{ id: 2, label: 'Besluit' },
			{ id: 1, label: 'Zaak' },
			{ id: 9, label: '9' },
		])
	})

	it('selects nothing when the form holds no schema list', () => {
		expect(
			mountWith({ formData: { schemas: null } })
				.findComponent({ name: 'NcSelect' })
				.props('modelValue'),
		).toEqual([])
	})

	it('names the schema select Schemas unless told otherwise, and shows it loading', () => {
		expect(
			mountWith().findComponent({ name: 'NcSelect' }).attributes('data-label'),
		).toBe('Schemas')
		const custom = mountWith({
			schemasLabel: 'Case types',
			schemasLoading: true,
		}).findComponent({ name: 'NcSelect' })
		expect(custom.attributes('data-label')).toBe('Case types')
		expect(custom.attributes('data-loading')).toBe('true')
	})
})

/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { mount } from '@vue/test-utils'
import RadioFilterSidebar from './RadioFilterSidebar.vue'

jest.mock('@nextcloud/vue', () => {
	const { h: render } = require('vue')
	return {
		NcTextField: {
			name: 'NcTextField',
			props: ['modelValue', 'placeholder'],
			emits: ['update:modelValue'],
			render() {
				return render('input', {
					class: 'search',
					placeholder: this.placeholder,
					value: this.modelValue,
				})
			},
		},
		NcCheckboxRadioSwitch: {
			name: 'NcCheckboxRadioSwitch',
			props: ['modelValue', 'value', 'type'],
			emits: ['update:modelValue'],
			render() {
				return render(
					'label',
					{
						class: 'radio',
						'data-id': this.value,
						'data-checked': String(this.modelValue),
						onClick: () => this.$emit('update:modelValue', true),
					},
					this.$slots.default?.(),
				)
			},
		},
		NcButton: {
			name: 'NcButton',
			props: ['variant'],
			emits: ['click'],
			render() {
				return render(
					'button',
					{ class: 'clear', onClick: (e) => this.$emit('click', e) },
					this.$slots.default?.(),
				)
			},
		},
	}
})
jest.mock('vue-material-design-icons/Magnify.vue', () => ({
	name: 'Magnify',
	render: () => null,
}))
jest.mock('@nextcloud/l10n', () => ({ t: (app, text) => text }))

const groups = [
	{
		key: 'status',
		heading: 'Status',
		options: [
			{ id: 'all', value: null, label: 'All' },
			{ id: 'open', value: 'open', label: 'Open' },
		],
	},
	{
		key: 'kind',
		heading: 'Kind',
		options: [
			{ id: 'all', value: null, label: 'Any' },
			{ id: 'a', value: 'a', label: 'A' },
		],
	},
]

function mountWith(props = {}) {
	return mount(RadioFilterSidebar, {
		props: {
			rootClass: 'my-sidebar',
			title: 'Search things',
			searchLabel: 'Search by name',
			groups,
			values: { status: null, kind: 'a' },
			...props,
		},
	})
}

describe('RadioFilterSidebar', () => {
	afterEach(() => jest.useRealTimers())

	it('renders the title, the search field and one radio group per filter with the current value checked', () => {
		const wrapper = mountWith()
		expect(wrapper.classes()).toContain('my-sidebar')
		expect(wrapper.find('h3').text()).toBe('Search things')
		expect(wrapper.find('.search').attributes('placeholder')).toBe(
			'Search by name',
		)
		expect(wrapper.findAll('h4').map((h) => h.text())).toEqual([
			'Status',
			'Kind',
		])
		expect(
			wrapper
				.findAll('.radio')
				.map((r) => [r.attributes('data-id'), r.attributes('data-checked')]),
		).toEqual([
			['all', 'true'],
			['open', 'false'],
			['all', 'false'],
			['a', 'true'],
		])
	})

	it('emits the filter key and value when a radio is chosen, and checks it', async () => {
		const wrapper = mountWith()
		await wrapper.findAll('.radio')[1].trigger('click')
		expect(wrapper.emitted('update:filter')).toEqual([['status', 'open']])
		expect(wrapper.findAll('.radio')[1].attributes('data-checked')).toBe('true')
	})

	it('debounces the search for half a second and emits only the last text', () => {
		jest.useFakeTimers()
		const wrapper = mountWith()
		const field = wrapper.findComponent({ name: 'NcTextField' })
		field.vm.$emit('update:modelValue', 'z')
		field.vm.$emit('update:modelValue', 'zaak')
		jest.advanceTimersByTime(499)
		expect(wrapper.emitted('update:search')).toBeUndefined()
		jest.advanceTimersByTime(1)
		expect(wrapper.emitted('update:search')).toEqual([['zaak']])
	})

	it('offers Clear filters only while a filter or the search is set', async () => {
		expect(
			mountWith({ values: { status: null, kind: null } })
				.find('.clear')
				.exists(),
		).toBe(false)
		expect(
			mountWith({ values: { status: null, kind: null }, search: 'x' })
				.find('.clear')
				.exists(),
		).toBe(true)
		expect(mountWith().find('.clear').text()).toBe('Clear filters')
	})

	it('clears the search and every filter when Clear filters is clicked', async () => {
		const wrapper = mountWith({ search: 'zaak' })
		await wrapper.find('.clear').trigger('click')
		expect(wrapper.emitted('update:search')).toEqual([['']])
		expect(wrapper.emitted('update:filter')).toEqual([
			['status', null],
			['kind', null],
		])
		expect(wrapper.find('.clear').exists()).toBe(false)
	})

	it('follows only the filters the page changed', async () => {
		const wrapper = mountWith()
		await wrapper.findAll('.radio')[1].trigger('click')
		await wrapper.setProps({ values: { status: null, kind: null } })
		const checked = wrapper
			.findAll('.radio')
			.map((r) => r.attributes('data-checked'))
		expect(checked).toEqual(['false', 'true', 'true', 'false'])
	})

	it('follows a search text the page sets', async () => {
		const wrapper = mountWith()
		await wrapper.setProps({ search: 'besluit' })
		expect(
			wrapper.findComponent({ name: 'NcTextField' }).props('modelValue'),
		).toBe('besluit')
	})
})

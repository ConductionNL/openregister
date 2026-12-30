/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { mount } from '@vue/test-utils'
import PagerFrame from './PagerFrame.vue'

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

const slot =
	'<template #default="{ currentPage, totalPages, from, to }">{{ currentPage }}/{{ totalPages }} {{ from }}-{{ to }}</template>'

describe('PagerFrame', () => {
	it('renders nothing when everything fits on one page', () => {
		expect(
			mount(PagerFrame, { props: { offset: 0, limit: 20, total: 20 } })
				.find('.pagination')
				.exists(),
		).toBe(false)
		expect(
			mount(PagerFrame, { props: { offset: 0, limit: 20, total: 0 } })
				.find('.pagination')
				.exists(),
		).toBe(false)
	})

	it('hands the slot the page, the page count and the shown range', () => {
		const wrapper = mount(PagerFrame, {
			props: { offset: 20, limit: 20, total: 45 },
			slots: { default: slot },
		})
		expect(wrapper.find('.pagination').text()).toContain('2/3 21-40')
	})

	it('clips the range to the total on the last page', () => {
		const wrapper = mount(PagerFrame, {
			props: { offset: 40, limit: 20, total: 45 },
			slots: { default: slot },
		})
		expect(wrapper.find('.pagination').text()).toContain('3/3 41-45')
	})

	it('disables Previous on the first page and Next on the last', () => {
		const first = mount(PagerFrame, {
			props: { offset: 0, limit: 10, total: 25 },
		}).findAll('button')
		expect(first.map((button) => button.text())).toEqual(['Previous', 'Next'])
		expect(first[0].attributes('disabled')).toBeDefined()
		expect(first[1].attributes('disabled')).toBeUndefined()
		const last = mount(PagerFrame, {
			props: { offset: 20, limit: 10, total: 25 },
		}).findAll('button')
		expect(last[0].attributes('disabled')).toBeUndefined()
		expect(last[1].attributes('disabled')).toBeDefined()
	})

	it('disables Next on the last page when the total is an exact multiple of the limit', () => {
		const buttons = mount(PagerFrame, {
			props: { offset: 10, limit: 10, total: 20 },
		}).findAll('button')
		expect(buttons[1].attributes('disabled')).toBeDefined()
	})

	it('emits previous and next from its buttons', async () => {
		const wrapper = mount(PagerFrame, {
			props: { offset: 10, limit: 10, total: 30 },
		})
		const [previous, next] = wrapper.findAll('button')
		await previous.trigger('click')
		await next.trigger('click')
		expect(wrapper.emitted('previous')).toHaveLength(1)
		expect(wrapper.emitted('next')).toHaveLength(1)
	})
})

/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { mount } from '@vue/test-utils'
import SectionSaveActions from './SectionSaveActions.vue'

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

describe('SectionSaveActions', () => {
	it('offers an error-variant Rebase and a primary Save', () => {
		const buttons = mount(SectionSaveActions).findAll('button')
		expect(buttons.map((button) => button.find('.label').text())).toEqual([
			'Rebase',
			'Save',
		])
		expect(buttons.map((button) => button.attributes('data-variant'))).toEqual([
			'error',
			'primary',
		])
		expect(
			buttons.every((button) => button.attributes('disabled') === undefined),
		).toBe(true)
	})

	it.each(['loading', 'saving', 'rebasing'])(
		'disables both buttons while %s',
		(flag) => {
			const buttons = mount(SectionSaveActions, {
				props: { [flag]: true },
			}).findAll('button')
			expect(
				buttons.every(
					(button) => button.attributes('disabled') !== undefined,
				),
			).toBe(true)
		},
	)

	it('puts the spinner on the button whose action runs', () => {
		const [rebase, save] = mount(SectionSaveActions, {
			props: { rebasing: true },
		}).findAll('button')
		expect(rebase.find('.loading').exists()).toBe(true)
		expect(save.find('.loading').exists()).toBe(false)
		const [rebase2, save2] = mount(SectionSaveActions, {
			props: { saving: true },
		}).findAll('button')
		expect(rebase2.find('.loading').exists()).toBe(false)
		expect(save2.find('.loading').exists()).toBe(true)
	})

	it('emits rebase and save from the matching buttons', async () => {
		const wrapper = mount(SectionSaveActions)
		const [rebase, save] = wrapper.findAll('button')
		await rebase.trigger('click')
		await save.trigger('click')
		expect(wrapper.emitted('rebase')).toHaveLength(1)
		expect(wrapper.emitted('save')).toHaveLength(1)
	})
})

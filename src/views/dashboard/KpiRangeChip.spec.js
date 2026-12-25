/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { mount } from '@vue/test-utils'
import KpiRangeChip from './KpiRangeChip.vue'

jest.mock('@nextcloud/vue', () => {
	const { h: render } = require('vue')
	return {
		NcActions: {
			name: 'NcActions',
			props: ['menuTitle', 'forceMenu'],
			render() {
				return render(
					'div',
					{ class: 'actions', 'data-title': this.menuTitle },
					[
						render('span', { class: 'trigger' }, this.$slots.icon?.()),
						this.$slots.default?.(),
					],
				)
			},
		},
		NcActionButton: {
			name: 'NcActionButton',
			emits: ['click'],
			render() {
				return render('button', { onClick: (e) => this.$emit('click', e) }, [
					render('span', { class: 'icon' }, this.$slots.icon?.()),
					render('span', { class: 'label' }, this.$slots.default?.()),
				])
			},
		},
	}
})
jest.mock('vue-material-design-icons/CalendarRange.vue', () => ({
	name: 'CalendarRange',
	render: () => require('vue').h('i', { class: 'current' }),
}))
jest.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))

describe('KpiRangeChip', () => {
	it('shows the active range on the chip and offers every preset, marking the current one', () => {
		const wrapper = mount(KpiRangeChip, { props: { preset: '30d' } })
		expect(wrapper.find('.actions').attributes('data-title')).toBe(
			'Change date range',
		)
		expect(wrapper.find('.kpi-chip-label').text()).toBe('Last 30 days')
		const buttons = wrapper.findAll('button')
		expect(buttons.map((b) => b.find('.label').text())).toEqual([
			'All time',
			'Last 7 days',
			'Last 30 days',
			'Last 3 months',
			'Last 12 months',
		])
		expect(buttons.map((b) => b.find('.current').exists())).toEqual([
			false,
			false,
			true,
			false,
			false,
		])
	})

	it('labels an unknown preset as all time', () => {
		expect(
			mount(KpiRangeChip, { props: { preset: 'x' } })
				.find('.kpi-chip-label')
				.text(),
		).toBe('All time')
	})

	it('emits the picked preset id', async () => {
		const wrapper = mount(KpiRangeChip, { props: { preset: 'all' } })
		await wrapper.findAll('button')[3].trigger('click')
		expect(wrapper.emitted('pick')).toEqual([['90d']])
	})
})

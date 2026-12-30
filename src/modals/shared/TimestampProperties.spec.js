/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { mount } from '@vue/test-utils'
import TimestampProperties from './TimestampProperties.vue'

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

const when = '2026-03-04T05:06:07Z'

describe('TimestampProperties', () => {
	it('shows nothing when the item has neither date', () => {
		expect(mount(TimestampProperties).findAll('.propertyItem')).toHaveLength(0)
	})

	it('shows only the created row when only created is set', () => {
		const rows = mount(TimestampProperties, {
			props: { created: when },
		}).findAll('.propertyItem')
		expect(rows).toHaveLength(1)
		expect(rows[0].find('strong').text()).toBe('Created:')
		expect(rows[0].find('span').text()).toBe(new Date(when).toLocaleString())
	})

	it('shows both rows, created first, with the dates in the locale format', () => {
		const rows = mount(TimestampProperties, {
			props: { created: when, updated: 1780000000000 },
		}).findAll('.propertyItem')
		expect(rows.map((row) => row.find('strong').text())).toEqual([
			'Created:',
			'Updated:',
		])
		expect(rows[1].find('span').text()).toBe(
			new Date(1780000000000).toLocaleString(),
		)
	})
})

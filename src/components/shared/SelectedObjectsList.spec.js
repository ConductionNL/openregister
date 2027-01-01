/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { mount } from '@vue/test-utils'
import SelectedObjectsList from './SelectedObjectsList.vue'

jest.mock('@nextcloud/vue', () => {
	const { h: render } = require('vue')
	return {
		NcButton: {
			name: 'NcButton',
			props: ['variant', 'ariaLabel'],
			emits: ['click'],
			render() {
				return render('button', {
					'aria-label': this.ariaLabel,
					onClick: (e) => this.$emit('click', e),
				})
			},
		},
		NcEmptyContent: {
			name: 'NcEmptyContent',
			props: ['name'],
			render() {
				return render(
					'div',
					{ class: 'empty', 'data-name': this.name },
					this.$slots.description?.(),
				)
			},
		},
	}
})
jest.mock('vue-material-design-icons/Close.vue', () => ({
	name: 'Close',
	render: () => null,
}))
jest.mock('@nextcloud/l10n', () => ({
	translate: (app, text, vars) =>
		text.replace(/{(\w+)}/g, (m, k) =>
			vars && k in vars ? String(vars[k]) : m,
		),
}))

describe('SelectedObjectsList', () => {
	const objects = [
		{ id: 'u1', '@self': { name: 'Self name' }, name: 'Plain name' },
		{ id: 'u2', title: 'A title' },
		{ '@self': { id: 'u3' } },
	]

	it('counts the objects and names each one, falling back to Unnamed object', () => {
		const wrapper = mount(SelectedObjectsList, {
			props: { objects, emptyDescription: '' },
		})
		expect(wrapper.find('h4').text()).toBe('Selected objects (3)')
		expect(wrapper.findAll('strong').map((s) => s.text())).toEqual([
			'Self name',
			'A title',
			'Unnamed object',
		])
		expect(wrapper.findAll('.object-id').map((p) => p.text())).toEqual([
			'ID: u1',
			'ID: u2',
			'ID: u3',
		])
	})

	it('names the remove button after the object, else its id', () => {
		const wrapper = mount(SelectedObjectsList, {
			props: { objects: [objects[1], { id: 'u9' }], emptyDescription: '' },
		})
		expect(
			wrapper.findAll('button').map((b) => b.attributes('aria-label')),
		).toEqual(['Remove A title', 'Remove u9'])
	})

	it('uses the caller naming and id functions when given', () => {
		const wrapper = mount(SelectedObjectsList, {
			props: {
				objects: [{ id: 'u1', code: 'Z-1' }],
				emptyDescription: '',
				nameOf: (o) => o.code,
				idOf: (o) => 'x-' + o.id,
			},
		})
		expect(wrapper.find('strong').text()).toBe('Z-1')
		expect(wrapper.find('.object-id').text()).toBe('ID: x-u1')
		expect(wrapper.find('button').attributes('aria-label')).toBe('Remove Z-1')
	})

	it('emits remove with the object id', async () => {
		const wrapper = mount(SelectedObjectsList, {
			props: { objects, emptyDescription: '' },
		})
		await wrapper.findAll('button')[1].trigger('click')
		expect(wrapper.emitted('remove')).toEqual([['u2']])
	})

	it('shows the empty state with its description when nothing is selected', () => {
		const wrapper = mount(SelectedObjectsList, {
			props: {
				objects: [],
				emptyDescription: 'Select objects in the list first',
			},
		})
		expect(wrapper.find('h4').text()).toBe('Selected objects (0)')
		expect(wrapper.find('.empty').attributes('data-name')).toBe(
			'No objects selected',
		)
		expect(wrapper.find('.empty').text()).toBe(
			'Select objects in the list first',
		)
	})
})

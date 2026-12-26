/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import { mount } from '@vue/test-utils'
import RelatedObjectsTable from './RelatedObjectsTable.vue'

jest.mock('@nextcloud/vue', () => {
	const { h: render } = require('vue')
	return {
		NcButton: {
			name: 'NcButton',
			emits: ['click'],
			render() {
				return render(
					'button',
					{ onClick: (e) => this.$emit('click', e) },
					this.$slots.default?.(),
				)
			},
		},
		NcNoteCard: {
			name: 'NcNoteCard',
			props: ['type'],
			render() {
				return render(
					'div',
					{ class: 'note', 'data-type': this.type },
					this.$slots.default?.(),
				)
			},
		},
	}
})
jest.mock('vue-material-design-icons/Eye.vue', () => ({
	name: 'Eye',
	render: () => null,
}))
jest.mock('@nextcloud/l10n', () => ({
	translate: (app, text, vars) =>
		text.replace(/{(\w+)}/g, (m, k) =>
			vars && k in vars ? String(vars[k]) : m,
		),
}))

function object(id) {
	return {
		'@self': {
			id,
			uri: 'https://example.test/' + id,
			schema: 'zaak',
			register: 'zaken',
		},
	}
}

describe('RelatedObjectsTable', () => {
	it('lists each related object with its id, uri, schema and register', () => {
		const wrapper = mount(RelatedObjectsTable, {
			props: {
				objects: [object('a'), object('b')],
				emptyText: 'Nothing uses this',
			},
		})
		expect(wrapper.findAll('th').map((th) => th.text())).toEqual([
			'ID',
			'URI',
			'Schema',
			'Register',
			'Actions',
		])
		const rows = wrapper.findAll('tbody tr')
		expect(rows).toHaveLength(2)
		expect(
			rows[1]
				.findAll('td')
				.slice(0, 4)
				.map((td) => td.text()),
		).toEqual(['b', 'https://example.test/b', 'zaak', 'zaken'])
		expect(wrapper.find('.note').exists()).toBe(false)
	})

	it('emits view with the object whose button was clicked', async () => {
		const objects = [object('a'), object('b')]
		const wrapper = mount(RelatedObjectsTable, {
			props: { objects, emptyText: '' },
		})
		await wrapper.findAll('button')[1].trigger('click')
		expect(wrapper.emitted('view')).toEqual([[objects[1]]])
	})

	it('shows the empty text in an info note when there are none', () => {
		const wrapper = mount(RelatedObjectsTable, {
			props: { objects: [], emptyText: 'Nothing uses this' },
		})
		expect(wrapper.find('table').exists()).toBe(false)
		expect(wrapper.find('.note').attributes('data-type')).toBe('info')
		expect(wrapper.find('.note').text()).toBe('Nothing uses this')
	})
})
